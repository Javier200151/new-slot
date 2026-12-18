const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
test('badge opens its corresponding native dialog and outside click closes it',()=>{
    let click;
    const dialog={open:false, showModal(){this.open=true}, close(){this.open=false},getBoundingClientRect(){return {left:20,top:20,right:100,bottom:100}},closest(selector){return selector==='dialog.sqa-stat-badge-dialog'?this:null}};
    const doc={addEventListener(_,fn){click=fn},getElementById(id){assert.equal(id,'badge-1');return dialog}};
    vm.runInNewContext(fs.readFileSync('public/js/sqa-statistics-badges.js','utf8'),{document:doc});
    const button={dataset:{statBadgeOpen:'badge-1'},closest(selector){return selector==='[data-stat-badge-open]'?this:null}};
    click({target:button});assert.equal(dialog.open,true);
    click({target:dialog,clientX:40,clientY:40});assert.equal(dialog.open,true);
    click({target:dialog,clientX:0,clientY:0});assert.equal(dialog.open,false);
});
