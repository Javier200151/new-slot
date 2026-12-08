const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const html = fs.readFileSync(require('node:path').join(__dirname, '../../resources/odin/viewer.html'), 'utf8');
const context = {};
vm.runInNewContext(html.match(/function playerOrbatSlot\(player,group,slots,players\)\{[\s\S]*?\n\}/)[0], context);
test('Odin matches the recorded nick to an unambiguous event ORBAT slot', () => {
    const player = {name:'Falcon'}, players = [player,{name:'Metal'}];
    const slot = {nick:' FALCON ',group:'ALPHA 2-1',name:'Fusilero',icon:'/storage/slots/rifle.png'};
    const other = {...slot,group:'RAVEN 1',name:'Médico'};
    assert.equal(context.playerOrbatSlot(player,'ALPHA 2-1',[slot],players),slot);
    assert.equal(context.playerOrbatSlot(player,'RAVEN 1',[slot,other],players),other);
    assert.equal(context.playerOrbatSlot(player,'unknown',[slot,other],players),null);
    assert.equal(context.playerOrbatSlot(player,'ALPHA 2-1',[slot,slot],players),null);
    assert.equal(context.playerOrbatSlot(player,'ALPHA 2-1',[slot],[...players,{name:'falcon'}]),null);
    assert.equal(context.playerOrbatSlot(player,'ALPHA 2-1',undefined,players),null);
});
test('Odin displays the icon only in the selected player card and keeps own-player label', () => {
    assert.ok(html.includes('role.className="roster-slot";role.textContent=slot.name'));
    assert.ok(html.includes('showSelectionSlot(focus?playerOrbatSlot'));
    assert.ok(html.includes('icon.pathname.startsWith("/storage/")'));
    assert.ok(html.includes('" (tú)"'));
});
