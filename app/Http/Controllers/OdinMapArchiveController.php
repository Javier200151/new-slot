<?php

namespace App\Http\Controllers;

use App\Services\Odin\OdinMapAssets;
use App\Services\Odin\OdinRemoteMaps;
use Illuminate\Http\Request;
use InvalidArgumentException;

final class OdinMapArchiveController extends Controller
{
    private function authorizeCollector(Request $request): void
    {
        abort_unless(OdinRemoteMaps::enabled(),404);
        $hash=config('odin.import_token_hash');$token=$request->bearerToken();
        abort_unless(is_string($hash)&&preg_match('/\A[a-f0-9]{64}\z/D',$hash)&&is_string($token)&&strlen($token)<=512&&hash_equals($hash,hash('sha256',$token)),401);
    }

    public function inventory(Request $request,OdinRemoteMaps $maps)
    {
        $this->authorizeCollector($request);
        $d=$request->validate([
            'complete'=>'required|boolean', 'items'=>'present|array|max:200',
            'items.*.world'=>['required','string','regex:/\A[a-z0-9_-]{1,100}\z/D','distinct'],
            'items.*.definition'=>'required|array:bounds,credit',
            'items.*.definition.bounds'=>'required|array:x,y,width,height',
            'items.*.definition.bounds.x'=>'required|numeric',
            'items.*.definition.bounds.y'=>'required|numeric',
            'items.*.definition.bounds.width'=>'required|numeric',
            'items.*.definition.bounds.height'=>'required|numeric',
            'items.*.definition.credit'=>'present|nullable|string|max:2048',
            'items.*.fresh'=>'required|boolean',
            'items.*.source_files'=>'required|array:metadata,script',
            'items.*.source_files.metadata'=>'required|array:bytes,sha256',
            'items.*.source_files.*'=>'array:bytes,sha256',
            'items.*.source_files.*.sha256'=>['required','regex:/\A[a-f0-9]{64}\z/D'],
            'items.*.source_files.*.bytes'=>'required|integer|min:1|max:536870912',
            'items.*.layers'=>'required|array|min:1|max:3',
            'items.*.layers.*'=>'array:type,sha256,bytes,fresh',
            'items.*.layers.*.type'=>'required|in:orografia,satellite,relieve',
            'items.*.layers.*.sha256'=>['required','regex:/\A[a-f0-9]{64}\z/D'],
            'items.*.layers.*.bytes'=>'required|integer|min:1|max:'.OdinMapAssets::MAX_IMAGE_BYTES,
            'items.*.layers.*.fresh'=>'required|boolean',
        ]);
        // Metadata is JSON, not an executable script. Validate exact keys and numeric bounds in the service.
        foreach($d['items'] as &$item){
            $item['definition']['credit']??='';
            $files=['mapa.json'=>$item['source_files']['metadata']];
            if(isset($item['source_files']['script'])) $files['capas.js']=$item['source_files']['script'];
            $item['source_files']=$files;
        }unset($item);
        try{return response()->json($maps->inventory($d['items'],(bool)$d['complete']))->header('Cache-Control','no-store');}
        catch(InvalidArgumentException $e){abort(422,$e->getMessage());}
    }
    public function restore(Request $request,OdinRemoteMaps $maps,string $id)
    {
        $this->authorizeCollector($request);
        $d=$request->validate(['file'=>'required|file|max:'.intdiv(OdinMapAssets::MAX_IMAGE_BYTES,1024)]);
        $maps->restore($id,$d['file']->getRealPath());
        return response()->noContent();
    }
    public function error(Request $request,OdinRemoteMaps $maps,string $id)
    {
        $this->authorizeCollector($request);
        $d=$request->validate(['message'=>'required|string|max:255']);
        $maps->error($id,$d['message']);return response()->noContent();
    }
}
