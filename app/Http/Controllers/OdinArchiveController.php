<?php
namespace App\Http\Controllers;

use App\Services\Odin\OdinArchive;
use App\Services\Odin\OdinLaunchPolicy;
use App\Services\Odin\OdinRptParser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class OdinArchiveController extends Controller
{
    private function authorizeCollector(Request $request): void
    {
        abort_unless(OdinArchive::enabled() && OdinLaunchPolicy::strict(),404);
        $hash=config('odin.import_token_hash'); $token=$request->bearerToken();
        abort_unless(is_string($hash)&&preg_match('/\A[a-f0-9]{64}\z/D',$hash)&&is_string($token)&&strlen($token)<=512&&hash_equals($hash,hash('sha256',$token)),401);
    }
    private function object(string $id): object
    {
        $row=DB::table('odin_archive_objects')->where('id',$id)->first(); abort_unless($row,404); return $row;
    }
    public function jobs(Request $request,OdinArchive $archive) { $this->authorizeCollector($request); return response()->json($archive->jobs())->header('Cache-Control','no-store'); }
    public function download(Request $request,string $id)
    {
        $this->authorizeCollector($request); $row=$this->object($id);
        $path=OdinArchive::disk()->path(OdinArchive::relative($row));
        $stream=OdinArchive::lock($id)->block(5,fn()=>@fopen($path,'rb'));
        abort_unless(is_resource($stream),404);
        return response()->stream(function()use($stream){try{fpassthru($stream);}finally{fclose($stream);}},200,['Content-Type'=>'application/octet-stream','Cache-Control'=>'no-store','Content-Length'=>(string)$row->bytes]);
    }
    public function ack(Request $request,OdinArchive $archive,string $id)
    {
        $this->authorizeCollector($request); $data=$request->validate(['sha256'=>['required','regex:/\A[a-f0-9]{64}\z/D'],'bytes'=>['required','integer','min:1']]);
        $archive->acknowledge($this->object($id),$data['sha256'],(int)$data['bytes']); return response()->noContent();
    }
    public function missing(Request $request,OdinArchive $archive,string $id) { $this->authorizeCollector($request); $archive->missing($this->object($id)); return response()->noContent(); }
    public function error(Request $request,OdinArchive $archive,string $id)
    {
        $this->authorizeCollector($request); $d=$request->validate(['message'=>['required','string','max:255']]);
        $archive->error($this->object($id),$d['message']); return response()->noContent();
    }
    public function restore(Request $request,OdinArchive $archive,string $id)
    {
        $this->authorizeCollector($request); $data=$request->validate(['file'=>['required','file','max:'.config('odin.max_rpt_kib',65536)]]);
        $archive->restore($this->object($id),$data['file']->getRealPath()); return response()->noContent();
    }
    public function inventory(Request $request)
    {
        $this->authorizeCollector($request);
        $d=$request->validate($this->inventoryRules());
        return response()->json($this->inspect($d))->header('Cache-Control','no-store');
    }
    private function inventoryRules(): array
    {
        return ['session_id'=>['required','string','max:96','regex:/\A\d+(?:-\d+)*\z/D'],'launch_id'=>['nullable','uuid'],'title'=>['required','string','max:255'],'sha256'=>['required','regex:/\A[a-f0-9]{64}\z/D'],'bytes'=>['required','integer','min:1'],'world'=>['required','string','max:100'],'scan_id'=>['required','uuid']];
    }
    public function batch(Request $request)
    {
        $this->authorizeCollector($request);
        $rules=['items'=>['required','array','min:1','max:25']];
        foreach($this->inventoryRules() as $key=>$rule){$rules['items.*.'.$key]=$rule;}
        $data=$request->validate($rules); $items=[];
        foreach($data['items'] as $d){$items[]=$this->inspect($d);}
        return response()->json(['items'=>$items])->header('Cache-Control','no-store');
    }
    private function inspect(array $d): array
    {
        $start=OdinLaunchPolicy::sessionTime($d['session_id']);
        try{$cutoff=OdinLaunchPolicy::time((string)config('odin.archive_cutoff_utc'));}catch(\Throwable){abort(503,'Fecha de corte ODIN no configurada.');}
        abort_unless($start && $start->greaterThanOrEqualTo($cutoff),422,'Sesión anterior al inicio oficial.');
        $launch=isset($d['launch_id'])?DB::table('odin_launches')->where('id',$d['launch_id'])->where('server_id',config('odin.server'))->where('collector_profile','operativos')->where('state','claimed')->where('enabled',true)->where('world',strtolower($d['world']))->first():null;
        $existing=DB::table('odin_archive_inventory')->where('session_id',$d['session_id'])->first();
        $same=$existing && hash_equals($existing->sha256,$d['sha256']);
        $importId=$same?$existing->import_id:null;
        $status='pending'; $error=null; $retryAt=null;
        $record=DB::table('odin_recordings as r')->join('odin_revisions as v','v.id','=','r.current_revision_id')->where('r.server_id',config('odin.server'))->where('r.odin_session_id',$d['session_id'])->where('r.policy_blocked',false)->first(['r.launch_id','v.closed']);
        if($launch) {
            try{(new OdinLaunchPolicy)->importLaunch((object)['server_id'=>config('odin.server'),'source_profile'=>'operativos'],['id'=>$d['session_id'],'launch_id'=>$launch->id,'world_id'=>$d['world']]);}
            catch(\InvalidArgumentException $e){$launch=null;$error=$e->getMessage();}
        }
        if(!$launch) {$status='blocked';$error=$error??'Sin autorización de lanzamiento';}
        // A closed revision is not proof that the newly inventoried SHA256 was imported.
        // Only a receipt bound to this exact inventory hash can complete an upload.
        elseif($importId) {
            $receipt=DB::table('odin_imports')->where('id',$importId)->first();
            $status=match($receipt?->status){'lista'=>'imported','error'=>'error','pendiente','procesando'=>'processing',default=>'pending'};
            if($status==='imported' && (!$record || $record->launch_id!==$launch->id)) {$status='error';$error='Importación sin revisión autorizada; requiere revisión.';}
            if($status==='error' && $error===null) {$error=mb_substr(implode(' ',json_decode($receipt->messages??'{}',true)['warnings']??[]),0,255);}
        } elseif($same && $existing->status==='error' && $existing->retry_at && $existing->retry_at>now()->format('Y-m-d H:i:s')) {$status='error';$error=$existing->error;$retryAt=$existing->retry_at;}
        DB::table('odin_archive_inventory')->updateOrInsert(['session_id'=>$d['session_id']],['launch_id'=>$d['launch_id']??null,'title'=>$d['title'],'sha256'=>$d['sha256'],'bytes'=>$d['bytes'],'import_id'=>$importId,'status'=>$status,'error'=>$error,'seen_at'=>now(),'scan_id'=>$d['scan_id'],'retry_at'=>$retryAt]);
        return ['session_id'=>$d['session_id'],'status'=>$status,'upload'=>$status==='pending','error'=>$error];
    }
    public function receipt(Request $request,string $session)
    {
        $this->authorizeCollector($request);
        $d=$request->validate(['sha256'=>['required','regex:/\A[a-f0-9]{64}\z/D'],'import_id'=>['nullable','uuid'],'error'=>['nullable','string','max:255']]);
        $row=DB::table('odin_archive_inventory')->where('session_id',$session)->where('sha256',$d['sha256'])->first(); abort_unless($row && $row->status!=='blocked',404);
        if(!empty($d['import_id'])) {
            abort_unless(DB::table('odin_imports')->where('id',$d['import_id'])->where('server_id',config('odin.server'))->where('source_profile','operativos')->where('expected_session_id',$session)->exists(),422);
            DB::table('odin_archive_inventory')->where('session_id',$session)->where('sha256',$d['sha256'])->update(['import_id'=>$d['import_id'],'status'=>'processing','error'=>null,'retry_at'=>null]);
        } else { DB::table('odin_archive_inventory')->where('session_id',$session)->where('sha256',$d['sha256'])->update(['status'=>'error','error'=>$d['error']??'Error de transferencia','retry_at'=>now()->addMinutes(10)]); }
        return response()->noContent();
    }
    public function synced(Request $request)
    {
        $this->authorizeCollector($request); $d=$request->validate(['scan_id'=>['required','uuid']]); OdinArchive::settings();
        DB::transaction(function()use($d){
            DB::table('odin_archive_inventory')->where(fn($q)=>$q->whereNull('scan_id')->orWhere('scan_id','!=',$d['scan_id']))->update(['status'=>'missing','error'=>'Archivo original no encontrado en el último inventario']);
            DB::table('odin_archive_settings')->where('server_id',config('odin.server'))->update(['last_sync_at'=>now(),'last_scan_id'=>$d['scan_id']]);
        });
        return response()->noContent();
    }
}
