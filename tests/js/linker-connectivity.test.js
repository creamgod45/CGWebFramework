import assert from 'node:assert/strict';
import test from 'node:test';

import { createConnectivity, OFFLINE_ATTRIBUTE } from '../../resources/js/linker/connectivity.js';

function fakeWindow(onLine = true) {
    const listeners = new Map();

    return {
        navigator: { onLine },
        addEventListener(type, listener) {
            listeners.set(type, listener);
        },
        fire(type) {
            listeners.get(type)?.();
        },
    };
}

function fakeDocument() {
    const attributes = new Set();
    const banner = { hidden: true, textContent: '目前離線（模板文字）' };

    return {
        banner,
        attributes,
        documentElement: {
            toggleAttribute(name, force) {
                if (force) {
                    attributes.add(name);
                } else {
                    attributes.delete(name);
                }
            },
        },
        querySelectorAll(selector) {
            return selector === '[data-cg-offline-banner]' ? [banner] : [];
        },
    };
}

test('page opened while offline shows the banner on first paint', () => {
    const doc = fakeDocument();
    const connectivity = createConnectivity({ win: fakeWindow(false), doc });

    connectivity.paint();

    assert.equal(connectivity.online, false);
    assert.equal(doc.banner.hidden, false);
    assert.equal(doc.attributes.has(OFFLINE_ATTRIBUTE), true);
});

test('fetch failure turns the banner on, any HTTP response turns it off', () => {
    const doc = fakeDocument();
    const changes = [];
    const connectivity = createConnectivity({ win: fakeWindow(true), doc });

    connectivity.onChange((online) => changes.push(online));

    connectivity.observe({ ok: false, kind: 'network', reason: 'offline' });
    assert.equal(doc.banner.hidden, false);
    assert.equal(doc.attributes.has(OFFLINE_ATTRIBUTE), true);

    // 伺服器的驗證錯誤也是「連得到」
    connectivity.observe({ ok: false, kind: 'validation' });
    assert.equal(doc.banner.hidden, true);
    assert.equal(doc.attributes.has(OFFLINE_ATTRIBUTE), false);

    assert.deepEqual(changes, [false, true]);
});

test('gateway unavailable is not offline: the network itself works', () => {
    const doc = fakeDocument();
    const connectivity = createConnectivity({ win: fakeWindow(true), doc });

    connectivity.observe({ ok: false, kind: 'network', reason: 'unavailable', status: 502 });

    assert.equal(connectivity.online, true);
    assert.equal(doc.banner.hidden, true);
});

test('browser online/offline events drive the same state', () => {
    const win = fakeWindow(true);
    const doc = fakeDocument();
    const changes = [];
    const connectivity = createConnectivity({ win, doc });

    connectivity.onChange((online) => changes.push(online));

    win.fire('offline');
    assert.equal(doc.banner.hidden, false);

    win.fire('online');
    assert.equal(doc.banner.hidden, true);

    assert.deepEqual(changes, [false, true]);
});

test('listeners fire only on real transitions and one bad listener does not block others', () => {
    const doc = fakeDocument();
    const connectivity = createConnectivity({ win: fakeWindow(true), doc });
    const seen = [];
    const originalWarn = console.warn;

    console.warn = () => {};

    try {
        connectivity.onChange(() => {
            throw new Error('boom');
        });
        connectivity.onChange((online) => seen.push(online));

        connectivity.observe({ ok: true });                                 // 本來就在線，不觸發
        connectivity.observe({ ok: false, kind: 'network', reason: 'offline' });
        connectivity.observe({ ok: false, kind: 'network', reason: 'offline' }); // 重複，不觸發
        connectivity.observe({ ok: true });
    } finally {
        console.warn = originalWarn;
    }

    assert.deepEqual(seen, [false, true]);
});

test('connectivity only toggles hidden: banner text stays the template text', () => {
    const doc = fakeDocument();
    const connectivity = createConnectivity({ win: fakeWindow(true), doc });

    connectivity.observe({ ok: false, kind: 'network', reason: 'offline', message: '<img src=x onerror=alert(1)>' });

    assert.equal(doc.banner.textContent, '目前離線（模板文字）');
});

test('unsubscribe stops further notifications', () => {
    const connectivity = createConnectivity({ win: fakeWindow(true), doc: fakeDocument() });
    const seen = [];
    const off = connectivity.onChange((online) => seen.push(online));

    connectivity.observe({ ok: false, kind: 'network', reason: 'offline' });
    off();
    connectivity.observe({ ok: true });

    assert.deepEqual(seen, [false]);
});
