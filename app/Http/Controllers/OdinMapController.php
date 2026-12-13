<?php

namespace App\Http\Controllers;

use App\Services\Odin\OdinCatalog;
use App\Services\Odin\OdinMapAssets;
use App\Services\Odin\OdinRemoteMaps;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

final class OdinMapController extends Controller
{
    public function manifest(Request $request, string $world)
    {
        abort_unless(OdinCatalog::canView($request->user()), 404);
        $map = OdinMapAssets::find($world);
        if (OdinRemoteMaps::enabled()) {
            $resolved=app(OdinRemoteMaps::class)->resolve($world,$map);
            abort_unless($resolved,404);
            $layers=[];
            foreach($resolved['layers'] as $type=>$source){
                $url=route('odin.maps.layer',['world'=>$world,'layer'=>$type],false);
                if($source['remote']) $url.='?v='.$source['remote']->sha256;
                $layers[]=['type'=>$type,'label'=>OdinMapAssets::LAYERS[$type]['label'],'url'=>$url];
            }
            return response()->json($resolved['definition']+['layers'=>$layers])->header('Cache-Control','private, no-store');
        }
        abort_unless($map, 404);
        try { $manifest = OdinMapAssets::manifest($map); }
        catch (\InvalidArgumentException) { abort(404); }
        return response()->json($manifest)->header('Cache-Control', 'private, no-store');
    }

    public function layer(Request $request, string $world, string $layer)
    {
        abort_unless(OdinCatalog::canView($request->user()), 404);
        $map = OdinMapAssets::find($world);
        $field = OdinMapAssets::LAYERS[$layer]['field'] ?? null;
        abort_unless($field,404);
        if(OdinRemoteMaps::enabled()){
            $maps=app(OdinRemoteMaps::class);$resolved=$maps->resolve($world,$map);
            $source=$resolved['layers'][$layer]??null;abort_unless($source,404);
            if($source['remote']){
                $row=$source['remote'];
                abort_if($request->has('v') && $request->query('v')!==$row->sha256,409,'La textura ha cambiado. Recarga el mapa.');
                [$stream,$bytes]=$maps->open($row,$source['local']);
                if(!is_resource($stream)) return response()->json(['estado'=>'cargando','mensaje'=>'Cargando textura desde el dedicado…'],202)->header('Cache-Control','private, no-store')->header('Retry-After','5');
                return response()->stream(function()use($stream){try{fpassthru($stream);}finally{fclose($stream);}},200,[
                    'Content-Type'=>'image/webp','Content-Length'=>(string)$bytes,'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff',
                ]);
            }
            $path=$source['local'];
        }else{
            abort_unless($map,404);
            $path=OdinMapAssets::availablePath($map->{$field},'webp');
        }
        abort_unless($path, 404);
        $disk = Storage::disk('odin');
        try { OdinMapAssets::validateImage($disk->path($path)); }
        catch (\InvalidArgumentException) { abort(404); }
        // BinaryFileResponse streams without loading an entire large WebP into PHP memory.
        return response()->file($disk->path($path), [
            'Content-Type' => 'image/webp', 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
