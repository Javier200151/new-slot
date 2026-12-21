const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const html=fs.readFileSync(require('node:path').join(__dirname,'../../resources/odin/viewer.html'),'utf8');
const code=html.slice(html.indexOf('function focusLinkedPlayer()'),html.indexOf('function changeZoom('));
test('linked player frames 800 metres and respects maximum zoom',()=>{
 const ctx=vm.createContext({canvas:{clientWidth:1200,clientHeight:800},baseMapScale:()=>.05,maximumZoom:()=>30,zoom:1});
 vm.runInContext(code,ctx);ctx.focusLinkedPlayer();assert.equal(ctx.zoom,20);
 ctx.maximumZoom=()=>10;ctx.focusLinkedPlayer();assert.equal(ctx.zoom,10);
});
test('linked player scrolls only roster to selected row',()=>{
 const list={scrollTop:0,querySelectorAll:()=>[{dataset:{id:'7'},getBoundingClientRect:()=>({top:900,height:40})}],getBoundingClientRect:()=>({top:100,height:300})};
 const ctx=vm.createContext({$:()=>list,selected:7});vm.runInContext(code,ctx);ctx.revealLinkedPlayer();assert.equal(list.scrollTop,670);
 ctx.selected=8;ctx.revealLinkedPlayer();assert.equal(list.scrollTop,670);
});
