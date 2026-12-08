const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.join(__dirname,'../../public/js/filament-game-servers-control.js'),'utf8');
function panel(confirm=true) {
    const window={confirm:()=>confirm};
    vm.runInNewContext(source,{window});
    const p=window.sqaMissionControl();
    p.activities=[{id:'event:449',name:'Test',ocap:true,odin:false,odinPolicyReady:true},{id:'event:450',name:'Test 2',ocap:false,odin:true,odinPolicyReady:true}];
    p.selectedId='event:449';
    return p;
}
test('ODIN inherits the activity and overrides in either direction without altering OCAP',()=>{
    const p=panel();
    assert.equal(p.effectiveOdin,false);
    p.setLaunchOdin(true,{});
    assert.equal(p.effectiveOdin,true);
    assert.equal(p.hasOdinException,true);
    assert.equal(p.effectiveOcap,true);
    assert.equal(p.activities[0].odin,false);
    p.setLaunchOdin(false,{});
    assert.equal(p.odinOverride,null);
    p.selectedId='event:450';
    assert.equal(p.effectiveOdin,true);
    p.setLaunchOdin(false,{});
    assert.equal(p.effectiveOdin,false);
    assert.equal(p.effectiveOcap,false);
    assert.equal(p.activities[1].odin,true);
});
test('declining exceptional ODIN change restores the input and preserves original fingerprint',()=>{
    const p=panel(false);
    const before=p.launchFingerprint(p.selectedActivity);
    const input={checked:true};
    p.setLaunchOdin(true,input);
    assert.equal(input.checked,false);
    assert.equal(p.odinOverride,null);
    assert.equal(p.launchFingerprint(p.selectedActivity),before);
});

test('new Launcher profile is supplied automatically and never picked by the user',()=>{
    const p=panel();
    p.activities[0].odinPolicyEnabled=true;
    p.activities[0].odinPolicyProfile='operativos';
    assert.equal(p.odinProfileComplete,true);
    assert.equal(p.effectiveOdinProfile,'operativos');
    const before=p.launchFingerprint(p.selectedActivity);
    p.odinProfile='forged';
    assert.equal(p.effectiveOdinProfile,'operativos');
    assert.equal(p.launchFingerprint(p.selectedActivity),before);
    p.activities[0].odinPolicyProfile='other';
    assert.notEqual(p.launchFingerprint(p.selectedActivity),before);
    assert.equal(p.effectiveOcap,true);
    assert.equal(p.effectiveOdin,false);
});

test('changing activity resets exception but keeps automatic physical profile for any mode',()=>{
    const p=panel();
    for (const activity of p.activities) {
        activity.odinPolicyEnabled=true;
        activity.odinPolicyProfile='operativos';
    }
    p.activities[1].mode='Campaña';
    p.canPick=()=>true;
    p.closeActivityPicker=()=>{};
    p.odinOverride=true;
    p.chooseActivity(p.activities[1]);
    assert.equal(p.odinOverride,null);
    assert.equal(p.effectiveOdinProfile,'operativos');
    assert.equal(p.odinProfileComplete,true);
    p.chooseActivity(p.activities[0]);
    assert.equal(p.effectiveOdinProfile,'operativos');
    assert.equal(p.odinProfileComplete,true);
});

test('disabled policy preserves ordinary launching; invalid enabled configuration blocks it',()=>{
    const p=panel();
    p.activities[0].odinPolicyEnabled=false;
    p.activities[0].odinPolicyReady=false;
    p.activities[0].odinPolicyProfile=null;
    assert.equal(p.effectiveOdinProfile,null);
    assert.equal(p.odinProfileComplete,true);
    p.activities[0].odinPolicyEnabled=true;
    assert.equal(p.odinProfileComplete,false);
});
