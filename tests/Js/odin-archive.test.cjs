const test=require('node:test');const assert=require('node:assert/strict');const fs=require('node:fs');const vm=require('node:vm');
const html=fs.readFileSync('resources/odin/viewer.html','utf8');
test('web parser consumes fragmented UTF-8 stream with no full response.text copy',async()=>{
  const context={TextDecoder,setTimeout,openTask:1,colors:{},buildMarkerTracks:()=>[],recoverRecordedImpacts:()=>{},countEnemiesSeen:()=>0};
  vm.createContext(context);vm.runInContext(html.slice(html.indexOf('function readArray('),html.indexOf('function buildMarkerTracks(')),context);
  const input='ODIN START 1-2 Altis 850 size=30720\nODIN PLAYER 1-2 [1,2,"Málaga","G",[1,2,3],[0,1,0],[]]\nODIN END 1-2 10 finished\n';
  const buffer=Buffer.from(input);let offset=0;
  const response={body:{getReader:()=>({read:async()=>offset>=buffer.length?{done:true}:{done:false,value:buffer.subarray(offset,offset+=3)},releaseLock(){},cancel:async()=>{}})},text:()=>{throw Error('must not buffer full response');}};
  const a=context.parseRPT(input),b=await context.parseWebRPT(response,1);
  assert.equal(b.usable[0].players.get(2).name,'Málaga');assert.equal(b.usable[0].duration,a.usable[0].duration);assert.equal(b.skipped,a.skipped);
});
test('historic selection polls 202 before decoding and retains the original recording UUID',async()=>{
  let calls=0,chosen,history=[];const status={set textContent(v){history.push(v);}};
  const entry={id:'1-2',webId:'record-uuid',contentUrl:'/odin/api/v1/partidas/record-uuid/contenido'};
  const context={URL,location:{origin:'https://odin.example'},webContext:{canViewGlobal:false},entries:[entry],openTask:0,$:()=>status,setTimeout:f=>f(),webResponse:async(url)=>{if(new URL(url,'https://odin.example').pathname===entry.contentUrl){calls++;return calls===1?{status:202,body:{cancel:async()=>{}}}:{status:200};}return{json:async()=>({player_slots:[]})};},parseWebRPT:async()=>({usable:[{id:'1-2',duration:10}],skipped:0}),choose:r=>{chosen=r;},draw:()=>{}};
  vm.createContext(context);vm.runInContext(html.slice(html.indexOf('async function openEntry('),html.indexOf('function updateOperatives(')),context);
  await context.openEntry(0);assert.equal(calls,2);assert.ok(history.some(v=>v.includes('Cargando archivo')));assert.equal(chosen.shareEntry.webId,'record-uuid');
});
