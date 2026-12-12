const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const root = path.join(__dirname, '../..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const code = read('public/js/quick-access.js');
const blade = read('resources/views/partials/public-quick-access.blade.php');

function fixture() {
    const handlers = {};
    const emit = (type, event) => (handlers[type] || []).forEach(fn => fn(event));
    const classes = new Set();
    const attrs = {};
    class Element {}
    const outside = Object.assign(new Element(), {closest: () => null});
    const trigger = Object.assign(new Element(), {closest: () => null});
    const panel = Object.assign(new Element(), {
        matches: selector => selector === 'details.sqa-quick-access__server',
        closest: selector => selector === '[data-quick-access]' ? bar : null,
        contains: el => el === panel || el === trigger,
    });
    let open = false;
    Object.defineProperty(panel, 'open', {get: () => open, set(value) {
        if (open === value) return;
        open = value;
        emit('toggle', {target: panel});
    }});
    const toggle = Object.assign(new Element(), {
        closest: selector => selector === '[data-quick-access-toggle]' ? toggle : selector === '[data-quick-access]' ? bar : null,
        setAttribute: (key, value) => { attrs[key] = value; },
    });
    const links = {};
    const bar = {
        querySelector(selector) {
            if (selector === '[data-quick-access-toggle]') return toggle;
            if (selector === '.sqa-quick-access__links') return links;
            return null;
        },
        querySelectorAll(selector) { return selector.includes('details.sqa-quick-access__server[open]') && panel.open ? [panel] : []; },
        classList: {
            toggle(key, value = !classes.has(key)) { if (value) classes.add(key); else classes.delete(key); return value; },
            contains: key => classes.has(key),
            remove: key => classes.delete(key),
        },
    };
    const doc = {
        addEventListener(type, fn) { (handlers[type] ||= []).push(fn); },
        querySelectorAll(selector) { return selector === '[data-quick-access]' ? [bar] : []; },
    };
    vm.runInNewContext(code, {document: doc, window: {matchMedia: () => ({matches: true, addEventListener() {}})}, Element});
    return {panel, trigger, outside, classes, attrs, links, toggle, emit,
        clickSummary() {
            // Model the browser default action for a native summary, not a JS click handler.
            let prevented = false;
            emit('click', {target: trigger, preventDefault() { prevented = true; }});
            assert.equal(prevented, false);
            panel.open = !panel.open;
        }};
}

test('native server summary toggles panel and synchronizes quick access state', () => {
    const f = fixture();
    f.clickSummary();
    assert.equal(f.panel.open, true);
    assert.equal(f.classes.has('has-open-server'), true);
    f.clickSummary();
    assert.equal(f.panel.open, false);
    assert.equal(f.classes.has('has-open-server'), false);
});

test('outside click or Escape closes panel, inside click preserves it', () => {
    const f = fixture();
    f.clickSummary();
    f.emit('click', {target: f.panel});
    assert.equal(f.panel.open, true);
    f.emit('click', {target: f.outside});
    assert.equal(f.panel.open, false);
    assert.equal(f.classes.has('has-open-server'), false);
    f.clickSummary();
    f.emit('keydown', {key: 'Escape'});
    assert.equal(f.panel.open, false);
    assert.equal(f.classes.has('has-open-server'), false);
});

test('collapsing quick access closes panel and updates aria and inert state', () => {
    const f = fixture();
    f.clickSummary();
    f.emit('click', {target: f.toggle});
    assert.equal(f.panel.open, false);
    assert.equal(f.attrs['aria-expanded'], 'false');
    assert.equal(f.links.inert, true);
    f.emit('click', {target: f.toggle});
    assert.equal(f.attrs['aria-expanded'], 'true');
    assert.equal(f.links.inert, false);
});

test('Blade renders shared native infrastructure widget and loads versioned standalone JS', () => {
    const shared = read('resources/views/partials/public-server-status-dropdown.blade.php');
    const footer = read('resources/views/partials/public-footer.blade.php');
    assert.match(blade, /@include\('partials\.public-server-status-dropdown'/);
    assert.match(footer, /@include\('partials\.public-server-status-dropdown'/);
    assert.match(shared, /<details\b/);
    assert.match(shared, /<summary\b[^>]*sqa-quick-access__server-trigger/);
    assert.match(shared, /data-quick-access-server-panel/);
    assert.match(shared, /data-infrastructure-status/);
    assert.match(blade, /js\/quick-access\.js.*filemtime/);
    assert.match(blade, /js\/infrastructure-status\.js.*filemtime/);
});
