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
    vm.runInNewContext(html.slice(start, end), context);
    return context;
}
function base() {
    return {
        catalogPage: true, publicReplayPage: false, location: {origin:'https://www.squadalpha.es'},
        bundledMapData: Object.create(null), bundledMapLoads: new Map(),
        customLayerTypes: {satellite:'Satélite'}, URL, Object,
        File: class {constructor(data,name){this.data=data;this.name=name;}},
        base64ToBytes: bytes=>bytes, decodeMapImage: async file=>({name:file.name})
    };
}
test('Odin uses the map object manifest and original bounds, without executing capas.js', async () => {
    const calls=[];
    const c=base();
    c.fetch=async url=>{
        calls.push(String(url));
        return String(url).endsWith('manifest.json') ? {ok:true,json:async()=>({bounds:{x:0,y:0,width:20480,height:20480},credit:'Original',layers:[{type:'satellite',label:'Satélite · aérea 3D',url:'/odin/mapa/chernarus_2035/capas/satellite'}]})}
            : {ok:true,blob:async()=> 'webp'};
    };
    const layers=await loader(c).getBundledLayers('chernarus_2035');
    assert.equal(layers.length,1);
    assert.equal(layers[0].local.bounds.width,20480);
    assert.equal(layers[0].name,'Satélite · aérea 3D');
    assert.deepEqual(calls,['/odin/mapa/chernarus_2035/manifest.json','https://www.squadalpha.es/odin/mapa/chernarus_2035/capas/satellite']);
});
test('Portable replays retain the original embedded map layers without contacting the server', async()=>{
    const c=base();c.catalogPage=false;c.bundledMapData.tanoa={bounds:{x:0,y:0,width:15360,height:15360},credit:'Original',layers:[{type:'satellite',bytes:'embedded'}]};
    c.fetch=async()=>{throw Error('offline');};
    const layers=await loader(c).getBundledLayers('tanoa');
    assert.equal(layers.length,1);assert.equal(layers[0].local.bounds.width,15360);
});
test('Odin does not fetch external layer URLs from the manifest', async()=>{
    const c=base();let count=0;
    c.fetch=async()=>{count++;return {ok:true,json:async()=>({bounds:{x:0,y:0,width:1,height:1},layers:[{type:'satellite',url:'https://example.net/private'}]})};};
    const layers=await loader(c).getBundledLayers('test');
    assert.equal(layers.length,0);assert.equal(count,1);
});
