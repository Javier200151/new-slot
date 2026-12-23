const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.join(__dirname,'../../public/js/filament-game-servers-control.js'),'utf8');
function panel() {
    const window={};
    vm.runInNewContext(source,{window});
    const p=window.sqaMissionControl();
    p.activities=[
      {id:'evento:449',name:'Test',odinDefault:false,odinConfigured:false,odinPolicyReady:true,odinPolicyEnabled:true,odinPolicyProfile:'operativos'},
      {id:'evento:450',name:'Test 2',odinDefault:true,odinConfigured:true,odinPolicyReady:true,odinPolicyEnabled:true,odinPolicyProfile:'operativos'}
    ];
    p.selectedId='evento:449';
    return p;
}
test('ODIN inherits Mission Control default and supports either per-launch value',()=>{
    const p=panel();
    assert.equal(p.effectiveOdin,false);
    p.setLaunchOdin(true);
    assert.equal(p.effectiveOdin,true);
    assert.equal(p.hasOdinException,true);
    assert.equal(p.activities[0].odinDefault,false);
    p.setLaunchOdin(false);
    assert.equal(p.odinOverride,null);
    p.selectedId='evento:450';
    assert.equal(p.effectiveOdin,true);
    p.setLaunchOdin(false);
    assert.equal(p.effectiveOdin,false);
    assert.equal(p.activities[1].odinDefault,true);
});
test('ODIN no longer asks browser confirm and never offers OCAP controls',()=>{
    const p=panel();
    p.setLaunchOdin(true);
    assert.equal(p.effectiveOdin,true);
    assert.ok(!source.includes('effectiveOcap'));
    assert.ok(!source.includes('setLaunchOcap'));
    assert.ok(!source.includes("['OCAP',"));
});
test('physical launcher ODIN profile is server-supplied and cannot be selected by browser',()=>{
    const p=panel();
    assert.equal(p.effectiveOdinProfile,'operativos');
    const before=p.launchFingerprint(p.selectedActivity);
    p.odinProfile='forged';
    assert.equal(p.effectiveOdinProfile,'operativos');
    assert.equal(p.launchFingerprint(p.selectedActivity),before);
    p.setLaunchOdin(true);
    assert.notEqual(p.launchFingerprint(p.selectedActivity),before);
});
test('changing mission resets the exception and uses its default',()=>{
    const p=panel();
    p.canPick=()=>true;
    p.closeActivityPicker=()=>{};
    p.odinOverride=true;
    p.chooseActivity(p.activities[1]);
    assert.equal(p.odinOverride,null);
    assert.equal(p.effectiveOdin,true);
    assert.equal(p.effectiveOdinProfile,'operativos');
});
test('invalid policy blocks enabled requests but disabled policy does not block ordinary launching',()=>{
    const p=panel();
    p.activities[0].odinPolicyEnabled=false;
    p.activities[0].odinPolicyReady=false;
    p.activities[0].odinPolicyProfile=null;
    assert.equal(p.odinProfileComplete,true);
    p.activities[0].odinPolicyEnabled=true;
    assert.equal(p.odinProfileComplete,false);
});
