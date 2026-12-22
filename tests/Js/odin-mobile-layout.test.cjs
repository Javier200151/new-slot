const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const html=fs.readFileSync(path.join(__dirname,'../../resources/odin/viewer.html'),'utf8');

test('mobile navigation offers all five original sidebar features without replacing them',()=>{
  for(const name of ['players','medical','equipment','statistics','vehicle']){
    assert.match(html,new RegExp('data-odin-open="'+name+'"'));
    assert.match(html,new RegExp('data-odin-panel='+name));
  }
  assert.match(html,/class="odin-mobile-nav" aria-label="Paneles táctiles de ODIN"/);
  assert.match(html,/main>\.left,main>\.right\{display:none!important\}/);
  assert.match(html,/orientation:landscape/);
  assert.match(html,/env\(safe-area-inset-bottom/);
  assert.match(html,/function odinMobileClosePanel\(/);
  assert.match(html,/function odinMobileOpenPanel\(/);
  assert.match(html,/event\.key==='Escape'/);
  assert.match(html,/odinMobileQuery\.addEventListener\('change'/);
});

test('mobile timeline has 10-second controls and desktop keeps existing playback buttons',()=>{
  assert.match(html,/id="odin-mobile-back" aria-label="Retroceder diez segundos"/);
  assert.match(html,/id="odin-mobile-next" aria-label="Avanzar diez segundos"/);
  assert.match(html,/function odinMobileSeek\(delta\)/);
  assert.match(html,/Math\.max\(0,Math\.min\(session\.duration,time\+delta\)\)/);
  for(const id of ['play','seek','speed','fit','fullmap','plus','minus'])assert.match(html,new RegExp('id="'+id+'"'));
  assert.match(html,/\.odin-mobile-skip\{display:none\}/);
});

test('pinch gesture computes two-finger midpoint and prevents jerks on release',()=>{
  const begin=html.indexOf('// El mapa permite arrastrar con un dedo');
  const end=html.indexOf('new ResizeObserver(',begin);
  assert.ok(begin>=0&&end>begin);
  const zooms=[];
  const canvas={setPointerCapture(){},hasPointerCapture(){return false},getBoundingClientRect(){return {left:0,top:0,width:400,height:300}}};
  const context=vm.createContext({canvas,drag:null,selected:null,following:false,eventCenter:null,session:null,center:[0,0],time:0,mapPreview:null,zoom:1,Math,changeZoom:(...args)=>zooms.push(args),beginMapInteractionPreview(){},mapScale(){return 1},scheduleMapInteractionDraw(){}});
  vm.runInContext(html.slice(begin,end),context);
  const down=(pointerId,x,y)=>canvas.onpointerdown({pointerId,pointerType:'touch',clientX:x,clientY:y});
  const move=(pointerId,x,y)=>canvas.onpointermove({pointerId,pointerType:'touch',clientX:x,clientY:y});
  down(1,100,150);down(2,200,150);
  const geometry=vm.runInContext('odinPinchGeometry()',context);
  assert.equal(geometry.distance,100);
  assert.equal(geometry.x,-50);
  assert.equal(geometry.y,0);
  move(2,230,150);
  assert.equal(zooms.length,1);
  assert.ok(Math.abs(zooms[0][0]-1.3)<.001);
  canvas.onpointerup({pointerId:2});
  assert.equal(vm.runInContext('drag',context),null);
  assert.equal(vm.runInContext('odinPinchDistance',context),null);
});

test('tactical security mode controls are kept in mobile markup and not replaced by global mode',()=>{
  assert.match(html,/id="sqa-mode"/);
  assert.match(html,/role="switch" aria-checked="false" data-mode="tactical" hidden disabled/);
  assert.match(html,/id="map" aria-label="Mapa de la repetición"/);
  assert.match(html,/id="odin-mobile-follow"/);
  assert.match(html,/function odinStopFollowForGesture\(/);
});
