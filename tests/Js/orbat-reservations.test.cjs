const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.resolve(__dirname, '../../public/js/events.js'), 'utf8');

// Exercise the actual native-dialog helper, with a tiny DOM substitute.
function modalHarness() {
    const listeners = new Map();
    const formListeners = new Map();
    const reasonListeners = new Map();
    const names = {items: [], replaceChildren(...items) { this.items = items; }};
    const slot = {};
    const reason = {
        value: '', validity: '', setCustomValidity(message) { this.validity = message; },
        reportValidity() {}, addEventListener(name, fn) { reasonListeners.set(name, fn); },
        removeEventListener(name) { reasonListeners.delete(name); },
    };
    const dialogForm = {
        addEventListener(name, fn) { formListeners.set(name, fn); },
        removeEventListener(name) { formListeners.delete(name); },
    };
    const dialog = {
        returnValue: '', open: false, showModal() { this.open = true; },
        addEventListener(name, fn) { listeners.set(name, fn); },
        querySelector(selector) {
            return {'[data-reservation-warning-names]': names, '[data-reservation-warning-slot]': slot, textarea: reason, form: dialogForm}[selector];
        },
        close(value) { this.open = false; if (value) this.returnValue = value; const fn = listeners.get('close'); listeners.delete('close'); fn(); },
    };
    const context = {
        document: {querySelector() { return dialog; }, createElement() { return {}; }},
        showOrbatToast() { throw new Error('dialog should exist'); },
    };
    const start = source.indexOf('    const confirmReservationOverride =');
    const end = source.indexOf("    document.addEventListener('submit', async event =>", start);
    vm.runInNewContext(source.slice(start, end) + '\nthis.confirmReservationOverride = confirmReservationOverride;', context);
    const begin = () => context.confirmReservationOverride({dataset: {
        reservationNames: JSON.stringify(['Alpha', 'Bravo <b>literal</b>']), reservationSlotName: 'Fusilero',
    }});
    const submit = value => {
        let prevented = false;
        formListeners.get('submit')({submitter: {value}, preventDefault() { prevented = true; }});
        if (!prevented) dialog.close(value);
        return prevented;
    };
    return {begin, submit, reason, names, slot, dialog, reasonListeners};
}

test('warning lists literal nicknames and requires a non-blank reason before confirming', async () => {
    const h = modalHarness();
    const pending = h.begin();
    assert.equal(h.dialog.open, true);
    assert.equal(h.slot.textContent, 'Fusilero');
    assert.deepEqual(Array.from(h.names.items, node => node.textContent), ['Alpha', 'Bravo <b>literal</b>']);
    h.reason.value = '   ';
    assert.equal(h.submit('confirm'), true);
    assert.match(h.reason.validity, /motivo/);
    h.reason.value = ' Puedo cubrir el slot. ';
    h.reasonListeners.get('input')();
    assert.equal(h.reason.validity, '');
    assert.equal(h.submit('confirm'), false);
    assert.equal(await pending, 'Puedo cubrir el slot.');
});

test('cancel and escape return null, and a new prompt clears previous reason', async () => {
    const h = modalHarness();
    const first = h.begin();
    h.reason.value = 'no enviar';
    h.submit('cancel');
    assert.equal(await first, null);
    const second = h.begin();
    assert.equal(h.reason.value, '');
    h.dialog.close();
    assert.equal(await second, null);
});

function dragHarness(sourceKey, targetKey, occupied = false, ally = false) {
    let drop;
    const sent = [], toasts = [];
    const ctx = {
        document: {addEventListener(name, fn) { if (name === 'drop') drop = fn; }},
        dragState: {sourceSlotKey: sourceKey, userId: '10', userName: 'Miembro'},
        clearDragState() { ctx.dragState = null; },
        async sendOrbatAction(slot, payload, key) { sent.push({slot, payload, key}); },
        showOrbatToast(message) { toasts.push(message); },
        window: {confirm() { throw new Error('reserve transitions do not swap'); }},
    };
    const start = source.indexOf("    document.addEventListener('drop', async (event) =>");
    const end = source.indexOf('    /*\n    |', start);
    vm.runInNewContext(source.slice(start, end), ctx);
    const target = {dataset: {slotKey: targetKey, manageUrl: '/manage', occupantUserId: occupied && !ally ? '11' : '', occupantAllyId: ally ? '4' : ''},
        classList: {contains(name) { return name === 'is-occupied' && occupied; }}};
    return {sent, toasts, run: () => drop({target: {closest() { return target; }}, preventDefault() {}})};
}

test('reserve to empty slot uses assignment with expected reserve membership', async () => {
    const h = dragHarness('__reservation__', 'slot-alpha');
    await h.run();
    assert.equal(h.sent.length, 1);
    assert.equal(h.sent[0].payload.action, 'assign');
    assert.equal(h.sent[0].payload.assignee_id, '10');
    assert.equal(h.sent[0].payload.expected_source_slot, '__reservation__');
});

test('drag from reserve rejects occupied slots including allies', async () => {
    for (const ally of [false, true]) {
        const h = dragHarness('__reservation__', 'slot-alpha', true, ally);
        await h.run();
        assert.equal(h.sent.length, 0);
        assert.match(h.toasts[0], /slot libre/);
    }
});

test('slot to reserve uses normal manager move with expected source and no swap', async () => {
    const h = dragHarness('slot-alpha', '__reservation__');
    await h.run();
    assert.equal(h.sent.length, 1);
    assert.equal(h.sent[0].key, '__reservation__');
    assert.equal(h.sent[0].payload.action, 'move');
    assert.equal(h.sent[0].payload.expected_source_slot, 'slot-alpha');
});
