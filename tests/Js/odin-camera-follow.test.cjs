const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const html=fs.readFileSync(require('node:path').join(__dirname,'../../resources/odin/viewer.html'),'utf8');
test('drag releases camera without changing selected player or jumping from its position',()=>{
 const ctx=vm.createContext({canvas:{setPointerCapture(){}},selected:7,following:true,eventCenter:null,center:[0,0],drag:null,mapPreview:null,time:20,session:{players:new Map([[7,{frames:[]} ]])},sampleAt:()=>({pos:[100,200]}),mapScale:()=>2,beginMapInteractionPreview(){},scheduleMapInteractionDraw(){}});
 vm.runInContext(html.slice(html.indexOf('const odinTouchPoints=new Map()'),html.indexOf('new ResizeObserver',html.indexOf('canvas.onpointerdown='))),ctx);
 ctx.canvas.onpointerdown({button:0,clientX:10,clientY:10,pointerId:1});
 assert.equal(ctx.following,true);
 ctx.canvas.onpointermove({clientX:30,clientY:20});
 assert.equal(ctx.following,false);assert.equal(ctx.selected,7);assert.deepEqual(Array.from(ctx.center),[90,205]);
 ctx.canvas.onpointermove({clientX:40,clientY:20});assert.deepEqual(Array.from(ctx.center),[85,205]);
 ctx.canvas.onlostpointercapture({pointerId:1});assert.equal(ctx.drag,null);
});
test('deep link uses recording player id and defaults to tactical mode',()=>{
 assert.match(html,/openEntry\(index,params.has\("t"\).*"tactical",params.get\("jugador"\)\)/);
 assert.match(html,/recording.players.has\(Number\(playerId\)\)/);
 assert.match(html,/selected=id;following=true;eventCenter=null;draw\(\)/);
});
