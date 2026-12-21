<?php
namespace App\Services\Odin;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** Windows is the durable mirror. Only confirmed byte-identical objects may be evicted. */
final class OdinArchive
{
    public static function enabled(): bool { return (bool) config('odin.enabled') && (bool) config('odin.archive_enabled'); }
    public static function settings(): object
    {
        DB::table('odin_archive_settings')->insertOrIgnore(['server_id'=>config('odin.server')]);
        return DB::table('odin_archive_settings')->where('server_id',config('odin.server'))->first();
    }
    public static function disk() { return Storage::disk('odin'); }
    public static function relative(object $row): string
    {
        if (!Str::isUuid($row->source_id) || !in_array($row->kind,['revision','import'],true)) { throw new RuntimeException('Objeto ODIN inválido.'); }
        return ($row->kind === 'revision' ? 'revisions/' : 'imports/').$row->source_id.'.rpt';
    }
    public static function lock(string $id) { return Cache::lock('odin:archive:'.$id, 120); }
    public static function room(int $bytes = 0): bool
    {
        $root = self::disk()->path('');
        if (!is_dir($root)) { @mkdir($root,0700,true); }
        $free = @disk_free_space($root);
        return $free !== false && $free >= $bytes + max(256,(int)config('odin.archive_min_free_mib',2048))*1048576;
    }
    /** Only automatically collected, positively authorized, immutable objects. Manual and reviewed public copies stay local. */
    public function discover(): int
    {
        if (!self::enabled()) { return 0; }
        $base = DB::table('odin_revisions as v')->join('odin_recordings as r','r.id','=','v.recording_id')
            ->join('odin_imports as i','i.id','=','v.import_id')->join('odin_launches as l','l.id','=','r.launch_id')
            ->where('r.server_id',config('odin.server'))->where('r.policy_blocked',false)->where('l.enabled',true)->where('l.state','claimed')
            ->whereNull('r.uploaded_by')->whereNull('i.uploaded_by')->whereNotNull('i.source_profile')->where('i.status','lista')->where('v.status','ready');
        $added=0;
        foreach (['revision'=>'v.id','import'=>'i.id'] as $kind=>$column) {
            $rows=(clone $base)->whereNotExists(fn($q)=>$q->selectRaw('1')->from('odin_archive_objects as a')->where('a.kind',$kind)->whereColumn('a.source_id',$column))
                ->selectRaw($column.' as source_id, r.id as recording_id')->distinct()->orderBy($column)->limit(25)->get();
            foreach($rows as $source) {
                $row=(object)['kind'=>$kind,'source_id'=>$source->source_id];
                $path=self::disk()->path(self::relative($row));
                if (!is_file($path) || is_link($path)) { continue; }
                $size=filesize($path);
                if ($size===false || $size<1) { continue; }
                $hash=hash_file('sha256',$path);
                if ($hash===false) { continue; }
                $added+=DB::table('odin_archive_objects')->insertOrIgnore(['id'=>(string)Str::uuid(),'kind'=>$kind,'source_id'=>$source->source_id,'recording_id'=>$source->recording_id,'sha256'=>$hash,'bytes'=>$size,'created_at'=>now(),'updated_at'=>now()]);
            }
        }
        return $added;
    }
    public function jobs(): array
    {
        $settings=self::settings();
        DB::table('odin_archive_settings')->where('server_id',config('odin.server'))->update(['last_poll_at'=>now()]);
        if (Cache::add('odin:archive:discover',true,60)) { $this->discover(); $this->warmRecent(); }
        $objects=DB::table('odin_archive_objects')->where(fn($q)=>$q->whereNull('retry_at')->orWhere('retry_at','<=',now()));
        $columns=['id','kind','sha256','bytes'];
        $mapJobs=[];
        if (OdinRemoteMaps::enabled()) {
            try { $mapJobs=app(OdinRemoteMaps::class)->jobs(); }
            catch (\Throwable $e) { report($e); }
        }
        return [
            'restore'=>(clone $objects)->whereNotNull('requested_at')->orderBy('requested_at')->limit(1)->get($columns),
            'backup'=>(clone $objects)->whereNull('verified_at')->whereNull('evicted_at')->orderBy('created_at')->limit(1)->get($columns),
            'verify'=>(clone $objects)->where(fn($q)=>$q->where('verified_at','<',now()->subHours(6))->orWhere(fn($x)=>$x->whereNull('verified_at')->whereNotNull('evicted_at')))->orderBy('verified_at')->limit(3)->get($columns),
            'map_enabled'=>OdinRemoteMaps::enabled(),
            'maps'=>$mapJobs,
            'sync_minutes'=>(int)$settings->sync_minutes,
            'sync_now'=>$settings->sync_requested_at!==null && ($settings->last_sync_at===null || $settings->sync_requested_at>$settings->last_sync_at),
        ];
    }
    public function acknowledge(object $row, string $hash, int $bytes): void
    {
        abort_unless(hash_equals($row->sha256,$hash) && (int)$row->bytes===$bytes,422,'La copia de Windows no coincide.');
        self::lock($row->id)->block(5,function()use($row){
            DB::table('odin_archive_objects')->where('id',$row->id)->update(['verified_at'=>now(),'error'=>null,'retry_at'=>null,'updated_at'=>now()]);
        });
    }
    public function missing(object $row): void
    {
        self::lock($row->id)->block(5,function()use($row){
            DB::table('odin_archive_objects')->where('id',$row->id)->update(['verified_at'=>null,'requested_at'=>null,'error'=>'Copia Windows ausente o dañada','retry_at'=>now()->addHour(),'updated_at'=>now()]);
        });
    }
    public function error(object $row,string $message): void
    {
        self::lock($row->id)->block(5,function()use($row,$message){
            DB::table('odin_archive_objects')->where('id',$row->id)->update(['error'=>mb_substr($message,0,255),'retry_at'=>now()->addMinutes(2),'updated_at'=>now()]);
        });
    }
    public function restore(object $row,string $upload): void
    {
        Cache::lock('odin:archive:quota',300)->block(5,function()use($row,$upload){ self::lock($row->id)->block(5,function()use($row,$upload){
            $fresh=DB::table('odin_archive_objects')->where('id',$row->id)->first();
            abort_unless($fresh && $fresh->requested_at!==null,409);
            abort_unless(filesize($upload)===(int)$fresh->bytes && hash_equals($fresh->sha256,hash_file('sha256',$upload)),422,'Hash de recuperación incorrecto.');
            abort_unless($this->canRestore($fresh),507,'Espacio o cuota de caché insuficiente para recuperar ODIN.');
            $path=self::disk()->path(self::relative($fresh));
            if (!is_dir(dirname($path))) { @mkdir(dirname($path),0700,true); }
            $tmp=tempnam(dirname($path),'restore-');
            if ($tmp===false || realpath(dirname($tmp))!==realpath(dirname($path))) { if($tmp) @unlink($tmp); throw new RuntimeException('Temporal ODIN no disponible.'); }
            try {
                if (!copy($upload,$tmp) || !hash_equals($fresh->sha256,hash_file('sha256',$tmp)) || !rename($tmp,$path)) { throw new RuntimeException('No se pudo restaurar ODIN.'); }
                DB::table('odin_archive_objects')->where('id',$fresh->id)->update(['evicted_at'=>null,'requested_at'=>null,'verified_at'=>now(),'last_access_at'=>now(),'error'=>null,'retry_at'=>null,'updated_at'=>now()]);
            } finally { if(is_file($tmp)) @unlink($tmp); }
        }); });
    }
    /** Atomically register access or request rehydration. An already opened descriptor survives POSIX unlink. */
    public function openRevision(string $revision): array
    {
        $path=self::disk()->path(OdinCatalog::revisionPath($revision));
        $row=self::enabled()?DB::table('odin_archive_objects')->where('kind','revision')->where('source_id',$revision)->first():null;
        if (!$row) { return [OdinRptFile::open($path),false]; }
        return self::lock($row->id)->block(5,function()use($row,$path){
            $stream=OdinRptFile::open($path);
            if(is_resource($stream)) {
                DB::table('odin_archive_objects')->where('id',$row->id)->update(['last_access_at'=>now(),'requested_at'=>null]);
                return [$stream,false];
            }
            $fresh=DB::table('odin_archive_objects')->where('id',$row->id)->first();
            if(!$fresh || $fresh->verified_at===null) { return [false,false]; }
            abort_unless($this->canRestore($fresh),507,'Espacio o cuota de caché insuficiente para recuperar ODIN.');
            DB::table('odin_archive_objects')->where('id',$row->id)->whereNull('requested_at')->update(['requested_at'=>now(),'last_access_at'=>now()]);
            return [false,true];
        });
    }
    public function recent(): array
    {
        return DB::table('odin_recordings as r')->join('odin_revisions as v','v.id','=','r.current_revision_id')
            ->where('r.server_id',config('odin.server'))->where('r.policy_blocked',false)->where('r.is_hidden',false)->where('v.status','ready')
            ->orderByDesc('v.started_at')->orderBy('r.id')->limit((int)self::settings()->keep_recent)->pluck('r.id')->all();
    }
    public function cacheBytes(): int
    {
        return (int)DB::table('odin_archive_objects')->whereNull('evicted_at')->whereNotIn('recording_id',$this->recent())->sum('bytes') + app(OdinRemoteMaps::class)->historicalBytes();
    }
    public function canRestore(object $row): bool
    {
        // Hidden recordings must not be rehydrated into the local RPT cache.
        if (DB::table('odin_recordings')->where('id', $row->recording_id)->where('is_hidden', true)->exists()) return false;
        if(!self::room((int)$row->bytes)) return false;
        if(in_array($row->recording_id,$this->recent(),true)) return true;
        $usage=$this->cacheBytes();
        $extra=$row->evicted_at===null?0:(int)$row->bytes;
        return $usage+$extra <= (int)self::settings()->cache_mib*1048576;
    }
    public function request(object $row): bool
    {
        if(!$row->verified_at || !$this->canRestore($row)) return false;
        return (bool)DB::table('odin_archive_objects')->where('id',$row->id)->whereNull('requested_at')->update(['requested_at'=>now(),'retry_at'=>null]);
    }
    public function warmRecent(): void
    {
        $recent=$this->recent();
        $rows=DB::table('odin_archive_objects as a')->join('odin_recordings as r','r.current_revision_id','=','a.source_id')->where('a.kind','revision')->whereIn('r.id',$recent)->whereNotNull('a.evicted_at')->whereNotNull('a.verified_at')->whereNull('a.requested_at')->get(['a.*']);
        foreach($rows as $row){$this->request($row);}
    }
    /**
     * Hidden recordings have no place in the local RPT cache, even when younger
     * than cache_hours. Deletion is allowed only after an exact Windows backup
     * has been verified; manual or untracked files are never deleted.
     *
     * $recordingId limits the immediate cleanup after an administrator hides one
     * recording. Periodic maintenance also retries pending hidden recordings.
     */
    public function pruneHidden(bool $apply = false, ?string $recordingId = null): array
    {
        if (!self::enabled() || !config('odin.require_web_policy')) return [];

        $query = DB::table('odin_archive_objects as a')
            ->join('odin_recordings as r', 'r.id', '=', 'a.recording_id')
            ->where('r.server_id', config('odin.server'))
            ->where('r.is_hidden', true)
            ->whereNotNull('a.verified_at')
            ->whereNull('a.evicted_at')
            ->where('a.bytes', '<=', (int)config('odin.max_rpt_kib', 65536) * 1024)
            ->orderBy('a.created_at');
        if ($recordingId !== null) $query->where('r.id', $recordingId);

        $removed = [];
        foreach ($query->limit(100)->get(['a.*']) as $row) {
            $eligible = self::lock($row->id)->block(5, function () use ($row, $apply) {
                $fresh = DB::table('odin_archive_objects as a')
                    ->join('odin_recordings as r', 'r.id', '=', 'a.recording_id')
                    ->where('a.id', $row->id)->where('r.is_hidden', true)
                    ->where('r.server_id', config('odin.server'))
                    ->select('a.*')->first();
                if (!$fresh || !$fresh->verified_at || $fresh->evicted_at) return false;
                if ($fresh->kind === 'import') {
                    if (!DB::table('odin_imports')->where('id', $fresh->source_id)
                        ->where('status', 'lista')->whereNull('uploaded_by')->exists()) return false;
                    if (DB::table('odin_revisions as v')->where('v.import_id', $fresh->source_id)
                        ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('odin_archive_objects as a')
                            ->where('a.kind', 'revision')->whereColumn('a.source_id', 'v.id')
                            ->whereNotNull('a.verified_at'))->exists()) return false;
                }
                $path = self::disk()->path(self::relative($fresh));
                if (!is_file($path) || is_link($path) || filesize($path) !== (int)$fresh->bytes
                    || !hash_equals($fresh->sha256, hash_file('sha256', $path))) return false;
                if ($fresh->kind === 'revision' && app(\App\Services\Statistics\OdinStatisticsStore::class)
                    ->blocksEviction($fresh->source_id)) return false;
                if ($apply && config('odin.archive_prune_enabled')) {
                    if (!unlink($path)) return false;
                    DB::table('odin_archive_objects')->where('id', $fresh->id)
                        ->update(['evicted_at' => now(), 'requested_at' => null, 'updated_at' => now()]);
                }
                return true;
            });
            if ($eligible) $removed[] = ['id' => $row->id, 'kind' => $row->kind, 'bytes' => (int)$row->bytes];
        }
        return $removed;
    }

    /** Dry run unless explicitly enabled; never touch any Windows file. */
    public function prune(bool $apply=false): array
    {
        if(!self::enabled() || !config('odin.require_web_policy')) return [];
        // Hidden RPTs are pruned immediately after backup verification; no age grace period.
        $hiddenRemoved = $this->pruneHidden($apply);
        $settings=self::settings();
        $protected=$this->recent();
        $cutoff=now()->subHours((int)$settings->cache_hours);
        $candidates=DB::table('odin_archive_objects')->whereNotNull('verified_at')->where('verified_at','>=',now()->subHours(12))
            ->whereNull('requested_at')->whereNull('evicted_at')->where('created_at','<',$cutoff)
            ->where(fn($q)=>$q->whereNull('last_access_at')->orWhere('last_access_at','<',$cutoff))
            ->whereNotIn('recording_id',$protected)->where('bytes','<=',(int)config('odin.max_rpt_kib',65536)*1024)->orderBy('created_at')->limit(100)->get();
        $removed=[];
        foreach($candidates as $row) {
            $eligible=self::lock($row->id)->block(5,function()use($row,$cutoff,$apply){
                $fresh=DB::table('odin_archive_objects')->where('id',$row->id)->first();
                if(!$fresh || in_array($fresh->recording_id,$this->recent(),true) || !$fresh->verified_at || $fresh->verified_at<now()->subHours(12)->format('Y-m-d H:i:s') || $fresh->requested_at || $fresh->evicted_at || ($fresh->last_access_at && $fresh->last_access_at>=$cutoff->format('Y-m-d H:i:s'))) return false;
                if($fresh->kind==='import' && !DB::table('odin_imports')->where('id',$fresh->source_id)->where('status','lista')->whereNull('uploaded_by')->exists()) return false;
                // For an original, require each linked revision to have a separate verified copy, even if not yet evicted.
                if($fresh->kind==='import' && DB::table('odin_revisions as v')->where('v.import_id',$fresh->source_id)->whereNotExists(fn($q)=>$q->selectRaw('1')->from('odin_archive_objects as a')->where('a.kind','revision')->whereColumn('a.source_id','v.id')->whereNotNull('a.verified_at'))->exists()) return false;
                $path=self::disk()->path(self::relative($fresh));
                if(!is_file($path)||is_link($path)||filesize($path)!==(int)$fresh->bytes||!hash_equals($fresh->sha256,hash_file('sha256',$path))) return false;
                if($fresh->kind==='revision' && app(\App\Services\Statistics\OdinStatisticsStore::class)->blocksEviction($fresh->source_id)) return false;
                if($apply && config('odin.archive_prune_enabled')) {
                    if(!unlink($path)) return false;
                    DB::table('odin_archive_objects')->where('id',$fresh->id)->update(['evicted_at'=>now(),'updated_at'=>now()]);
                }
                return true;
            });
            if($eligible) $removed[]=['id'=>$row->id,'kind'=>$row->kind,'bytes'=>(int)$row->bytes];
        }
        return array_merge($hiddenRemoved, $removed);
    }
}
