const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const html = fs.readFileSync(path.join(__dirname, '../../resources/odin/viewer.html'), 'utf8');

function fixture(){
    const nodes = new Map(), calls = [], rows = [{id:'test-id',title:'Test',hidden:false},{id:'other-id',title:'Other',hidden:true}];
    function node(){return {value:'',children:[],dataset:{},open:false, setAttribute(k,v){this[k]=v;}, append(...v){this.children.push(...v);},replaceChildren(...v){this.children=v;},addEventListener(k,v){this[k]=v;},showModal(){this.open=true;},close(){this.open=false;}};}
    const $=id=>{if(!nodes.has(id))nodes.set(id,node());return nodes.get(id);};
    const context={$ ,document:{createElement:node}, URLSearchParams, Intl, Date, clearTimeout, setTimeout, entries:[], session:null, playing:false, openTask:0,
        catalogPage:true,webContext:{canManageVisibility:false,csrf:'test'}, updateOperatives(){},loadWebCatalog(){},
        webResponse:async(url,options)=>{calls.push([url,options]);if(options.method==='PATCH'){const row=rows.find(r=>url.includes(r.id));row.hidden=JSON.parse(options.body).hidden;return {json:async()=>({...row})};}return {json:async()=>({data:rows.map(r=>({...r})),next_page_url:null})};}};
    const start=html.indexOf('function updateVisibilityButton()'),end=html.indexOf('$("sessions").onchange=',start);
    vm.runInNewContext(html.slice(start,end),context);
    return {context,$,calls,rows};
}

test('Odin management opens without selected replay, lists both states and changes only its own row', async()=>{
    const {context,$,calls,rows}=fixture();
    assert.equal($('sqa-visibility').hidden,true);
    $('sqa-visibility').onclick();assert.equal(calls.length,0);
    context.webContext.canManageVisibility=true;context.updateVisibilityButton();
    assert.equal($('sqa-visibility').disabled,false);
    $('sqa-visibility').onclick();await new Promise(setImmediate);
    assert.equal($('visibility-dialog').open,true);
    assert.equal($('visibility-rows').children.length,2);
    const eye=$('visibility-rows').children[0].children[1];
    await eye.onclick();assert.equal(rows[0].hidden,true);assert.equal(rows[1].hidden,true);
    assert.equal(calls[1][1].headers['X-CSRF-TOKEN'],'test');
    await eye.onclick();assert.equal(rows[0].hidden,false);assert.equal(rows[1].hidden,true);
    $('visibility-search').value='Test';$('visibility-from').value='2026-12-08';await context.loadVisibilityPage(1);
    assert.match(calls.at(-1)[0],/q=Test&from=2026-12-08/);
});

test('Odin normal selector omits hidden entries even with management permission',()=>{
    const {$,context}=fixture();context.entries=[{label:'Visible',hidden:false},{label:'Hidden',hidden:true}];
    context.Option=function(label,value){this.label=label;this.value=value;};
    vm.runInNewContext(html.slice(html.indexOf('function updateOperatives('),html.indexOf('async function importRPT(')),context);
    context.updateOperatives();assert.equal($('sessions').children.length,2);assert.equal($('sessions').children[1].label,'Visible');
});
