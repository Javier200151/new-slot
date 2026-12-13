<?php

namespace App\Services\Odin;

use App\Models\GameMap;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/** Immutable Windows map layer inventory. No executable cartography is served. */
final class OdinRemoteMaps
{
    public static function enabled(): bool
    {
        return OdinArchive::enabled() && OdinLaunchPolicy::strict() && (bool) config('odin.map_archive_enabled');
    }

    public static function layers() { return DB::table('odin_map_archive_layers'); }
    public static function terrains() { return DB::table('odin_map_archive_terrains'); }
    private static function lock(string $world) { return Cache::lock('odin:map:'.$world, 120); }
    public static function relative(object $row): string
    {
        if (!OdinMapAssets::validWorld($row->world) || !isset(OdinMapAssets::LAYERS[$row->type]) || !preg_match('/\A[a-f0-9]{64}\z/D',$row->sha256)) {
            throw new InvalidArgumentException('Identidad cartográfica inválida.');
        }
        return 'maps/remote/'.$row->world.'/'.$row->type.'/'.$row->sha256.'.webp';
    }
    private static function path(object $row): string { return OdinArchive::disk()->path(self::relative($row)); }
    private static function goodFile(string $path,int $bytes,string $hash): bool
    {
        return is_file($path) && !is_link($path) && filesize($path)===$bytes && hash_equals($hash,(string)hash_file('sha256',$path));
    }
    private static function fresh(object $row,int $minutes=15): bool
    {
        return $row->verified_at && $row->verified_at>=now()->subHours(12)->format('Y-m-d H:i:s') && $row->seen_at>=now()->subMinutes($minutes)->format('Y-m-d H:i:s');
    }
    /** Inventory is accepted only as a validated whole. A failed/partial scan never retires missing terrains. */
    public function inventory(array $items,bool $complete): array
    {
        $worlds=[];
        foreach($items as $item){
            $world=$item['world'];
            if(!OdinMapAssets::validWorld($world)||isset($worlds[$world])) throw new InvalidArgumentException('Terreno duplicado o inválido.');
            $definition=OdinMapAssets::definition($item['definition']);
            $types=[];
            foreach($item['layers'] as $layer){
                $type=$layer['type'];
                if(!isset(OdinMapAssets::LAYERS[$type])||isset($types[$type])) throw new InvalidArgumentException('Tipo de capa duplicado o inválido.');
                $types[$type]=$layer;
            }
            $worlds[$world]=['definition'=>$definition,'layers'=>$types,'source_files'=>$item['source_files'],'fresh'=>$item['fresh']];
        }
        if(!$worlds && $complete) throw new InvalidArgumentException('No se admite un inventario vacío completo.');
        Cache::lock('odin:map:inventory',300)->block(10,function()use($worlds,$complete){
            foreach($worlds as $world=>$item){
                self::lock($world)->block(10,function()use($world,$item){
                    DB::transaction(function()use($world,$item){
                        $old=self::terrains()->where('world',$world)->first();
                        $source=json_encode($item['source_files'],JSON_THROW_ON_ERROR);
                        $same=$old && json_decode($old->source_files,true)===$item['source_files'];
                        self::terrains()->updateOrInsert(['world'=>$world],['definition'=>json_encode($item['definition'],JSON_THROW_ON_ERROR),'source_files'=>$source,'available'=>true,'seen_at'=>now(),'verified_at'=>$item['fresh']?now():($same?$old->verified_at:null)]);
                        foreach($item['layers'] as $type=>$layer){
                            $row=self::layers()->where(['world'=>$world,'type'=>$type,'sha256'=>$layer['sha256']])->first();
                            if($row && (int)$row->bytes!==(int)$layer['bytes']) throw new InvalidArgumentException('Tamaño incoherente para el hash anunciado.');
                            self::layers()->where('world',$world)->where('type',$type)->where('sha256','!=',$layer['sha256'])->update(['active'=>false,'requested_at'=>null,'priority'=>false]);
                            $data=['active'=>true,'seen_at'=>now(),'verified_at'=>$layer['fresh']?now():$row?->verified_at];
                            if($row) self::layers()->where('id',$row->id)->update($data);
                            else self::layers()->insert($data+['id'=>(string)Str::uuid(),'world'=>$world,'type'=>$type,'sha256'=>$layer['sha256'],'bytes'=>$layer['bytes']]);
                        }
                        self::layers()->where('world',$world)->whereNotIn('type',array_keys($item['layers']))->update(['active'=>false,'requested_at'=>null,'priority'=>false]);
                    });
                });
            }
            if($complete){
                $missing=self::terrains()->whereNotIn('world',array_keys($worlds))->pluck('world');
                foreach($missing as $world) self::lock($world)->block(10,function()use($world){
                    self::terrains()->where('world',$world)->update(['available'=>false]);
                    self::layers()->where('world',$world)->update(['active'=>false,'requested_at'=>null,'priority'=>false]);
                });
            }
        });
        $this->warmRecent();
        return ['terrains'=>count($worlds),'layers'=>array_sum(array_map(fn($w)=>count($w['layers']),$worlds))];
    }

    public function recentWorlds(): array
    {
        $ids=app(OdinArchive::class)->recent();
        return DB::table('odin_recordings as r')->join('odin_revisions as v','v.id','=','r.current_revision_id')->whereIn('r.id',$ids)
            ->whereNotNull('v.world_id')->pluck('v.world_id')->map(fn($world)=>strtolower($world))->unique()->values()->all();
    }

    /** Local administrator uploads retain precedence. Different bounds must never be mixed. */
    public function resolve(string $world,?GameMap $map): ?array
    {
        if(!OdinMapAssets::validWorld($world)) return null;
        $remote=self::enabled()?self::terrains()->where('world',$world)->where('available',true)->first():null;
        $local=null;
        $path=$map?OdinMapAssets::availablePath($map->odin_metadata_path,'json'):null;
        if($path){try{$local=OdinMapAssets::metadata(OdinArchive::disk()->path($path));}catch(InvalidArgumentException){}}
        $definition=$remote?json_decode($remote->definition,true,16,JSON_THROW_ON_ERROR):null;
        // If a local metadata upload defines a different extent, keep its local layers separate.
        $compatible=!$local || !$definition || $local['bounds']==$definition['bounds'];
        $custom=$map && ($map->odin_metadata_path && str_starts_with($map->odin_metadata_path,OdinMapAssets::PREFIX.'uploads/'));
        if(!$compatible || $custom) $definition=$local??$definition;
        elseif(!$definition) $definition=$local;
        if(!$definition) return null;
        $remoteLayers=$remote && $compatible ? self::layers()->where('world',$world)->where('active',true)->get()->keyBy('type') : collect();
        $result=[];
        foreach(OdinMapAssets::LAYERS as $type=>$info){
            $localPath=$map && $local?OdinMapAssets::availablePath($map->{$info['field']},'webp'):null;
            $row=$remoteLayers->get($type);
            // A manually supplied layer is never replaced by the Windows inventory.
            if($localPath && (!$row || !str_starts_with($localPath,OdinMapAssets::PREFIX.'imports/'))){
                $result[$type]=['local'=>$localPath,'remote'=>null];
            }elseif($row){
                $result[$type]=['local'=>$localPath,'remote'=>$row];
            }
        }
        return ['definition'=>$definition,'layers'=>$result];
    }

    private function legacyPath(object $row,?string $relative=null): ?string
    {
        if(!$relative){
            $map=OdinMapAssets::find($row->world);
            $relative=$map?->{$this->field($row->type)};
            if(!$map || !$relative || !str_starts_with($relative,OdinMapAssets::PREFIX.'imports/')) return null;
        }
        if(!OdinMapAssets::storedPath($relative,'webp')) return null;
        $path=OdinArchive::disk()->path($relative);
        if(!is_file($path)||is_link($path)||filesize($path)!==(int)$row->bytes) return null;
        // Cache only the hash check, never the existence or the current inventory identity.
        $key='odin:map:legacy:'.hash('sha256',$path.':'.filemtime($path).':'.filesize($path).':'.$row->sha256);
        return Cache::remember($key,60,fn()=>self::goodFile($path,(int)$row->bytes,$row->sha256))?$path:null;
    }
    private function field(string $type): string { return OdinMapAssets::LAYERS[$type]['field']; }

    public function historicalBytes(): int
    {
        if(!self::enabled()) return 0;
        // Superseded copies are retained for review, but still count against quota.
        return (int)self::layers()->whereNotNull('cached_at')->where(fn($q)=>$q->where('active',false)->orWhereNotIn('world',$this->recentWorlds()))->sum('bytes');
    }
    private function canRestore(object $row): bool
    {
        if(!OdinArchive::room((int)$row->bytes)) return false;
        if(in_array($row->world,$this->recentWorlds(),true)) return true;
        return app(OdinArchive::class)->cacheBytes()+($row->cached_at?0:(int)$row->bytes)<=(int)OdinArchive::settings()->cache_mib*1048576;
    }
    private function request(object $row,bool $priority): void
    {
        if(!self::fresh($row)) abort(503,'El dedicado no ha confirmado recientemente esta textura.');
        if(!$this->canRestore($row)) abort(507,'Espacio o cuota de caché insuficiente para el mapa.');
        self::layers()->where('id',$row->id)->whereNull('requested_at')->update(['requested_at'=>now(),'retry_at'=>null]);
        if($priority) self::layers()->where('id',$row->id)->update(['priority'=>true,'last_access_at'=>now()]);
    }
    /** Open under the same lock as eviction. POSIX descriptors remain readable during unlink. */
    public function open(object $row,?string $legacy): array
    {
        return self::lock($row->world)->block(5,function()use($row,$legacy){
            $fresh=self::layers()->where('id',$row->id)->where('active',true)->first();abort_unless($fresh,409,'La textura ha cambiado.');
            $path=self::path($fresh);
            if(!is_file($path)||is_link($path)){
                if($fresh->cached_at){self::layers()->where('id',$fresh->id)->update(['cached_at'=>null]);$fresh->cached_at=null;}
                $path=$legacy?$this->legacyPath($fresh,$legacy):null;
            }
            if($path && is_file($path) && !is_link($path) && filesize($path)===(int)$fresh->bytes){
                $stream=@fopen($path,'rb');
                if(is_resource($stream)){
                    self::layers()->where('id',$fresh->id)->update(['last_access_at'=>now(),'requested_at'=>null,'priority'=>false]);
                    return [$stream,(int)$fresh->bytes];
                }
            }
            $this->request($fresh,true);
            return [null,0];
        });
    }
    public function warmRecent(): void
    {
        if(!self::enabled()) return;
        $worlds=$this->recentWorlds();
        foreach(self::layers()->whereIn('world',$worlds)->where('active',true)->whereNull('requested_at')->get() as $row){
            self::lock($row->world)->block(5,function()use($row){
                $fresh=self::layers()->where('id',$row->id)->where('active',true)->first();
                if(!$fresh||$fresh->requested_at||!self::fresh($fresh)) return;
                $map=OdinMapAssets::find($fresh->world);
                $resolved=$this->resolve($fresh->world,$map);
                if(($resolved['layers'][$fresh->type]['remote']->id??null)!==$fresh->id) return;
                if(is_file(self::path($fresh))&&!is_link(self::path($fresh))) return;
                if($this->legacyPath($fresh)) return;
                if($fresh->cached_at){self::layers()->where('id',$fresh->id)->update(['cached_at'=>null]);$fresh->cached_at=null;}
                if($this->canRestore($fresh)) $this->request($fresh,false);
            });
        }
    }
    public function jobs(): array
    {
        if(!self::enabled()) return [];
        if(Cache::add('odin:map:warm',true,60)) $this->warmRecent();
        return self::layers()->where('active',true)->whereNotNull('requested_at')
            ->where(fn($q)=>$q->whereNull('retry_at')->orWhere('retry_at','<=',now()))
            ->orderByDesc('priority')->orderBy('requested_at')->limit(1)->get(['id','world','type','sha256','bytes'])->all();
    }
    public function restore(string $id,string $upload): void
    {
        $row=self::layers()->where('id',$id)->first();abort_unless($row,404);
        abort_unless(self::goodFile($upload,(int)$row->bytes,$row->sha256),422,'Hash o tamaño de la textura incorrectos.');
        try{OdinMapAssets::validateImage($upload);}catch(InvalidArgumentException $e){abort(422,$e->getMessage());}
        Cache::lock('odin:archive:quota',300)->block(10,function()use($row,$upload){self::lock($row->world)->block(10,function()use($row,$upload){
            $fresh=self::layers()->where('id',$row->id)->where('active',true)->first();abort_unless($fresh && $fresh->requested_at,409);
            abort_unless($this->canRestore($fresh),507,'Espacio o cuota insuficiente.');
            $path=self::path($fresh);$directory=dirname($path);
            if(!is_dir($directory)&&!@mkdir($directory,0700,true)&&!is_dir($directory)) throw new RuntimeException('Directorio de caché no disponible.');
            $tmp=tempnam($directory,'map-');
            if(!$tmp||realpath(dirname($tmp))!==realpath($directory)){if($tmp) @unlink($tmp);throw new RuntimeException('Temporal cartográfico no disponible.');}
            try{
                if(!copy($upload,$tmp)||!self::goodFile($tmp,(int)$fresh->bytes,$fresh->sha256)||!rename($tmp,$path)) throw new RuntimeException('No se pudo guardar la textura.');
                self::layers()->where('id',$fresh->id)->update(['cached_at'=>now(),'last_access_at'=>now(),'requested_at'=>null,'priority'=>false,'error'=>null,'retry_at'=>null,'verified_at'=>now()]);
            }finally{if(is_file($tmp)) @unlink($tmp);}
        });});
    }
    public function error(string $id,string $message): void
    {
        $row=self::layers()->where('id',$id)->first();abort_unless($row,404);
        self::lock($row->world)->block(5,fn()=>self::layers()->where('id',$id)->whereNotNull('requested_at')->update(['error'=>mb_substr($message,0,255),'retry_at'=>now()->addMinutes(2)]));
    }
    public function prune(bool $apply=false): array
    {
        if(!self::enabled()) return [];
        $cutoff=now()->subHours((int)OdinArchive::settings()->cache_hours)->format('Y-m-d H:i:s');
        $rows=self::layers()->where('active',true)->whereNotIn('world',$this->recentWorlds())->whereNotNull('cached_at')->where('cached_at','<',$cutoff)->whereNull('requested_at')->where(fn($q)=>$q->whereNull('last_access_at')->orWhere('last_access_at','<',$cutoff))->limit(100)->get();
        $result=[];
        foreach($rows as $row){
            $ok=self::lock($row->world)->block(5,function()use($row,$cutoff,$apply){
                $fresh=self::layers()->where('id',$row->id)->first();
                if(!$fresh||!$fresh->active||!self::fresh($fresh)||$fresh->requested_at||!$fresh->cached_at||$fresh->cached_at>=$cutoff||($fresh->last_access_at&&$fresh->last_access_at>=$cutoff)||in_array($fresh->world,$this->recentWorlds(),true)) return false;
                $path=self::path($fresh);if(!self::goodFile($path,(int)$fresh->bytes,$fresh->sha256)) return false;
                if($apply&&config('odin.map_archive_prune_enabled')){
                    if(!unlink($path)) return false;
                    self::layers()->where('id',$fresh->id)->update(['cached_at'=>null]);
                }
                return true;
            });
            if($ok) $result[]=[$row->world,$row->type,(int)$row->bytes];
        }
        return $result;
    }

    /** Explicit maintenance only: retire matching imported layers and duplicate original staging files.
     * Never delete custom uploads, differing/superseded files, bundled Tanoa or a Windows original.
     */
    public function retireLegacy(bool $apply=false): array
    {
        if(!self::enabled()) return [];
        $apply=$apply&&(bool)config('odin.map_archive_prune_enabled');
        $result=[];$recent=$this->recentWorlds();
        foreach(self::terrains()->where('available',true)->get() as $terrain){
            $world=$terrain->world;
            if(!self::fresh($terrain)||$terrain->verified_at<now()->subMinutes(15)->format('Y-m-d H:i:s')) continue;
            self::lock($world)->block(10,function()use($world,$recent,$apply,&$result){
                $terrain=self::terrains()->where('world',$world)->where('available',true)->first();
                if(!$terrain||!self::fresh($terrain)||$terrain->verified_at<now()->subMinutes(15)->format('Y-m-d H:i:s')) return;
                $layers=self::layers()->where('world',$world)->where('active',true)->get();
                $map=OdinMapAssets::find($world);
                if($map){
                    $resolved=$this->resolve($world,$map);
                    foreach($layers as $row){
                        if(!self::fresh($row)||$row->verified_at<now()->subMinutes(15)->format('Y-m-d H:i:s')||$row->requested_at) continue;
                        if(($resolved['layers'][$row->type]['remote']->id??null)!==$row->id) continue;
                        $field=$this->field($row->type);$relative=$map->{$field};
                        if(!$relative||!preg_match('~\Amaps/cartography/imports/'.(int)$map->id.'/[a-fA-F0-9-]{36}\.webp\z~D',$relative)) continue;
                        $path=OdinArchive::disk()->path($relative);
                        if(!self::goodFile($path,(int)$row->bytes,$row->sha256)) continue;
                        $other=GameMap::query()->where('id','!=',$map->id)->where(function($q)use($relative){foreach(OdinMapAssets::LAYERS as $info)$q->orWhere($info['field'],$relative);})->exists();
                        if($other) continue;
                        $keep=in_array($world,$recent,true)||in_array($world,$this->recentWorlds(),true)
                            ||($row->last_access_at&&$row->last_access_at>=now()->subHours((int)OdinArchive::settings()->cache_hours)->format('Y-m-d H:i:s'));
                        $target=self::path($row);
                        // Adopt the protected local original into managed cache by a same-volume rename.
                        // This makes it eligible for normal 24-hour expiration when it stops being recent.
                        if($keep && file_exists($target) && !self::goodFile($target,(int)$row->bytes,$row->sha256)) continue;
                        if($apply){
                            $directory=dirname($target);
                            if($keep&&!is_dir($directory)&&!@mkdir($directory,0700,true)&&!is_dir($directory)) continue;
                            // No other map references this importer-owned immutable file. Clear the pointer
                            // first: on interruption the exact remote identity remains available.
                            $changed=DB::table('maps')->where('id',$map->id)->where($field,$relative)->update([$field=>null]);
                            if(!$changed) continue;
                            if($keep){
                                $ok=is_file($target)?@unlink($path):@rename($path,$target);
                                if($ok) self::layers()->where('id',$row->id)->update(['cached_at'=>now(),'last_access_at'=>now()]);
                            }else{$ok=@unlink($path);}
                            if(!$ok){DB::table('maps')->where('id',$map->id)->whereNull($field)->update([$field=>$relative]);continue;}
                        }
                        $result[]=[$world,($keep?'Conservar en caché ':'Retirar importado ').$row->type,(int)$row->bytes];
                    }
                }
                // The staging directory is not a replay source. Retire only exact known source files,
                // never a directory, unrecognised resource, custom file or symbolic link.
                $root=realpath((string)config('odin.map_staging_directory'));
                if(!$root) return;
                $directory=$root.DIRECTORY_SEPARATOR.$world;
                if(!is_dir($directory)||is_link($directory)||realpath($directory)!==$directory) return;
                $files=json_decode($terrain->source_files,true,16,JSON_THROW_ON_ERROR);
                foreach($layers as $row){
                    if(!self::fresh($row)||$row->verified_at<now()->subMinutes(15)->format('Y-m-d H:i:s')) continue;
                    $files[OdinMapAssets::LAYERS[$row->type]['file']]=['bytes'=>(int)$row->bytes,'sha256'=>$row->sha256];
                }
                foreach($files as $name=>$file){
                    if(!in_array($name,['mapa.json','capas.js','orografia.webp','satelite.webp','relieve.webp'],true)) continue;
                    $path=$directory.DIRECTORY_SEPARATOR.$name;
                    if(!self::goodFile($path,(int)$file['bytes'],$file['sha256'])) continue;
                    if($apply&&!unlink($path)) continue;
                    $result[]=[$world,'Staging '.$name,(int)$file['bytes']];
                }
            });
        }
        return $result;
    }
    public function status(): array
    {
        $rows=self::layers();$worlds=$this->recentWorlds();
        return ['terrains'=>self::terrains()->where('available',true)->count(), 'layers'=>(clone $rows)->where('active',true)->count(),
            'recent_worlds'=>$worlds,'cached'=>(clone $rows)->whereNotNull('cached_at')->count(),
            'cached_mib'=>round((clone $rows)->whereNotNull('cached_at')->sum('bytes')/1048576,1),
            'pending'=>(clone $rows)->whereNotNull('requested_at')->count(),'prune'=>(bool)config('odin.map_archive_prune_enabled'),
            'inventory'=>self::terrains()->orderBy('world')->get(), 'assets'=>(clone $rows)->where('active',true)->get()->groupBy('world')];
    }
}
