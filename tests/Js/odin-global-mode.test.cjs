const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const html=fs.readFileSync(path.join(__dirname,'../../resources/odin/viewer.html'),'utf8');
function section(from,to){
  const a=html.indexOf(from),b=html.indexOf(to,a);
  assert.ok(a>=0&&b>a,from);
  return html.slice(a,b);
}
function sandbox(){
  const c=vm.createContext({});
  vm.runInContext(section('function buildGlobalPlayback(', 'function parseRPT(input)'),c);
  return c;
}
const ai=(id,x,y,alive=true,kind='ai')=>[id,'O_soldier_F',kind,[x,y,0],alive,true,'','','hostile',90,-1];
const removed=id=>[id,'','removed',[0,0],false,false,'','','unknown',0,-1];
const state=(contacts,id)=>contacts.get(id);

test('Global tracks all enemy AI, including those never spotted by any player',()=>{
  const c=sandbox();
  const playback=c.buildGlobalPlayback([[0,[ai('e1',0,0),ai('e2',500,500)]],
    [4,[ai('e1',40,0),ai('e2',540,500)]], [5,[ai('e1',40,0,false)]],
    [8,[removed('e2')]]]);
  assert.equal(playback.enemies,2);
  assert.equal(c.globalContactsAt(playback,0).size,2);
  assert.equal(state(c.globalContactsAt(playback,2),'e1').motion.pos[0],20);
  assert.equal(state(c.globalContactsAt(playback,5),'e1').data[4],false,'destruction persists');
  assert.equal(c.globalContactsAt(playback,8).size,1,'deleted entity retired');
  assert.equal(c.globalContactsAt(playback,1).size,2,'backward seek restores contacts');
});
test('Global does not visually interpolate teleports and does not resurrect removed objects',()=>{
  const c=sandbox();
  const playback=c.buildGlobalPlayback([[0,[ai('teleport',0,0)]],[3,[ai('teleport',1000,0)]],
    [5,[removed('teleport')]]]);
  assert.equal(state(c.globalContactsAt(playback,1),'teleport').motion,null);
  assert.equal(state(c.globalContactsAt(playback,4),'teleport').data[3][0],1000);
  assert.equal(c.globalContactsAt(playback,6).size,0);
});
test('Global indexed playback handles long recordings without scanning old entities on each frame',()=>{
  const c=sandbox();
  const changes=[];
  for(let i=0;i<2000;i++)changes.push(ai('enemy-'+i,i*4,0));
  const rows=[[0,changes]];
  for(let t=4;t<3600;t+=4)rows.push([t,[ai('enemy-0',t,0)]]);
  const replay=c.buildGlobalPlayback(rows);
  const at=c.globalContactsAt(replay,3500);
  assert.equal(at.size,2000);
  assert.ok(replay.checkpoints.length>=30);
  assert.equal(c.globalContactsAt(replay,10).size,2000);
  assert.equal(c.globalContactsAt(replay,3550).size,2000);
});
test('Tactical content is a server-side filter and the UI has no privilege-escalating mode switch',()=>{
  assert.match(html,/const isGlobal=session\.odinMode==="global"/);
  assert.match(html,/contacts=isGlobal\?globalContactsAt\(session\.globalPlayback,time\):contactsAt\(aware\)/);
  assert.match(html,/recording\.odinMode=entry\.webId/);
  assert.match(html,/webContext\.canViewGlobal/);
  assert.doesNotMatch(html,/session\.odinMode\s*=\s*new URLSearchParams/);
});
test('RPT parser recognizes GLOBAL snapshots without changing the PLAYER/CONTACTS channel',()=>{
  const c=vm.createContext({});
  vm.runInContext('const colors={ai:"#f00",vehicle:"#ff0",emptyVehicle:"#aaa"};\n'+
    'function buildMarkerTracks(){return [];} function recoverRecordedImpacts(){} function countEnemiesSeen(){return 0;}',c);
  vm.runInContext(section('function readArray(source)', 'function buildMarkerTracks(rows)'),c);
  const text=[
    'ODIN START 1-2 Altis 850 global1 size=30720',
    'ODIN PLAYER 1-2 [0,1,"J","G",[0,0,0],[0,1,0],[],[],[],"",[]]',
    'ODIN GLOBAL 1-2 [1,[["i1","O_soldier_F","ai",[1,2,0],true,true,"","","hostile",0,-1]]]',
    'ODIN CONTACTS 1-2 [0,1,[]]',
    'ODIN END 1-2 2 finished'
  ].join('\n');
  const result=c.parseRPT(text);
  assert.equal(result.usable.length,1);
  assert.equal(result.skipped,0);
  assert.equal(result.usable[0].globalPlayback.enemies,1);
  assert.equal(result.usable[0].players.size,1);
});
test('real flat GLOBAL entities are adapted to the indexed playback format',()=>{
  const c=vm.createContext({});
  vm.runInContext('const colors={ai:"#f00",vehicle:"#ff0",emptyVehicle:"#aaa"};\n'+
    'function buildMarkerTracks(){return [];} function recoverRecordedImpacts(){} function countEnemiesSeen(){return 0;}',c);
  vm.runInContext(section('function readArray(source)', 'function buildMarkerTracks(rows)'),c);
  const id='2026-12-21-9-10-11-835-123188-1';
  const raw=[
    `ODIN START ${id} cur_mp 850 global1 size=20480`,
    `ODIN PLAYER ${id} [0,1,"J","G",[0,0,0],[0,1,0],[]]`,
    `ODIN GLOBAL ${id} [0.00100708,"2:312","I_COGUEF_Desertor_UGL_WDL_01","ai",[9760.62,5749.09,3.74031],114,[0,0,0],true,"GUER","","Ropata Naitaku",1]`,
    `ODIN GLOBAL ${id} [0.00100708,"2:315","I_COGUEF_Desertor_UGL_WDL_01","ai",[9759.27,5746.83,3.74024],105,[0,0,0],true,"GUER","","Lagi Tuikabe",1]`
  ].join('\n');
  const result=c.parseRPT(raw);
  assert.equal(result.skipped,0);
  assert.equal(result.usable.length,1);
  assert.equal(result.usable[0].globalPlayback.timeline.length,1);
  const contacts=c.globalContactsAt(result.usable[0].globalPlayback,1);
  assert.equal(contacts.size,2);
  assert.equal(contacts.get('2:312').data[3][0],9760.62);
  assert.equal(contacts.get('2:312').data[8],'unknown','faction alone does not establish hostility');
});

test('real flat GLOBAL aircraft and ship are rendered as vehicles, unknown kinds rejected',()=>{
  const c=vm.createContext({});
  vm.runInContext('const colors={ai:"#f00",vehicle:"#ff0",emptyVehicle:"#aaa"};\n'+
    'function buildMarkerTracks(){return [];} function recoverRecordedImpacts(){} function countEnemiesSeen(){return 0;}',c);
  vm.runInContext(section('function readArray(source)', 'function buildMarkerTracks(rows)'),c);
  const id='2026-12-21-9-10-11-835-123188-1';
  const sample=(kind,uid)=>`ODIN GLOBAL ${id} [1,"${uid}","B_Plane_CAS_01_F","${kind}",[100,200,3],180,[0,0,0],true,"WEST","","Aircraft",1]`;
  const raw=[`ODIN START ${id} Altis 850 global1 size=30720`,
    `ODIN PLAYER ${id} [0,1,"J","G",[0,0,0],[0,1,0],[]]`,
    sample('aircraft','plane'),sample('ship','boat'),sample('unknown','reject')].join('\n');
  const r=c.parseRPT(raw);
  assert.equal(r.skipped,1);
  assert.equal(r.usable.length,1);
  const contacts=c.globalContactsAt(r.usable[0].globalPlayback,2);
  assert.equal(contacts.size,2);
  assert.equal(contacts.get('plane').data[2],'vehicle');
  assert.equal(contacts.get('boat').data[2],'vehicle');
});
