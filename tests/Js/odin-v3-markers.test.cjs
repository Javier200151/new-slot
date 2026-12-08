const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const html = fs.readFileSync(path.join(__dirname, '../../resources/odin/viewer.html'), 'utf8');
function context() {
    const c = {};
    vm.runInNewContext(html.slice(html.indexOf('function buildMarkerTracks('), html.indexOf('const statNumber')), c);
    vm.runInNewContext(html.slice(html.indexOf('function mapMarkerAt('), html.indexOf('function drawMapMarkerIcon(')), c);
    return c;
}
const row = (stamp, data) => [stamp, 2, 'mapMarker', '', [], [], data];
const style = [1,'ICON',[100,200],[1,1],90,'ColorBlue',1,'Marker','mil_dot','Solid'];
test('original V3 marker creation, recipient scope and deletion at playback time', () => {
    const c = context();
    const tracks = c.buildMarkerTracks([row(1,['set',1,style,1,0]),row(1,['scope',1,[2]]),row(3,['delete',1])]);
    assert.equal(tracks.length,1);
    assert.equal(c.mapMarkerAt(tracks[0],0),undefined);
    assert.equal(c.mapMarkerAt(tracks[0],1).viewers[0],2);
    assert.equal(c.mapMarkerAt(tracks[0],2).text,'Marker');
    assert.equal(c.mapMarkerAt(tracks[0],3),null);
});
test('original V3 polyline requires all chunks and rejects incomplete marker state',()=>{
    const c=context();
    const line=[0,'POLYLINE',[100,200],[1,1],0,'#ff0000',1,'Path','','Solid'];
    assert.equal(c.buildMarkerTracks([row(1,['set',2,line,0,4]),row(1,['path',2,[1,2]])]).length,0);
    const tracks=c.buildMarkerTracks([row(1,['set',2,line,0,4]),row(1,['path',2,[1,2]]),row(1,['path',2,[3,4]])]);
    assert.equal(JSON.stringify(tracks[0][0].state.path),'[1,2,3,4]');
});

test('original updated marker renderer respects local and restricted channel audiences',()=>{
    const c=context();
    const calls=[];
    c.ctx=new Proxy({}, {get(target,key){return target[key]??(()=>{});}});
    c.Path2D=class {constructor(path){this.path=path;}};
    c.time=1;
    const start=html.indexOf('function drawMapMarkerIcon(');
    vm.runInNewContext(html.slice(start,html.indexOf('function draw(){',start)),c);
    const marker=(channel,text,viewers=[])=>({stamp:0,state:{channel,shape:'ICON',pos:[10,20],size:[1,1],dir:0,color:'#ffffff',alpha:1,text,icon:'b_inf',brush:'Solid',viewers,path:[]}});
    const tracks=[[-1,'native'],[0,'global'],[16,'system'],[66,'local',[2]],[1,'side',[3]]].map(args=>[marker(...args)]);
    c.selected=2;
    assert.deepEqual(Array.from(c.drawReplayMapMarkers(tracks,p=>p,1),x=>x.text),['native','global','system','local']);
    c.selected=3;
    assert.deepEqual(Array.from(c.drawReplayMapMarkers(tracks,p=>p,1),x=>x.text),['native','global','system','side']);
    c.selected=null;
    assert.equal(c.drawReplayMapMarkers(tracks,p=>p,1).length,5);
    assert.equal(c.mapMarkerHalo('#fff'),'#15222b');
    assert.equal(c.mapMarkerHalo('#000'),'#fffaf0');
    assert.equal(c.mapMarkerColor('ColorDefault'),'#252627');
    c.ctx.measureText=text=>({width:text.length*8});
    c.ctx.strokeText=(...args)=>calls.push(args);
    c.drawMapMarkerLabels([{text:'Etiqueta de marcador',x:299,y:90,offset:12,color:'#fff',alpha:1,halo:'#000'}],300,100);
    assert.ok(calls.length>0);
    assert.ok(calls.every(([,x,y,max])=>x>=5&&x<300&&y>=10&&y<=100&&max<=250));
});

test('original vehicle menu uses radio choices, persists style and closes with focus restored',()=>{
    const input={checked:false};
    const saved=[];
    const menu={};
    const styles={querySelector:q=>{assert.equal(q,'input[value="b"]');return input;}};
    const c={localStorage:{getItem:()=> 'b',setItem:(k,v)=>saved.push([k,v])},$:id=>id==='vehicle-menu'?menu:styles,drawVehicleLegend:()=>{},draw:()=>{},closePopup:(p,focus)=>{assert.equal(p,menu);assert.equal(focus,true);}};
    vm.runInNewContext(html.slice(html.indexOf('let vehicleStyle="c";'),html.indexOf('function wheelPositions(')),c);
    assert.equal(input.checked,true);
    styles.onchange({target:{value:'a'}});
    assert.deepEqual(saved,[['odin.vehicleStyle','a']]);
    assert.match(html,/<details class="popup" id="vehicle-menu">/);
    assert.match(html,/for\(const popup of \[\$\("event-menu"\),vehicleMenu,\$\("map-textures"\)\]\)/);
});
