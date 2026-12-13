const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const html = fs.readFileSync(path.join(__dirname, '../../resources/odin/viewer.html'), 'utf8');
function loader(context) {
    const start = html.indexOf('async function readLocalMapLayers(key)');
    const end = html.indexOf('const tanoaBounds', start);
    assert.ok(start >= 0 && end > start);
    vm.createContext(context);
    vm.runInContext(html.slice(start, end), context);
    return context;
}
function base() {
    return {
        catalogPage: true, publicReplayPage: false, location: {origin:'https://www.squadalpha.es'},
        bundledMapData: Object.create(null), bundledMapLoads: new Map(),
        customLayerTypes: {orografia:'Orografía',satellite:'Satélite',relieve:'Relieve'}, URL, Object,
        AbortController, setTimeout, clearTimeout,
        File: class {constructor(data,name){this.data=data;this.name=name;}},
        base64ToBytes: bytes=>bytes, decodeMapImage: async file=>({name:file.name})
    };
}
function manifest(world='chernarus_2035') {
    return {bounds:{x:0,y:0,width:20480,height:20480},credit:'Original',layers:['orografia','satellite','relieve'].map(type=>({type,label:type==='satellite'?'Satélite · aérea 3D':type,url:`/odin/mapa/${world}/capas/${type}?v=original`}))};
}
test('Odin shows every original layer and only fetches the selected texture, never capas.js', async () => {
    const calls=[];
    const c=base();
    c.fetch=async url=>{
        calls.push(String(url));
        return String(url).endsWith('manifest.json') ? {ok:true,json:async()=>manifest()}: {ok:true,status:200,blob:async()=> 'webp'};
    };
    const layers=await loader(c).getBundledLayers('chernarus_2035');
    assert.equal(layers.length,3);
    assert.equal(layers[1].local.bounds.width,20480);
    assert.equal(layers[1].name,'Satélite · aérea 3D');
    assert.equal(layers[0].local.image,null);
    assert.deepEqual(calls,['/odin/mapa/chernarus_2035/manifest.json']);
    const f=await c.readBundledLayerFile(layers[1]);
    assert.equal(f.name,'chernarus_2035-satellite.webp');
    assert.deepEqual(calls,['/odin/mapa/chernarus_2035/manifest.json','https://www.squadalpha.es/odin/mapa/chernarus_2035/capas/satellite?v=original']);
});
test('Portable replays retain the original embedded map layers without contacting the server', async()=>{
    const c=base();c.catalogPage=false;c.bundledMapData.tanoa={bounds:{x:0,y:0,width:15360,height:15360},credit:'Original',layers:[{type:'satellite',bytes:'embedded'}]};
    c.fetch=async()=>{throw Error('offline');};
    const layers=await loader(c).getBundledLayers('tanoa');
    assert.equal(layers.length,1);assert.equal(layers[0].local.bounds.width,15360);
    assert.equal((await c.readBundledLayerFile(layers[0])).data[0],'embedded');
});
test('Odin does not fetch external or unrelated local layer URLs from the manifest', async()=>{
    const c=base();let count=0;
    c.fetch=async()=>{count++;return {ok:true,json:async()=>({bounds:{x:0,y:0,width:1,height:1},layers:[{type:'satellite',url:'https://example.net/private'},{type:'relieve',url:'/odin/mapa/other/capas/relieve'},{type:'orografia',url:'/odin/mapa/test/capas/relieve'}]})};};
    const layers=await loader(c).getBundledLayers('test');
    assert.equal(layers.length,0);assert.equal(count,1);
});
test('HTTP 202 is polled until the actual WebP is available; pending JSON is never decoded as an image', async()=>{
    const c=base();let polls=0,blobs=0;
    c.fetch=async url=>String(url).endsWith('manifest.json')?{ok:true,json:async()=>manifest('takistan')}:{ok:true,status:++polls<3?202:200,blob:async()=>{blobs++;return 'webp';}};
    const layers=await loader(c).getBundledLayers('takistan');
    c.textureWait=async()=>{};
    const file=await c.readBundledLayerFile(layers[0]);
    assert.equal(polls,3);assert.equal(blobs,1);assert.equal(file.data[0],'webp');
});
test('A stale texture or unavailable cache gives a retryable error instead of disappearing from the selector', async()=>{
    const c=base();let status=409;
    c.fetch=async url=>String(url).endsWith('manifest.json')?{ok:true,json:async()=>manifest('takistan')}:{ok:false,status};
    const layers=await loader(c).getBundledLayers('takistan');
    await assert.rejects(c.readBundledLayerFile(layers[2]),/cambiado/);
    status=507;
    await assert.rejects(c.readBundledLayerFile(layers[2]),/espacio/);
    assert.equal(layers.length,3);
});
test('Switching layers aborts a pending request and retains only one decoded large texture',async()=>{
    const c=base();
    c.fetch=async url=>String(url).endsWith('manifest.json')?{ok:true,json:async()=>manifest()}:{ok:true,status:200,blob:async()=> 'webp'};
    const layers=await loader(c).getBundledLayers('chernarus_2035');
    c.bundledLayers=layers;c.mapLayer=layers[0];c.refreshMapLayers=()=>{};
    let decode=0;c.decodeMapImage=async file=>{decode++;return {name:file.name};};
    const start=html.indexOf('let textureRequest=null;');const end=html.indexOf('async function atlasMap(key)',start);
    assert.ok(start>=0&&end>start);vm.runInContext(html.slice(start,end),c);
    const settle=()=>new Promise(resolve=>setImmediate(resolve));
    c.ensureSelectedTexture();await settle();
    assert.equal(decode,1);assert.ok(layers[0].local.image);
    c.mapLayer=layers[1];c.ensureSelectedTexture();await settle();
    assert.equal(decode,2);assert.equal(layers[0].local.image,null);assert.equal(layers[0].local.file,null);assert.ok(layers[1].local.image);
    let cancelled=false;
    const original=c.readBundledLayerFile;
    c.readBundledLayerFile=(layer,signal)=>layer===layers[2]?new Promise((resolve,reject)=>signal.addEventListener('abort',()=>{cancelled=true;reject(Error('aborted'));},{once:true})):original(layer,signal);
    c.mapLayer=layers[2];c.ensureSelectedTexture();
    c.mapLayer=layers[1];c.ensureSelectedTexture();await settle();
    assert.equal(cancelled,true);assert.equal(layers[2].loading,false);assert.equal(layers[2].error,null);assert.ok(layers[1].local.image);
});
