const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const html = fs.readFileSync(path.join(__dirname, '../../resources/odin/viewer.html'), 'utf8');
function context() {
    const c = {};
    vm.runInNewContext(html.slice(html.indexOf('function buildMarkerTracks('), html.indexOf('const statNumber')), c);
    vm.runInNewContext(html.slice(html.indexOf('function mapMarkerAt('), html.indexOf('function drawMapMarkerIcon(')), c);
    return c;
}
const row = (stamp, data) => [stamp, 2, 'mapMarker', '', [], [], data];
const style = [1,'ICON',[100,200],[1,1],90,'ColorBlue',1,'Marker','mil_dot','Solid'];
test('original V3 marker creation, recipient scope and deletion at playback time', () => {
    const c = context();
    const tracks = c.buildMarkerTracks([row(1,['set',1,style,1,0]),row(1,['scope',1,[2]]),row(3,['delete',1])]);
    assert.equal(tracks.length,1);
    assert.equal(c.mapMarkerAt(tracks[0],0),undefined);
    assert.equal(c.mapMarkerAt(tracks[0],1).viewers[0],2);
    assert.equal(c.mapMarkerAt(tracks[0],2).text,'Marker');
    assert.equal(c.mapMarkerAt(tracks[0],3),null);
});
test('original V3 polyline requires all chunks and rejects incomplete marker state',()=>{
    const c=context();
    const line=[0,'POLYLINE',[100,200],[1,1],0,'#ff0000',1,'Path','','Solid'];
    assert.equal(c.buildMarkerTracks([row(1,['set',2,line,0,4]),row(1,['path',2,[1,2]])]).length,0);
    const tracks=c.buildMarkerTracks([row(1,['set',2,line,0,4]),row(1,['path',2,[1,2]]),row(1,['path',2,[3,4]])]);
    assert.equal(JSON.stringify(tracks[0][0].state.path),'[1,2,3,4]');
});
