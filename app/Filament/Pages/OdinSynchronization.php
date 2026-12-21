<?php
namespace App\Filament\Pages;

use App\Services\Odin\OdinArchive;
use App\Jobs\ProcessOdinImport;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use UnitEnum;

class OdinSynchronization extends Page
{
    protected static string|UnitEnum|null $navigationGroup='ODIN y estadísticas';
    protected static string|BackedEnum|null $navigationIcon='heroicon-o-circle-stack';
    protected static ?string $navigationLabel='Sincronización ODIN';
    protected static ?string $title='ODIN — Almacenamiento y sincronización';
    protected static ?string $slug='odin-sincronizacion';
    protected string $view='filament.pages.odin-synchronization';
    public int $keepRecent=10;
    public int $cacheHours=24;
    public int $cacheMib=3072;
    public int $syncMinutes=5;

    public static function canAccess(): bool { return (bool) (auth()->user()?->hasRole('admin') && config('odin.enabled')); }
    public function mount(): void
    {
        abort_unless(static::canAccess(),403);
        if(OdinArchive::enabled()) {
            $s=OdinArchive::settings();$this->keepRecent=(int)$s->keep_recent;$this->cacheHours=(int)$s->cache_hours;$this->cacheMib=(int)$s->cache_mib;$this->syncMinutes=(int)$s->sync_minutes;
        }
    }
    private function authorizeArchive(): void { abort_unless(static::canAccess() && OdinArchive::enabled(),403); }
    public function saveSettings(): void
    {
        $this->authorizeArchive();
        $this->validate(['keepRecent'=>'required|integer|min:1|max:50','cacheHours'=>'required|integer|min:1|max:168','cacheMib'=>'required|integer|min:256|max:10240','syncMinutes'=>'required|integer|min:1|max:60']);
        DB::table('odin_archive_settings')->where('server_id',config('odin.server'))->update(['keep_recent'=>$this->keepRecent,'cache_hours'=>$this->cacheHours,'cache_mib'=>$this->cacheMib,'sync_minutes'=>$this->syncMinutes]);
        app(\App\Services\AuditLogger::class)->action('odin_archive_settings_updated',['keep_recent'=>$this->keepRecent,'cache_hours'=>$this->cacheHours,'cache_mib'=>$this->cacheMib,'sync_minutes'=>$this->syncMinutes]);
        Notification::make()->title('Configuración guardada')->success()->send();
    }
    public function synchronize(): void
    {
        $this->authorizeArchive(); OdinArchive::settings();
        DB::table('odin_archive_settings')->where('server_id',config('odin.server'))->update(['sync_requested_at'=>now()]);
        Notification::make()->title('Comprobación solicitada al dedicado')->success()->send();
    }
    public function retrySession(string $session): void
    {
        $this->authorizeArchive(); abort_unless(preg_match('/\A\d+(?:-\d+)*\z/D',$session)&&strlen($session)<=96,422);
        $row=DB::table('odin_archive_inventory')->where('session_id',$session)->where('status','error')->first(); abort_unless($row,404);
        if($row->import_id){
            $id=$row->import_id;
            if(!Str::isUuid($id)||!Storage::disk('odin')->exists('imports/'.$id.'.rpt')){Notification::make()->title('El original no está disponible en Linux. Revisa la copia Windows.')->danger()->send();return;}
            if(DB::table('odin_imports')->where('id',$id)->where('status','error')->update(['status'=>'pendiente','messages'=>null,'updated_at'=>now()])){ProcessOdinImport::dispatch($id);}
        }else{DB::table('odin_archive_inventory')->where('session_id',$session)->update(['status'=>'pending','retry_at'=>null,'error'=>null]);}
        $this->synchronize();
    }
    public function retryObject(string $id): void
    {
        $this->authorizeArchive(); abort_unless(Str::isUuid($id),422);
        DB::table('odin_archive_objects')->where('id',$id)->update(['retry_at'=>null]);
        Notification::make()->title('Reintento solicitado')->success()->send();
    }
    public function status(): array
    {
        abort_unless(static::canAccess(),403);
        if(!OdinArchive::enabled()) return ['enabled'=>false];
        $settings=OdinArchive::settings();$objects=DB::table('odin_archive_objects');
        return ['enabled'=>true,'settings'=>$settings,'connected'=>$settings->last_poll_at && now()->subMinutes(2)->lessThan(\Carbon\Carbon::parse($settings->last_poll_at)),
            'counts'=>DB::table('odin_archive_inventory')->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total','status')->all(),
            'cache_mib'=>round(app(OdinArchive::class)->cacheBytes()/1048576,1),
            'local_mib'=>round((clone $objects)->whereNull('evicted_at')->sum('bytes')/1048576,1),
            'verified'=>(clone $objects)->whereNotNull('verified_at')->count(),
            'remote'=>(clone $objects)->whereNotNull('evicted_at')->count(),
            'requested'=>(clone $objects)->whereNotNull('requested_at')->count(),
            'waiting'=>(clone $objects)->whereNull('verified_at')->count(),
            'sessions'=>DB::table('odin_archive_inventory')->orderByDesc('seen_at')->orderByDesc('session_id')->limit(50)->get(),
            'errors'=>(clone $objects)->whereNotNull('error')->orderByDesc('updated_at')->limit(20)->get(),
            'prune'=>(bool)config('odin.archive_prune_enabled'),
            'maps'=>\App\Services\Odin\OdinRemoteMaps::enabled()?app(\App\Services\Odin\OdinRemoteMaps::class)->status():null];
    }
}
