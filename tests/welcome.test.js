// Testy skryptu z templates/welcome/welcome.html. Uruchomienie: node tests/welcome.test.js
'use strict';
const assert = require('assert');
const fs = require('fs');
const path = require('path');

const html = fs.readFileSync(path.join(__dirname, '../templates/welcome/welcome.html'), 'utf8');
const script = html.match(/<script>([\s\S]*?)<\/script>/)[1];

function element(attrs) {
    return {
        attrs: attrs || {}, style: {}, textContent: '', listeners: {},
        getAttribute(n) { return n in this.attrs ? String(this.attrs[n]) : null; },
        addEventListener(n, fn) { this.listeners[n] = fn; },
        click() { this.listeners.click({ preventDefault() {} }); },
    };
}

function run({ ids, total = ids.length, store = {}, user = 7 }) {
    const byId = {};
    const panel = byId['brajanek-panel'] = element({ 'data-user-id': user, 'data-total': total });
    const rows = ids.map((id) => {
        const row = element({ 'data-event-id': id });
        const button = element({ 'data-event-id': id });
        row.querySelector = () => button;
        row.button = button;
        return row;
    });
    const count = element();
    const localStorage = {
        getItem: (k) => (k in store ? store[k] : null),
        setItem: (k, v) => { store[k] = v; },
        removeItem: (k) => { delete store[k]; },
    };
    const document = {
        getElementById: (id) => (byId[id] = byId[id] || element()),
        querySelectorAll: (q) => (q.includes('row') ? rows : [count]),
    };
    new Function('document', 'localStorage', script)(document, localStorage);
    return {
        rows, store, showAll: () => byId['brajanek-show-hidden'].click(),
        state: () => ({
            count: Number(count.textContent),
            panel: panel.style.display !== 'none',
            rows: rows.filter((r) => r.style.display !== 'none').length,
            hidden: Number(byId['brajanek-hidden-count'].textContent),
        }),
    };
}

const KEY = 'brajanek_hidden_events_7';
const tests = {
    'nieaktualne ID nie chowają panelu'() {
        const p = run({ ids: [3, 4], store: { [KEY]: '["1","2","5"]' } });
        assert.deepStrictEqual(p.state(), { count: 2, panel: true, rows: 2, hidden: 0 });
        assert.strictEqual(p.store[KEY], '[]');
    },
    'ukrycie wszystkich chowa panel, a „pokaż ukryte” go przywraca'() {
        const p = run({ ids: [3, 4] });
        p.rows[0].button.click();
        assert.deepStrictEqual(p.state(), { count: 1, panel: true, rows: 1, hidden: 1 });
        p.rows[1].button.click();
        assert.deepStrictEqual(p.state(), { count: 0, panel: false, rows: 0, hidden: 2 });
        p.showAll();
        assert.deepStrictEqual(p.state(), { count: 2, panel: true, rows: 2, hidden: 0 });
    },
    'licznik używa pełnej liczby, a ucięta lista nie kasuje ukrytych'() {
        const p = run({ ids: [3, 4], total: 150, store: { [KEY]: '["3","99"]' } });
        assert.deepStrictEqual(p.state(), { count: 149, panel: true, rows: 1, hidden: 1 });
        assert.strictEqual(p.store[KEY], '["3","99"]');
    },
    'inny użytkownik nie widzi cudzych ukryć'() {
        const p = run({ ids: [3, 4], user: 8, store: { [KEY]: '["3"]' } });
        assert.strictEqual(p.state().rows, 2);
        assert.strictEqual(p.store[KEY], '["3"]');
    },
    'stary wspólny klucz przechodzi na bieżącego użytkownika'() {
        const p = run({ ids: [3, 4], store: { brajanek_hidden_events: '["3"]' } });
        assert.strictEqual(p.state().rows, 1);
        assert.deepStrictEqual(p.store, { [KEY]: '["3"]' });
    },
    'uszkodzony zapis nie psuje panelu'() {
        assert.strictEqual(run({ ids: [3], store: { [KEY]: '{zle' } }).state().rows, 1);
    },
};

let failed = 0;
for (const [name, fn] of Object.entries(tests)) {
    try { fn(); console.log('ok   ' + name); } catch (e) { failed++; console.log('FAIL ' + name + ': ' + e.message); }
}
process.exit(failed ? 1 : 0);
