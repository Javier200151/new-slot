const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const html=fs.readFileSync(path.join(__dirname,'../../resources/odin/viewer.html'),'utf8');
function section(start,end){const a=html.indexOf(start),b=html.indexOf(end,a);assert.ok(a>=0&&b>a);return html.slice(a,b);}
const contact=(id,pos,type='vehicle')=>[id,'CUP_I_CESSNA_T41_UNARMED_RACS',type,pos,true,true,'Plane','T-41 Mescalero','hostile',90,-1];
const observer=(contacts,pos=[0,0],angle=0)=>[{frames:[{stamp:0,contacts}]},{frame:{stamp:0,contacts,medical:['Consciente']},index:0,next:null,ratio:0,pos,angle,active:true}];
test('tactical fog rejects aircraft contact 13 km away despite CONTACTS record',()=>{
 const ctx=vm.createContext({colors:{ai:'#f00',vehicle:'#ff0',emptyVehicle:'#aaa'},vehicleMotion:()=>null});
 vm.runInContext(section('function contactKey(contact)', 'function eventAffectsPlayer('),ctx);
 const contacts=ctx.contactsAt([observer([contact('aircraft',[-10200,-8500,0])])]);
 assert.equal(contacts.size,0);
});
test('tactical fog retains vehicle within 850 m and facing observer but not behind',()=>{
 const ctx=vm.createContext({colors:{ai:'#f00',vehicle:'#ff0',emptyVehicle:'#aaa'},vehicleMotion:()=>null});
 vm.runInContext(section('function contactKey(contact)', 'function eventAffectsPlayer('),ctx);
 assert.equal(ctx.contactsAt([observer([contact('near',[600,0,0])])]).size,1);
 assert.equal(ctx.contactsAt([observer([contact('behind',[-100,0,0])])]).size,0);
 assert.equal(ctx.contactsAt([observer([contact('distant',[851,0,0])])]).size,0);
});
test('global aircraft and ship get typed silhouettes from flat samples',()=>{
 const ctx=vm.createContext({colors:{ai:'#f00',vehicle:'#ff0',emptyVehicle:'#aaa'},vehicleMotion:()=>null});
 vm.runInContext('function buildMarkerTracks(){return [];} function recoverRecordedImpacts(){} function countEnemiesSeen(){}',ctx);
 vm.runInContext(section('function readArray(source)','function buildMarkerTracks(rows)'),ctx);
 const id='2026-12-21-9-10-11-835-123188-1';
 const text=[`ODIN START ${id} UMB_Colombia 850 global1 size=20480`,
  `ODIN PLAYER ${id} [0,1,"Rylod","G",[0,0,0],[1,0,0],[],[],[]]`,
  `ODIN GLOBAL ${id} [0,"2:97","CUP_I_CESSNA_T41_UNARMED_RACS","aircraft",[100,0,0],90,[0,0,0],true,"GUER","","T-41 Mescalero",1]`,
  `ODIN GLOBAL ${id} [0,"3:8","vtx_MH60M","aircraft",[120,0,0],90,[0,0,0],true,"WEST","","MH-60M",1]`,
  `ODIN GLOBAL ${id} [0,"5:1","I_COGUEF_RHIB_WDL_01","ship",[140,0,0],90,[0,0,0],true,"GUER","","RHIB",1]`].join('\n');
 const res=ctx.parseRPT(text);
 assert.equal(res.skipped,0);
 const items=ctx.globalContactsAt(res.usable[0].globalPlayback,0);
 assert.equal(items.get('2:97').data[6],'Plane');
 assert.equal(items.get('3:8').data[6],'Helicopter');
 assert.equal(items.get('5:1').data[6],'Ship');
});
