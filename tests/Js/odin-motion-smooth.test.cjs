const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

const html = fs.readFileSync(path.join(__dirname, '../../resources/odin/viewer.html'), 'utf8');
const source = html.slice(html.indexOf('function heading(dir){'), html.indexOf('function formatTime(t){'));
assert.ok(source.includes('function sampleAt(frames,t)'));
const c = vm.createContext({});
vm.runInContext(source, c);
const at = (frames, t) => c.sampleAt(frames, t);
const sample = (stamp, x, y = 0, vehicle = null, dir = [1, 0]) => ({
  stamp, pos:[x, y, 0], dir, vehicle,
});
const close = (actual, expected) => assert.ok(Math.abs(actual - expected) < 1e-6,
  `expected ${expected}, got ${actual}`);

test('ODIN interpolates normal 11-12 second telemetry gaps continuously (not hidden after 5s)', () => {
  const frames = [sample(0, 0), sample(12, 72)];
  for (const [t, x] of [[0, 0], [3, 18], [6, 36], [9, 54], [11.99, 71.94], [12, 72]]) {
    const state = at(frames, t);
    assert.equal(state.active, true, `not active at t=${t}`);
    close(state.pos[0], x);
  }
});

test('ODIN keeps player visible during the longer ordinary sampling intervals', () => {
  const frames = [sample(100, 10), sample(125, 110), sample(150, 210)];
  for (const t of [106, 112.5, 120, 132.5, 144]) {
    const state = at(frames, t);
    assert.equal(state.active, true);
  }
  close(at(frames, 112.5).pos[0], 60);
});

test('ODIN does not show players before they have joined', () => {
  assert.equal(at([sample(20, 0), sample(32, 60)], 19.9), null);
});

test('ODIN holds briefly at final position and hides after genuine departure', () => {
  const frames = [sample(0, 0), sample(12, 72)];
  assert.equal(at(frames, 35).active, true);
  assert.equal(at(frames, 38).active, false);
});

test('ODIN does not invent a trajectory for a respawn or teleport', () => {
  const frames = [sample(0, 0), sample(12, 1200)];
  const state = at(frames, 6);
  assert.equal(state.active, true);
  assert.equal(state.next, null);
  close(state.pos[0], 0);
  close(at(frames, 12).pos[0], 1200);
});

test('ODIN does not interpolate across entering or exiting a vehicle', () => {
  const vehicle = ['car1', 'B_MRAP_01_F', null, 90, true, [30, 0, 0], null, 90];
  const frames = [sample(0, 0), sample(12, 30, 0, vehicle)];
  const state = at(frames, 6);
  assert.equal(state.active, true);
  assert.equal(state.next, null);
  close(state.pos[0], 0);
});

test('ODIN interpolates crew and vehicle position when vehicle identity is unchanged', () => {
  const vehicle1 = ['heli1', 'B_Heli_Transport_01_F', null, 0, true, [0, 0, 10], null, 0];
  const vehicle2 = ['heli1', 'B_Heli_Transport_01_F', null, 90, true, [1000, 0, 10], null, 90];
  const frames = [sample(0, 0, 0, vehicle1), sample(12, 1000, 0, vehicle2)];
  const state = at(frames, 6);
  assert.equal(state.active, true);
  close(state.pos[0], 500);
  close(state.vehicleMotion.pos[0], 500);
  close(state.vehicleMotion.bearing, 45);
});

test('ODIN does not draw fake motion through large missing-recording windows', () => {
  const frames = [sample(0, 0), sample(300, 30)];
  const early = at(frames, 20);
  assert.equal(early.active, true);
  close(early.pos[0], 0);
  assert.equal(at(frames, 40).active, false);
  assert.equal(at(frames, 299).active, false);
  assert.equal(at(frames, 300).active, true);
});

test('ODIN rotates headings continuously using the shortest angle', () => {
  const a = [Math.cos(Math.PI * 179/180), Math.sin(Math.PI * 179/180)];
  const b = [Math.cos(-Math.PI * 179/180), Math.sin(-Math.PI * 179/180)];
  const state = at([sample(0, 0, 0, null, a), sample(12, 12, 0, null, b)], 6);
  assert.ok(Math.abs(state.angle) > 3, 'rotation passed through zero instead of 180');
});
