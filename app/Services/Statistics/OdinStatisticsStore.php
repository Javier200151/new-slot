<?php
namespace App\Services\Statistics;

use App\Services\Odin\OdinArchive;
use App\Services\Odin\OdinCatalog;
use App\Services\Odin\OdinRptFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;

final class OdinStatisticsStore
{
    /** The public ODIN eye is the inclusion switch, independent of upload or launch provenance. */
    public function candidates()
    {
        return DB::table('odin_recordings as r')->join('odin_revisions as v',fn($j)=>$j
            ->on('v.id','=','r.current_revision_id')->on('v.recording_id','=','r.id'))
            ->join('odin_imports as i','i.id','=','v.import_id')
            ->join('events as e','e.id','=','r.operation_id')->whereNull('e.deleted_at')
            ->where('r.policy_blocked',false)->where('r.is_hidden',false)
            ->where('i.status','lista')->where('v.status','ready')->where('v.player_samples','>',0)
            ->select('r.id as recording_id','r.operation_id as event_id','v.id as revision_id','v.started_at','v.duration_seconds','v.closed');
    }

    /** Called under archive lock before evicting current revisions. Old revisions are replaceable. */
    public function blocksEviction(string $revision): bool
    {
        if(!Schema::hasTable('odin_statistics_sessions'))return false;
        $candidate=$this->candidates()->where('v.id',$revision)->first();
        return $candidate && !DB::table('odin_statistics_sessions')->where('recording_id',$candidate->recording_id)
            ->where('revision_id',$revision)->where('algorithm',OdinMetricExtractor::VERSION)->where('event_id',$candidate->event_id)->exists();
    }

    public function run(int $limit=3,bool $restore=true,?string $recordingId=null,bool $force=false): array
    {
        if(!config('odin.enabled')||!Schema::hasTable('odin_statistics_sessions'))return ['processed'=>0,'requested'=>0,'failed'=>0];
        $query=$this->candidates();
        if($recordingId!==null)$query->where('r.id',$recordingId);
        if(!$force)$query->whereNotExists(fn($q)=>$q->selectRaw('1')->from('odin_statistics_sessions as s')
            ->whereColumn('s.recording_id','r.id')->whereColumn('s.revision_id','v.id')->whereColumn('s.event_id','r.operation_id')->where('s.algorithm',OdinMetricExtractor::VERSION));
        $rows=$query->orderByDesc('v.started_at')->limit($recordingId===null?100:1)->get();
        $out=['processed'=>0,'requested'=>0,'failed'=>0];$attempted=0;
        foreach($rows as $row){
            if($attempted>=$limit)break;
            try{
                $path=Storage::disk('odin')->path(OdinCatalog::revisionPath($row->revision_id));
                if(!is_file($path)||is_link($path)){
                    if($restore && !$out['requested'] && OdinArchive::enabled() && !DB::table('odin_archive_objects')->whereNotNull('requested_at')->exists()){
                        $archive=DB::table('odin_archive_objects')->where('kind','revision')->where('source_id',$row->revision_id)->whereNotNull('evicted_at')->whereNotNull('verified_at')->first();
                        if($archive && app(OdinArchive::class)->request($archive))++$out['requested'];
                    }
                    continue;
                }
                ++$attempted;
                $archive=DB::table('odin_archive_objects')->where('kind','revision')->where('source_id',$row->revision_id)->first();
                $lock=$archive?OdinArchive::lock($archive->id):Cache::lock('odin:statistics:'.$row->recording_id,120);
                $done=$lock->block(5,fn()=>$this->process($row,$path));
                if($done)++$out['processed'];
            }catch(\Throwable $e){report($e);++$out['failed'];}
        }
        return $out;
    }

    private function process(object $row,string $path): bool
    {
        if(!is_file($path)||is_link($path))return false;
        $stream=OdinRptFile::open($path);
        if(!is_resource($stream))return false;
        try{$result=app(OdinMetricExtractor::class)->extract($stream);}finally{fclose($stream);}
        // Never identify a player by a partial nickname or by a nickname shared by multiple accounts.
        // Match only the event's registered members. Unknown players are retained without a user link.
        $eligible=DB::table('event_slots')->where('event_id',$row->event_id)->whereNotNull('user_id')->pluck('user_id')
            ->merge(DB::table('event_slot_history')->where('event_id',$row->event_id)->whereIn('action',['assigned','moved'])->whereNotNull('user_id')->pluck('user_id'))->unique();
        $names=[];
        foreach(DB::table('users')->whereNull('deleted_at')->whereIn('id',$eligible)->get(['id','nick']) as $user)
            $names[mb_strtolower(trim($user->nick))][]=(int)$user->id;
        $match=[];$counts=[];
        foreach($result['players'] as $pid=>$p){
            $ids=[];
            foreach($p['names'] as $name){
                $candidates=$names[mb_strtolower(trim($name))]??[];
                if(count($candidates)!==1){$ids=[];break;}
                $ids[]=$candidates[0];
            }
            $ids=array_unique($ids);
            if(count($ids)===1){$match[$pid]=reset($ids);$counts[$match[$pid]]=($counts[$match[$pid]]??0)+1;}
        }
        // A BOB point is credited ONLY when both ends resolve to two distinct,
        // unambiguous human users registered to this event. Sides are irrelevant.
        foreach ($result['players'] as &$player) {
            if (array_key_exists('friendly_hits',$player['metrics'])) $player['metrics']['friendly_hits']=0;
            if (array_key_exists('friendly_received',$player['metrics'])) $player['metrics']['friendly_received']=0;
        }
        unset($player);
        foreach ($result['friendly_pairs'] ?? [] as $pair=>$episodes) {
            [$shooter,$victim]=array_map('intval',explode(':',(string)$pair));
            $aid=$match[$shooter]??null;$vid=$match[$victim]??null;
            if (!$aid || !$vid || $aid===$vid || ($counts[$aid]??0)!==1 || ($counts[$vid]??0)!==1) continue;
            $number=(int)$episodes;
            if ($number<=0 || !isset($result['players'][$shooter],$result['players'][$victim])) continue;
            $a=&$result['players'][$shooter]['metrics'];
            $v=&$result['players'][$victim]['metrics'];
            $a['friendly_hits']=($a['friendly_hits']??0)+$number;
            $v['friendly_received']=($v['friendly_received']??0)+$number;
            $a['friendly_out'][(string)$vid]=($a['friendly_out'][(string)$vid]??0)+$number;
            $v['friendly_in'][(string)$aid]=($v['friendly_in'][(string)$aid]??0)+$number;
            foreach (($result['friendly_pair_times'][$pair] ?? []) as $time) {
                $result['players'][$shooter]['evidence']['friendly_hits'][] = ['t'=>$time,'value'=>1,'detail'=>'Ráfaga con impacto sobre otro jugador humano','related_user'=>$vid];
                $result['players'][$victim]['evidence']['friendly_received'][] = ['t'=>$time,'value'=>1,'detail'=>'Ráfaga recibida de otro jugador humano','related_user'=>$aid];
            }
            unset($a,$v);
        }
        return DB::transaction(function()use($row,$result,$match,$counts){
            $fresh=DB::table('odin_recordings')->where('id',$row->recording_id)->lockForUpdate()->first();
            if(!$fresh||$fresh->current_revision_id!==$row->revision_id||(int)$fresh->operation_id!==(int)$row->event_id)return false;
            if(!$this->candidates()->where('r.id',$row->recording_id)->where('v.id',$row->revision_id)->where('r.operation_id',$row->event_id)->exists())return false;
            $existing=DB::table('odin_statistics_sessions')->where('recording_id',$row->recording_id)->first();
            DB::table('odin_statistics_sessions')->updateOrInsert(['recording_id'=>$row->recording_id],[
                'revision_id'=>$row->revision_id,'algorithm'=>OdinMetricExtractor::VERSION,'event_id'=>$row->event_id,
                'started_at'=>$row->started_at,'duration_seconds'=>$row->duration_seconds,'closed'=>(bool)$row->closed,
                'coverage'=>json_encode($result['coverage'],JSON_THROW_ON_ERROR),'created_at'=>$existing->created_at??now(),'updated_at'=>now(),
            ]);
            DB::table('odin_statistics_players')->where('recording_id',$row->recording_id)->delete();
            foreach($result['players'] as $pid=>$p){
                $uid=$match[$pid]??null;
                $playerRow = ['recording_id'=>$row->recording_id,'player_id'=>$pid,
                    'user_id'=>$uid && $counts[$uid]===1?$uid:null,'metrics'=>json_encode($p['metrics'],JSON_THROW_ON_ERROR)];
                // Older isolated test schemas may not yet include the optional audit column.
                // Production gets the column via migration before any new extraction is published.
                if (Schema::hasColumn('odin_statistics_players','evidence')) {
                    $playerRow['evidence'] = json_encode(['items'=>$p['evidence']??[],
                        'truncated'=>$p['evidence_truncated']??[]],JSON_THROW_ON_ERROR);
                }
                DB::table('odin_statistics_players')->insert($playerRow);
            }
            return true;
        },3);
    }
}
