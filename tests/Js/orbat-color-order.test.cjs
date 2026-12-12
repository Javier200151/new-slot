const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const ctx = {document: {addEventListener() {}}};
vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../public/js/event-orbat-markings.js'), 'utf8'), ctx);
const norm = saved => Array.from(ctx.normalizeOrbatColorOrder(saved));
const move = (order, present, color, offset) => Array.from(ctx.moveOrbatColorGroup(order, present, color, offset));
test('legacy order and missing colors are restored without duplicates', () => {
    assert.deepEqual(norm(null), ['red','blue','yellow','green','white']);
    assert.deepEqual(norm(['green','green','invalid','red']), ['green','red','blue','yellow','white']);
});
test('moving a visible team swaps it with the adjacent visible team, retaining inactive colors', () => {
    const original = norm(null);
    assert.deepEqual(move(original, ['red','yellow','green'], 'yellow', -1), ['yellow','blue','red','green','white']);
    assert.deepEqual(move(original, ['red','yellow','green'], 'red', -1), original);
    assert.deepEqual(move(original, ['red','yellow','green'], 'green', 1), original);
    assert.deepEqual(original, ['red','blue','yellow','green','white']);
});
