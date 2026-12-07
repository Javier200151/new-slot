const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const html = fs.readFileSync(path.join(__dirname, '../../resources/odin/viewer.html'), 'utf8');

test('Odin catalogue sharing uses an audience-controlled URL without import permission', async () => {
    const start = html.indexOf('$("share-replay").onclick=async()=>{');
    const end = html.indexOf('$("copy-replay").onclick', start);
    assert.ok(start >= 0 && end > start);
    const nodes = new Map();
    const $ = id => { if (!nodes.has(id)) nodes.set(id, {removeAttribute(){}}); return nodes.get(id); };
    let shared;
    const context = {
        $, URL, location: {origin: 'https://www.squadalpha.es'},
        session: {shareEntry: {webId: 'aaaaaaaa-aaaa-4aaa-aaaa-aaaaaaaaaaaa', label: 'Operativo'}},
        time: 23.5, shareRequest: 0, shareTime: 0, shareData: null,
        shareDialog: {open: false, showModal(){this.open=true;}},
        webContext: {canImport: false, canPublish: false},
        showShareLink: (url, label) => { shared = {url, label}; }
    };
    vm.runInNewContext(html.slice(start, end), context);
    await $('share-replay').onclick();
    assert.equal(shared.url, 'https://www.squadalpha.es/odin?grabacion=aaaaaaaa-aaaa-4aaa-aaaa-aaaaaaaaaaaa&t=23.5');
    assert.equal(shared.label, 'Operativo');
    assert.equal($('publish-replay').hidden, true);
});

test('Odin catalogue opens a shared recording at its requested time', async () => {
    const start = html.indexOf('async function loadWebCatalog(');
    const end = html.indexOf('function byEntryDate', start);
    const entry = {webId: 'aaaaaaaa-aaaa-4aaa-aaaa-aaaaaaaaaaaa', label:'Operativo'};
    const status = {};
    let opened;
    const context = {
        $: () => status, URL, URLSearchParams, Set, Map,
        location: {search: '?grabacion='+entry.webId+'&t=23.5'},
        webUrl: value => new URL(value, 'https://www.squadalpha.es'),
        webResponse: async () => ({json: async () => ({data:[entry]})}),
        formatWebEntry: row => row, byEntryDate: () => 0,
        session: null, entries: [], updateOperatives: () => {},
        openEntry: async (index, stamp) => { opened = [index,stamp]; }
    };
    vm.runInNewContext(html.slice(start, end), context);
    await context.loadWebCatalog(true);
    assert.deepEqual(opened, [0,23.5]);
});
