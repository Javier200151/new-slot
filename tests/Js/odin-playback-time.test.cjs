const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const html = fs.readFileSync(require('node:path').join(__dirname, '../../resources/odin/viewer.html'), 'utf8');
const context = {};
vm.runInNewContext(html.match(/^function formatTime\(t\).*$/m)[0], context);
test('Odin playback timestamps always use hours, minutes and seconds', () => {
    for (const [seconds, expected] of [[0,'00:00:00'],[59.99,'00:00:59'],[60,'00:01:00'],[3599,'00:59:59'],[3600,'01:00:00'],[9020,'02:30:20'],[14065,'03:54:25'],[360000,'100:00:00']]) {
        assert.equal(context.formatTime(seconds), expected);
    }
    assert.ok(html.includes('$("clock").value=formatTime(time)+" / "+formatTime(session.duration)'));
    assert.ok(html.includes('clock.textContent=formatTime(stamp)'));
});
