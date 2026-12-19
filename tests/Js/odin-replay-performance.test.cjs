const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const html = fs.readFileSync(path.join(__dirname, '../../resources/odin/viewer.html'), 'utf8');
function context(){
  const c=vm.createContext({});
  vm.runInContext(html.slice(html.indexOf('function buildMarkerTracks('), html.indexOf('const statNumber')),c);
  vm.runInContext(html.slice(html.indexOf('function mapMarkerAt('), html.indexOf('const markerSymbols=')),c);
  vm.runInContext(html.slice(html.indexOf('const markerPlaybackCache='), html.indexOf('function drawReplayMapMarkers(')),c);
  vm.runInContext(html.slice(html.indexOf('const replayEventsCache='), html.indexOf('function draw(){')),c);
  return c;
}
const row=(t,data)=>[t,2,'mapMarker','',[],[],data];
const style=id=>[-1,'ICON',[100+id,200],[1,1],90,'ColorBlue',1,'Marker '+id,'mil_dot','Solid'];
test('timeline indexes 2,000 markers without requiring a scan over expired IDs on each frame',()=>{
  const c=context();
  const rows=[];
  for(let id=1;id<=2000;id++){
    rows.push(row(1,['set',id,style(id),0,0]));
    if(id<=1900) rows.push(row(2,['delete',id]));
  }
  const tracks=c.buildMarkerTracks(rows);
  assert.equal(tracks.length,2000);
  assert.equal(tracks.timeline.length,3900);
  assert.equal([...c.markersAtTime(tracks,0)].length,0);
  assert.equal([...c.markersAtTime(tracks,1)].length,2000);
  assert.equal([...c.markersAtTime(tracks,4)].length,100);
  assert.equal([...c.markersAtTime(tracks,4)].length,100);
  assert.equal([...c.markersAtTime(tracks,1.5)].length,2000);
  assert.equal([...c.markersAtTime(tracks,4)].length,100);
});
test('event time-window selection limits drawn events without dropping long smoke effects',()=>{
  const c=context();
  const events=Array.from({length:20000},(_,i)=>[i*.1,1,'shot']);
  const near=Array.from(c.replayEventsBetween(events,1300-60,1300));
  assert.ok(near.length>=600 && near.length<=602, 'only a minute of visual events');
  assert.equal(near[0][0],1240);
  assert.ok(near.every(e=>e[0]>=1240 && e[0]<=1300));
  assert.equal(c.replayEventsBetween(events,-10,0).length,1);
  assert.equal(c.replayEventsBetween(events,5000,5100).length,0);
});
test('viewer throttles heavy side panels and coalesces wheel and pointer map redraws',()=>{
  assert.match(html,/sidebarStamp!==panelKey/);
  assert.match(html,/if\(!mapInteractionRedraw\)draw\(\)/);
  assert.match(html,/scheduleMapInteractionDraw\(\)/);
  assert.match(html,/1000\/30/);
  assert.match(html,/drawReplayMapMarkers\(session\.markerTracks\?\?\[\],project,scale,\[w,h\]\)/);
});
