const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.resolve(__dirname, '../../public/js/events.js'), 'utf8');
test('context slot picker excludes occupied user and ally slots', () => {
    const slot = (key, user, ally, occupied) => ({dataset:{slotKey:key,occupantUserId:user,occupantAllyId:ally},classList:{contains:()=>occupied}});
    const slots = [slot('free','','',false),slot('user','1','',true),slot('ally','','3',true),slot('stale','2','',false)];
    const context = {document:{querySelectorAll:()=>slots}};
    const start = source.indexOf('    const contextFreeSlots =');
    const end = source.indexOf('    let contextMenu',start);
    vm.runInNewContext(source.slice(start,end)+'\nthis.pick = contextFreeSlots;',context);
    assert.deepEqual(Array.from(context.pick(),s=>s.dataset.slotKey),['free']);
});
test('context mutations carry original source and explicit empty destination', () => {
    const start = source.indexOf('    const openContextMenu =');
    const end = source.indexOf("    document.addEventListener('contextmenu'",start);
    const code = source.slice(start,end);
    assert.match(code,/expected_source_slot:sourceKey/);
    assert.match(code,/expected_target_user_id:null, expected_target_ally_id:null/);
    assert.match(code,/expected_target_user_id:userId/);
    assert.match(code,/hasAttribute\('data-context-can-reserve'\)/);
});

test('reserve context exposes only assignment and cancel and rejects stale source or occupied target', async () => {
    const buttons = [], requests = [], errors = [];
    let members = [], free = true, choose;
    const reserve = {dataset:{slotKey:'__reservation__'},querySelectorAll:()=>members};
    const target = {dataset:{slotKey:'alpha-medic',contextSlotName:'Alpha · Médico'}};
    const player = {dataset:{userId:'7',userName:'Player',sourceSlotKey:'__reservation__'},closest:()=>reserve,hasAttribute:()=>false};
    members = [player];
    const element = () => ({append(){},style:{},querySelector:()=>null,offsetWidth:100,offsetHeight:100});
    const sandbox = {busy:false,closeContextMenu(){buttons.length=0;},findOrbatSlot:key=>key==='__reservation__'?reserve:target,
        contextFreeSlots:()=>free?[target]:[],contextButton:(label,callback)=>{buttons.push({label,callback});return {};},
        contextPicker:(_title,items,callback)=>{assert.equal(items[0].key,'alpha-medic');choose=callback;},
        sendOrbatAction:async (_slot,payload,key)=>requests.push({payload,key}),showOrbatToast:message=>errors.push(message),
        document:{createElement:element,body:{append(){}}},innerWidth:1000,innerHeight:800,contextMenu:null};
    const start = source.indexOf('    const openContextMenu =');
    const end = source.indexOf("    document.addEventListener('contextmenu'",start);
    vm.runInNewContext(source.slice(start,end)+'\nthis.open = openContextMenu;',sandbox);
    sandbox.open(player,10,10);
    assert.deepEqual(buttons.map(b=>b.label),['Asignar desde reserva','Cancelar']);
    buttons[0].callback();
    await choose({key:'alpha-medic'});
    assert.equal(requests.length,1);
    assert.deepEqual(JSON.parse(JSON.stringify(requests[0])),{payload:{action:'assign',assignee_type:'user',assignee_id:'7',expected_source_slot:'__reservation__',expected_target_user_id:null,expected_target_ally_id:null},key:'alpha-medic'});
    members=[]; await choose({key:'alpha-medic'});
    members=[player]; free=false; await choose({key:'alpha-medic'});
    assert.equal(requests.length,1); assert.equal(errors.length,2);
});
test('context trigger is hidden by default and enabled on touch-first devices only', () => {
    const css = fs.readFileSync(path.resolve(__dirname,'../../public/css/events.css'),'utf8');
    const view = fs.readFileSync(path.resolve(__dirname,'../../resources/views/events/partials/orbat-reservations.blade.php'),'utf8');
    assert.match(css,/\.event-orbat-context-trigger\s*\{\s*display:none/);
    assert.match(css,/@media \(hover: none\) and \(pointer: coarse\)\s*\{\s*\.event-orbat-context-trigger\s*\{\s*display:inline-flex/);
    assert.match(source,/matchMedia\('\(hover: none\) and \(pointer: coarse\)'\)/);
    assert.match(view,/@if\(\$canDragReservation\)[\s\S]*?data-orbat-context-open/);
});
