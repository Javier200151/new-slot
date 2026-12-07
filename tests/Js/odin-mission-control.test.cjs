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
