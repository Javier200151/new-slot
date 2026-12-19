const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const html=fs.readFileSync(path.join(__dirname,'../../resources/odin/viewer.html'),'utf8');
function section(from,to){
  const start=html.indexOf(from),end=html.indexOf(to,start);
  assert.ok(start>=0&&end>start,'viewer section should exist: '+from);
  return html.slice(start,end);
}
function sandbox(extra={}){return vm.createContext({...extra});}

test('offscreen tactical polyline and rotated rectangle culling preserves intersecting shapes',()=>{
  const c=sandbox({});
  vm.runInContext(section('const markerBoundsCache=', 'function drawReplayMapMarkers('),c);
  const project=p=>[p[0],200-p[1]];
  const inside=c.markerIntersectsViewport({shape:'POLYLINE',pos:[300,300],path:[-500,50,500,50]},project,[200,200]);
  assert.equal(inside,true,'polyline crossing viewport is visible, despite marker origin being outside');
  const outside=c.markerIntersectsViewport({shape:'POLYLINE',pos:[300,300],path:[500,500,600,600]},project,[200,200]);
  assert.equal(outside,false);
  const ellipse=c.markerIntersectsViewport({shape:'ELLIPSE',pos:[350,20],size:[150,1]},project,[200,200]);
  assert.equal(ellipse,true,'conservative rotated bounds must not clip visible map shapes');
});

test('sidebar detail snapshots are indexed for current selection and replay',()=>{
  const c=sandbox({session:{details:[[1,7,'old'],[9,7,'new'],[2,8,'other']]},selected:7});
  vm.runInContext(section('const replayEventsCache=', 'function selectedReplayEvents(){'),c);
  assert.equal(c.latestDetailAt(0),null);
  assert.equal(c.latestDetailAt(5)[2],'old');
  assert.equal(c.latestDetailAt(20)[2],'new');
  vm.runInContext('selected=8;',c);
  assert.equal(c.latestDetailAt(20)[2],'other');
  vm.runInContext('session={details:[[3,8,"different session"]]};',c);
  assert.equal(c.latestDetailAt(20)[2],'different session');
});

test('event menu renders 160 at a time instead of tens of thousands and keeps older events reachable',()=>{
  const children=[];
  function element(tag){
    const el={tag,children:[],dataset:{},attributes:{},hidden:false,
      append(...nodes){this.children.push(...nodes)},
      remove(){this.removed=true},
      setAttribute(k,v){this.attributes[k]=v},
      removeAttribute(k){delete this.attributes[k]}};
    return el;
  }
  const events=element('list');
  events.addEventListener=()=>{};
  const c=sandbox({
    document:{createElement:element,createDocumentFragment:()=>element('fragment')},
    $:id=>id==='events'?events:null,
    eventFilters:{querySelectorAll:()=>[]},
    formatTime:t=>String(t),ordnanceCaption:(_kind,label)=>label,
    closePopup:()=>{},draw:()=>{},time:0,
  });
  vm.runInContext(section('function eventLowerBound(', 'function draw(){'),c);
  vm.runInContext(section('const ODIN_EVENT_PAGE_SIZE=', 'let entries=[], importTask=0,'),c);
  vm.runInContext('eventListRows=Array.from({length:22000},(_,i)=>[i,1,"shot","Evento",null,null,null]);',c);
  c.appendEventListChunk();
  assert.equal(vm.runInContext('eventListButtons.size',c),160);
  assert.equal(vm.runInContext('eventListRendered',c),160);
  assert.match(vm.runInContext('eventMoreButton.textContent',c),/21840 restantes/);
  c.appendEventListChunk();
  assert.equal(vm.runInContext('eventListButtons.size',c),320);
  assert.equal(vm.runInContext('eventListRendered',c),320);
});

test('heavy map layers are cached and zoom/pan can use a preview between complete paints',()=>{
  assert.match(html,/const visionComposite=document.createElement\("canvas"\)/);
  assert.match(html,/if\(visionCacheKey===key\)\{ctx.drawImage\(visionComposite/);
  assert.match(html,/dottedVisionPattern\(\)/);
  assert.doesNotMatch(html,/for\(let y=2;y<h;y\+=6\)/);
  assert.match(html,/function paintMapInteractionPreview\(\)/);
  assert.match(html,/beginMapInteractionPreview\(\);const scale=mapScale\(\)/);
  assert.match(html,/Math.min\(window.devicePixelRatio\|\|1,1\.75\)/);
  assert.doesNotMatch(html,/\$\("events"\)\.querySelectorAll\("button"\)/);
});
