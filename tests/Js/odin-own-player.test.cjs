const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const html = fs.readFileSync(require('node:path').join(__dirname, '../../resources/odin/viewer.html'), 'utf8');
const context = {};
vm.runInNewContext(html.match(/function rosterOwnPlayerId\(players,nick\)\{[\s\S]*?\n\}/)[0], context);
test('Odin identifies only an unambiguous matching nickname', () => {
    const players = [{id:1,name:'Metal'}, {id:2,name:'KutteR'}, {id:3,name:'Metal2'}];
    assert.equal(context.rosterOwnPlayerId(players, ' metal '), 1);
    assert.equal(context.rosterOwnPlayerId(players, 'Kutter'), 2);
    for (const nick of [null, undefined, '', 'Met', 'Unknown']) assert.equal(context.rosterOwnPlayerId(players, nick), null);
    assert.equal(context.rosterOwnPlayerId([...players,{id:4,name:'METAL'}], 'Metal'), null);
    assert.ok(html.includes('label.textContent=name+(id!==null&&id===ownId?" (tú)":"");'));
    assert.ok(html.includes('rosterOwnPlayerId(session.players.values(),webContext.viewerNick)'));
    assert.ok(html.includes('page.querySelector("#odin-web-context")?.replaceChildren()'));
});
