const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const html = fs.readFileSync(path.join(__dirname, '../../resources/odin/viewer.html'), 'utf8');

test('Odin eye is permission-gated and reversibly changes only selected recording', async () => {
    const nodes = new Map();
    const $ = id => {
        if (!nodes.has(id)) nodes.set(id, {dataset:{}, setAttribute(k,v){this[k]=v;}});
        return nodes.get(id);
    };
    $('sessions').value = '0';
    const entries = [{webId:'test-id', hidden:false}, {webId:'other-id',hidden:false}];
    const calls = [];
    const context = {$, entries, catalogPage:true, webContext:{canManageVisibility:false,csrf:'test'},
        updateOperatives(){}, openEntry(){}, webResponse:async (url,options)=>{
            calls.push([url,options]);
            return {json:async()=>({id:'test-id',hidden:JSON.parse(options.body).hidden})};
        }};
    const start = html.indexOf('function selectedVisibilityEntry()');
    const end = html.indexOf('$("sessions").onchange=',start);
    vm.runInNewContext(html.slice(start,end),context);
    context.updateVisibilityButton();
    assert.equal($('sqa-visibility').hidden,true);
    await $('sqa-visibility').onclick();
    assert.equal(calls.length,0);
    context.webContext.canManageVisibility=true;
    context.updateVisibilityButton();
    assert.equal($('sqa-visibility').disabled,false);
    await $('sqa-visibility').onclick();
    assert.equal(entries[0].hidden,true);
    assert.equal(entries[1].hidden,false);
    assert.equal(calls[0][1].method,'PATCH');
    assert.equal(calls[0][1].headers['X-CSRF-TOKEN'],'test');
    assert.equal($('sqa-visibility-slash').visibility,'visible');
    await $('sqa-visibility').onclick();
    assert.equal(entries[0].hidden,false);
    $('sessions').value='';
    context.updateVisibilityButton();
    assert.equal($('sqa-visibility').disabled,true);
});
