<?php
namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AuditOdinPolicy extends Command
{
    protected $signature = 'odin:auditar-politicas {--bloquear=* : UUID de grabación revisado y expresamente no autorizado}';
    protected $description = 'Lista importaciones automáticas sin lanzamiento autorizado y permite bloquear UUID revisados, sin borrar archivos';
    public function handle(): int
    {
        $query = DB::table('odin_recordings as r')->join('odin_revisions as v', 'v.id', '=', 'r.current_revision_id')
            ->join('odin_imports as i', 'i.id', '=', 'v.import_id')->leftJoin('odin_launches as l', 'l.id', '=', 'r.launch_id')
            ->whereNotNull('i.source_profile')->where(fn ($q) => $q->whereNull('l.id')->orWhere('l.enabled', false));
        $this->table(['UUID','Sesión','Título','Inicio UTC','Bloqueada'], (clone $query)->orderBy('v.started_at')->get(['r.id','r.odin_session_id','v.title','v.started_at','r.policy_blocked'])->map(fn ($r) => array_values((array) $r))->all());
        $ids = array_unique($this->option('bloquear'));
        foreach ($ids as $id) {
            if (! Str::isUuid($id) || !(clone $query)->where('r.id', $id)->exists()) { $this->error('UUID no elegible: '.$id); return self::FAILURE; }
        }
        foreach ($ids as $id) {
            DB::table('odin_recordings')->where('id', $id)->update(['policy_blocked'=>true,'is_hidden'=>true,'updated_at'=>now()]);
            app(\App\Services\AuditLogger::class)->automaticReceipt('odin_recording_policy_blocked',['recording_id'=>$id,'result'=>'bloqueada'],'odin-admin');
        }
        $this->info(count($ids).' grabaciones bloqueadas; archivos intactos.');
        return self::SUCCESS;
    }
}
