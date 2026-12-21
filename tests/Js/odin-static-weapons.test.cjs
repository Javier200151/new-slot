const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const vm=require('node:vm');
const html=fs.readFileSync(path.join(__dirname,'../../resources/odin/viewer.html'),'utf8');
const start=html.indexOf('const nativeVehicleShapes = {');
const end=html.indexOf('const vehicleSpriteKeys=',start);
assert.ok(start>0&&end>start,'vehicle mapping exists');
const ctx=vm.createContext({});
vm.runInContext(html.slice(start,end),ctx);
const shape=(klass,native='',label='')=>ctx.vehicleShape(klass,native,label);

test('captured M2 elevated stationary gun is not drawn as a car',()=>{
  assert.equal(shape('I_COGUEF_Ametralladora_pesada_M2_de_50_elevada_WDL_01','', 'Ametralladora pesada M2 de .50 (elevada)'), 'static');
});
test('other stationary emplacements use existing static artwork',()=>{
  assert.equal(shape('B_HMG_01_high_F'), 'static');
  assert.equal(shape('O_GMG_01_F'), 'static');
  assert.equal(shape('B_Mortar_01_F'), 'static');
  assert.equal(shape('CUP_B_M2StaticMG_USMC'), 'static');
  assert.equal(shape('custom','StaticWeapon'), 'static');
  assert.equal(shape('unknown','','Ametralladora pesada M2'), 'static');
});
test('armed mobile vehicles and aircraft remain classified correctly',()=>{
  assert.equal(shape('CUP_B_HMMWV_M2_USA'), 'offroad');
  assert.equal(shape('CUP_I_CESSNA_T41_UNARMED_RACS','Plane'), 'plane');
  assert.equal(shape('I_COGUEF_RHIB_WDL_01','Ship'), 'boat');
  assert.equal(shape('B_MBT_01_cannon_F','Tank'), 'tank');
});
