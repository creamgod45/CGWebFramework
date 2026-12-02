import assert from 'node:assert/strict';
import test from 'node:test';

const metas = {
    'csrf-token': 'csrf',
    'render-token': 'used-token',
    'm-test': JSON.stringify({ r: '/p/render', t: '/p/render/token', l: '/p/linker' }),
};
const windowListeners = new Map();
const originalFetch = globalThis.fetch;
let navigationType = 'navigate';
let fetchCalls = [];
let fetchImpl = async () => ({ ok: true, json: async () => ({ key: 'fresh-token' }) });

globalThis.window = {
    addEventListener(type, listener) {
        windowListeners.set(type, listener);
    },
};
globalThis.document = {
    documentElement: { getAttribute: (name) => (name === 'data-cg-endpoints' ? 'm-test' : null) },
    querySelector(selector) {
        const name = selector.match(/meta\[name="([^"]+)"\]/)?.[1];

        return name && metas[name] !== undefined
            ? {
                getAttribute: () => metas[name],
                setAttribute: (_attribute, value) => { metas[name] = value; },
            }
            : null;
    },
};
Object.defineProperty(globalThis, 'performance', {
    configurable: true,
    value: { getEntriesByType: () => [{ type: navigationType }] },
});
globalThis.fetch = (url, options) => {
    fetchCalls.push({ url, options });

    return fetchImpl(url, options);
};

const { renderTokenReady, refreshRenderToken, withRenderToken } = await import('../../resources/js/renderToken.js');

test.beforeEach(() => {
    metas['render-token'] = 'used-token';
    fetchCalls = [];
    fetchImpl = async () => ({ ok: true, json: async () => ({ key: 'fresh-token' }) });
});

test.after(() => {
    globalThis.fetch = originalFetch;
});

test('normal loads keep the token the page was rendered with', async () => {
    navigationType = 'navigate';

    assert.equal(await renderTokenReady(), true);
    assert.equal(fetchCalls.length, 0);
    assert.equal(metas['render-token'], 'used-token');
});

test('back/forward loads swap in a fresh token before auto renders run', async () => {
    navigationType = 'back_forward';

    assert.equal(await renderTokenReady(), true);
    assert.equal(fetchCalls.length, 1);
    assert.equal(fetchCalls[0].url, '/p/render/token');
    assert.equal(fetchCalls[0].options.method, 'POST');
    assert.equal(fetchCalls[0].options.headers['X-CSRF-TOKEN'], 'csrf');
    assert.equal(metas['render-token'], 'fresh-token');
});

test('bfcache restores refresh the token too', async () => {
    windowListeners.get('pageshow')({ persisted: true });
    await refreshRenderToken();

    assert.equal(fetchCalls.length, 1);
    assert.equal(metas['render-token'], 'fresh-token');
});

test('concurrent callers share one request', async () => {
    const [first, second] = await Promise.all([refreshRenderToken(), refreshRenderToken()]);

    assert.equal(first, true);
    assert.equal(second, true);
    assert.equal(fetchCalls.length, 1);
});

test('a failed refresh resolves false and leaves the old token in place', async () => {
    const warn = console.warn;
    console.warn = () => {};
    fetchImpl = async () => ({ ok: false, status: 419, json: async () => ({}) });

    try {
        assert.equal(await refreshRenderToken(), false);
        assert.equal(metas['render-token'], 'used-token');
    } finally {
        console.warn = warn;
    }
});

test('concurrent render requests wait for the previous response to rotate the token', async () => {
    metas['render-token'] = 'token-1';
    const seen = [];
    let release;
    const gate = new Promise((resolve) => { release = resolve; });

    const first = withRenderToken(async (token) => {
        seen.push(token);
        await gate;
        metas['render-token'] = 'token-2';

        return 'first';
    });
    const second = withRenderToken(async (token) => {
        seen.push(token);
        metas['render-token'] = 'token-3';

        return 'second';
    });

    await Promise.resolve();
    assert.deepEqual(seen, ['token-1']);

    release();

    assert.deepEqual(await Promise.all([first, second]), ['first', 'second']);
    assert.deepEqual(seen, ['token-1', 'token-2']);
});

test('a failed render request does not block the next one', async () => {
    metas['render-token'] = 'token-a';

    const failed = withRenderToken(async () => {
        throw new Error('422');
    });
    const next = withRenderToken(async (token) => token);

    await assert.rejects(failed, /422/);
    assert.equal(await next, 'token-a');
});
