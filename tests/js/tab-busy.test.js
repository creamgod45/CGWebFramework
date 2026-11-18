import assert from 'node:assert/strict';
import test from 'node:test';

/**
 * 假的 Navigation API：reload() 觸發 navigate 事件，intercept 的 handler
 * 結束後 finished 才 resolve；abort() 模擬換頁 / 停止鍵。
 */
function fakeNavigation({ canIntercept = true } = {}) {
    const listeners = [];
    const nav = {
        currentEntry: { key: 'k1' },
        reloads: 0,
        intercepted: 0,
        pending: null,
        addEventListener(type, fn) {
            if (type === 'navigate') {
                listeners.push(fn);
            }
        },
        reload(options) {
            nav.reloads++;
            // reload 會把 history.state 洗成 null
            globalThis.history.state = null;

            let handler = null;
            const event = {
                info: options.info,
                canIntercept,
                intercept(opts) {
                    nav.intercepted++;
                    nav.lastIntercept = opts;
                    handler = opts.handler;
                },
            };

            listeners.forEach((fn) => fn(event));

            let reject;
            const finished = new Promise((resolve, rej) => {
                reject = rej;
                Promise.resolve(handler ? handler() : undefined).then(resolve, rej);
            });

            nav.pending = { abort: () => reject(Object.assign(new Error('aborted'), { name: 'AbortError' })) };

            return { committed: Promise.resolve(), finished };
        },
    };

    return nav;
}

function fakeHistory(state) {
    return {
        state,
        replaced: [],
        replaceState(value) {
            this.state = value;
            this.replaced.push(value);
        },
    };
}

let version = 0;

async function load(env) {
    globalThis.navigation = env.navigation;
    globalThis.history = env.history;
    globalThis.location = { href: 'https://example.test/page' };
    globalThis.document = { documentElement: { dataset: env.dataset || {} } };

    return import('../../resources/js/tabBusy.js?v=' + (++version));
}

const tick = () => new Promise((resolve) => setTimeout(resolve, 0));

test('begin intercepts a reload without scrolling or moving focus, end finishes it', async () => {
    const navigation = fakeNavigation();
    const tab = await load({ navigation, history: fakeHistory(null) });

    assert.equal(tab.begin(), true);
    assert.equal(navigation.reloads, 1);
    assert.equal(navigation.intercepted, 1);
    assert.equal(navigation.lastIntercept.scroll, 'manual');
    assert.equal(navigation.lastIntercept.focusReset, 'manual');

    // 已經在忙就不重開
    assert.equal(tab.begin(), false);
    assert.equal(navigation.reloads, 1);

    tab.end();
    await tick();

    assert.equal(tab.begin(), true);
    assert.equal(navigation.reloads, 2);
    tab.end();
});

test('restores history.state after the busy reload finishes', async () => {
    const navigation = fakeNavigation();
    const history = fakeHistory({ cgPage: true });
    const tab = await load({ navigation, history });

    tab.begin();
    assert.equal(history.state, null);

    tab.end();
    await tick();

    assert.deepEqual(history.state, { cgPage: true });
});

test('back-to-back busy periods restore the original state, not the null in between', async () => {
    const navigation = fakeNavigation();
    const history = fakeHistory({ cgPage: true });
    const tab = await load({ navigation, history });

    tab.begin();
    tab.end();
    // 上一次的 finished 還沒回來就又開始
    tab.begin();
    await tick();
    tab.end();
    await tick();

    assert.deepEqual(history.state, { cgPage: true });
});

test('does not restore onto a different entry after a page swap aborted the reload', async () => {
    const navigation = fakeNavigation();
    const history = fakeHistory({ cgPage: true });
    const tab = await load({ navigation, history });

    tab.begin();
    navigation.currentEntry = { key: 'k2' };
    history.state = { cgPage: true, page: 'new' };
    navigation.pending.abort();
    await tick();

    assert.deepEqual(history.replaced, []);
    assert.deepEqual(history.state, { cgPage: true, page: 'new' });

    // 中止不會留下卡住的狀態
    assert.equal(tab.begin(), true);
    tab.end();
});

test('is a no-op without the Navigation API or when turned off', async () => {
    let tab = await load({ navigation: undefined, history: fakeHistory(null) });
    assert.equal(tab.supported(), false);
    assert.equal(tab.begin(), false);
    tab.end();

    const navigation = fakeNavigation();
    tab = await load({ navigation, history: fakeHistory(null), dataset: { cgTabBusy: 'off' } });
    assert.equal(tab.begin(), false);
    assert.equal(navigation.reloads, 0);
});

test('ignores navigations it did not start and ones it cannot intercept', async () => {
    const navigation = fakeNavigation({ canIntercept: false });
    const tab = await load({ navigation, history: fakeHistory(null) });

    tab.begin();
    assert.equal(navigation.intercepted, 0);
    tab.end();
    await tick();
});
