import assert from 'node:assert/strict';
import test from 'node:test';

import {
    applyTransportCursor,
    buildLinkerRequest,
    createHostQueue,
    normalizeLinkerResponse,
    requestLinker,
    runPipeline,
    withBusy,
} from '../../resources/js/linker/transport.js';

const originalFetch = globalThis.fetch;

test.beforeEach(() => {
    globalThis.fetch = async () => {
        throw new Error('Unexpected real network request from JavaScript test.');
    };
});

test.after(() => {
    globalThis.fetch = originalFetch;
});

function host(dataset = {}) {
    const attributes = new Map();

    return {
        dataset: { ...dataset },
        setAttribute(name, value) {
            attributes.set(name, String(value));
        },
        removeAttribute(name) {
            attributes.delete(name);
        },
        hasAttribute(name) {
            return attributes.has(name);
        },
        getAttribute(name) {
            return attributes.get(name) ?? null;
        },
    };
}

function response(status, body, jsonError = null) {
    return {
        status,
        ok: status >= 200 && status < 300,
        async json() {
            if (jsonError) {
                throw jsonError;
            }

            return body;
        },
    };
}

function deferred() {
    let resolve;
    let reject;
    const promise = new Promise((resolvePromise, rejectPromise) => {
        resolve = resolvePromise;
        reject = rejectPromise;
    });

    return { promise, resolve, reject };
}

test('stateful transport sends global endpoint, instance, and revision', () => {
    const mounted = host({
        linker: 'orders',
        linkerInstance: '11111111-1111-4111-8111-111111111111',
        linkerRev: '7',
    });

    const request = buildLinkerRequest(mounted, 'save', { id: 3 }, {
        endpoint: '/linker/call',
        csrfToken: 'csrf',
    });

    assert.equal(request.url, '/linker/call');
    assert.deepEqual(JSON.parse(request.options.body), {
        component: 'orders',
        instance: '11111111-1111-4111-8111-111111111111',
        rev: 7,
        method: 'save',
        args: { id: 3 },
    });
    assert.equal(request.options.headers['X-CSRF-TOKEN'], 'csrf');
});

test('stateless transport sends signed host URL without instance or revision', () => {
    const mounted = host({
        linker: 'calculator',
        linkerMode: 'stateless',
        linkerUrl: '/linker/stateless/calculator/call?signature=signed',
    });

    const request = buildLinkerRequest(mounted, 'total', {
        quantity: 2,
        request_id: '305841a8-472f-4ad8-bb62-84b91e39f337',
    }, {
        endpoint: '/linker/call',
        csrfToken: 'csrf',
    });

    assert.equal(request.url, '/linker/stateless/calculator/call?signature=signed');
    assert.deepEqual(JSON.parse(request.options.body), {
        method: 'total',
        args: {
            quantity: 2,
            request_id: '305841a8-472f-4ad8-bb62-84b91e39f337',
        },
    });
});

test('same host calls remain ordered', async () => {
    const enqueue = createHostQueue();
    const mounted = host();
    const firstGate = deferred();
    const events = [];

    const first = enqueue(mounted, async () => {
        events.push('first:start');
        await firstGate.promise;
        events.push('first:end');
    });
    const second = enqueue(mounted, async () => {
        events.push('second');
    });

    await Promise.resolve();
    assert.deepEqual(events, ['first:start']);

    firstGate.resolve();
    await Promise.all([first, second]);
    assert.deepEqual(events, ['first:start', 'first:end', 'second']);
});

test('different host calls run independently', async () => {
    const enqueue = createHostQueue();
    const firstHost = host();
    const secondHost = host();
    const firstGate = deferred();
    const events = [];

    const first = enqueue(firstHost, async () => {
        events.push('first:start');
        await firstGate.promise;
        events.push('first:end');
    });
    const second = enqueue(secondHost, async () => {
        events.push('second');
    });

    await second;
    assert.deepEqual(events, ['first:start', 'second']);

    firstGate.resolve();
    await first;
});

test('same host queue reports a rejected task and continues', async () => {
    const reports = [];
    const enqueue = createHostQueue((error, context) => reports.push({
        message: error.message,
        context,
    }));
    const mounted = host({
        linker: 'orders',
        linkerMode: 'stateless',
        linkerUrl: '/linker/stateless/orders/call?signature=secret',
    });

    const first = await enqueue(mounted, async () => {
        const error = new Error('unexpected signature=secret');
        error.stack = 'stack signature=secret';
        error.cause = new Error('cause signature=secret');

        throw error;
    });
    const second = await enqueue(mounted, async () => 'continued');

    assert.equal(first.kind, 'fatal');
    assert.equal(second, 'continued');
    assert.deepEqual(reports, [{
        message: 'Linker 呼叫失敗。',
        context: { host: { alias: 'orders', mode: 'stateless' } },
    }]);
    assert.equal(JSON.stringify(reports).includes('signature'), false);
});

test('renewed URL updates stateless host while stateful response updates revision', () => {
    const stateless = host({ linkerMode: 'stateless', linkerUrl: '/old' });
    const stateful = host({ linkerRev: '2' });

    applyTransportCursor(stateless, { url: '/renewed', rev: 99 });
    applyTransportCursor(stateful, { url: '/ignored', rev: 3 });

    assert.equal(stateless.dataset.linkerUrl, '/renewed');
    assert.equal(stateless.dataset.linkerRev, undefined);
    assert.equal(stateful.dataset.linkerRev, '3');
    assert.equal(stateful.dataset.linkerUrl, undefined);
});

test('fetch rejection is a network failure: not reported, not retried, next call still works', async () => {
    const mounted = host({ linker: 'orders', linkerInstance: 'instance', linkerRev: '0' });
    const reports = [];
    let attempts = 0;
    const enqueue = createHostQueue((error) => reports.push(error.message));
    const invoke = () => enqueue(mounted, () => requestLinker(mounted, 'save', {}, {
        endpoint: '/linker/call',
        csrfToken: 'csrf',
        fetchImpl: async () => {
            attempts++;

            if (attempts === 1) {
                throw new TypeError('Failed to fetch');
            }

            return response(200, { ok: true, data: {}, pipeline: [] });
        },
        reportError: (error) => reports.push(error.message),
    }));

    const first = await invoke();

    // 規則 3：失敗那次只打一次，不自動重送
    assert.equal(attempts, 1);
    assert.equal(first.kind, 'network');
    assert.equal(first.reason, 'offline');
    assert.deepEqual(first.pipeline, []);
    // 規則 1：連線問題不是 bug，不進錯誤回報
    assert.deepEqual(reports, []);

    const second = await invoke();

    assert.equal(second.ok, true);
    assert.equal(attempts, 2);
});

test('aborted fetch is also a network failure', async () => {
    const mounted = host({ linker: 'orders', linkerInstance: 'instance', linkerRev: '0' });
    const abort = new Error('The operation was aborted.');
    abort.name = 'AbortError';

    const payload = await requestLinker(mounted, 'save', {}, {
        endpoint: '/linker/call',
        csrfToken: 'csrf',
        fetchImpl: async () => {
            throw abort;
        },
    });

    assert.equal(payload.kind, 'network');
    assert.equal(payload.reason, 'offline');
});

test('gateway errors without a Linker payload are network/unavailable, 500 stays fatal', async (context) => {
    const mounted = host({ linker: 'orders', linkerInstance: 'instance', linkerRev: '0' });
    const call = (res) => requestLinker(mounted, 'save', {}, {
        endpoint: '/linker/call',
        csrfToken: 'csrf',
        fetchImpl: async () => res,
    });

    for (const status of [502, 503, 504]) {
        await context.test(String(status), async () => {
            const payload = await call(response(status, null, new SyntaxError('<html>Bad Gateway</html>')));

            assert.equal(payload.kind, 'network');
            assert.equal(payload.reason, 'unavailable');
            assert.equal(payload.status, status);
            assert.equal(JSON.stringify(payload).includes('Bad Gateway'), false);
        });
    }

    await context.test('500', async () => {
        const payload = await call(response(500, { message: 'SQLSTATE secret' }));

        assert.equal(payload.kind, 'fatal');
    });
});

test('network failure never writes to persistent storage or refreshes credentials', async () => {
    const mounted = host({
        linker: 'orders',
        linkerMode: 'stateless',
        linkerUrl: '/linker/stateless/orders/call?user=1&signature=abc',
    });
    const writes = [];
    const storage = {
        setItem: (key) => writes.push(key),
        getItem: () => null,
        removeItem: () => {},
    };
    const saved = { local: globalThis.localStorage, session: globalThis.sessionStorage };

    Object.defineProperty(globalThis, 'localStorage', { value: storage, configurable: true, writable: true });
    Object.defineProperty(globalThis, 'sessionStorage', { value: storage, configurable: true, writable: true });

    try {
        const payload = await requestLinker(mounted, 'save', { body: 'draft text' }, {
            endpoint: '/linker/call',
            csrfToken: 'csrf',
            fetchImpl: async () => {
                throw new TypeError('Failed to fetch');
            },
        });

        // 規則 2：不寫持久儲存；規則 4：簽章網址原封不動、不換新
        assert.deepEqual(writes, []);
        assert.equal(JSON.stringify(payload).includes('draft text'), false);
        applyTransportCursor(mounted, payload);
        assert.equal(mounted.dataset.linkerUrl, '/linker/stateless/orders/call?user=1&signature=abc');
    } finally {
        Object.defineProperty(globalThis, 'localStorage', { value: saved.local, configurable: true, writable: true });
        Object.defineProperty(globalThis, 'sessionStorage', { value: saved.session, configurable: true, writable: true });
    }
});

test('network report removes secrets from original error and request URL', async () => {
    const mounted = host({
        linker: 'calculator',
        linkerMode: 'stateless',
        linkerUrl: '/linker/stateless/calculator/call?signature=secret-token',
    });
    const reports = [];
    const original = new Error('failed signature=secret-token');
    original.stack = 'stack contains secret-token';
    original.cause = new Error('cause contains secret-token');

    await requestLinker(mounted, 'total', {}, {
        endpoint: '/linker/call',
        csrfToken: 'csrf-secret-token',
        fetchImpl: async () => {
            throw original;
        },
        reportError: (error, context) => reports.push({
            name: error.name,
            message: error.message,
            stack: error.stack,
            cause: error.cause,
            context,
        }),
    });

    assert.equal(reports.length, 1);
    assert.equal(JSON.stringify(reports).includes('secret-token'), false);
    assert.deepEqual(reports[0].context, {
        request: { method: 'POST', url: '/linker/stateless/calculator/call' },
    });
});

test('missing endpoint fails locally without invoking fetch', async (context) => {
    const cases = [
        host({ linker: 'stateful', linkerInstance: 'instance', linkerRev: '0' }),
        host({ linker: 'stateless', linkerMode: 'stateless', linkerUrl: '' }),
    ];

    for (const mounted of cases) {
        await context.test(mounted.dataset.linkerMode || 'stateful', async () => {
            let fetchCalls = 0;
            const reports = [];
            const payload = await requestLinker(mounted, 'ping', {}, {
                endpoint: '',
                csrfToken: 'csrf',
                fetchImpl: async () => {
                    fetchCalls++;
                },
                reportError: (error) => reports.push(error.message),
            });

            assert.equal(payload.kind, 'fatal');
            assert.equal(fetchCalls, 0);
            assert.deepEqual(reports, ['Linker 網路請求失敗。']);
        });
    }
});

test('missing injected fetch is blocked by test network guard', async () => {
    const mounted = host({ linker: 'orders', linkerInstance: 'instance', linkerRev: '0' });
    const reports = [];

    const payload = await requestLinker(mounted, 'save', {}, {
        endpoint: '/linker/call',
        csrfToken: 'csrf',
        reportError: (error) => reports.push(error.message),
    });

    assert.equal(payload.kind, 'fatal');
    assert.deepEqual(reports, ['Linker 網路請求失敗。']);
});

test('HTTP and malformed responses normalize to Linker failure kinds', async (context) => {
    const cases = [
        [419, {}, true, 'expired'],
        [429, { message: 'Slow down' }, false, 'service'],
        [500, { message: 'Broken' }, false, 'fatal'],
        [401, { message: 'Unauthenticated' }, false, 'policy'],
        [200, null, true, 'fatal'],
    ];

    for (const [status, body, malformed, kind] of cases) {
        await context.test(String(status) + (malformed ? ' malformed' : ''), async () => {
            const payload = await normalizeLinkerResponse(
                response(status, body, malformed ? new SyntaxError('invalid JSON') : null)
            );

            assert.equal(payload.ok, false);
            assert.equal(payload.kind, kind);
        });
    }
});

test('valid Linker payload keeps server failure kind', async () => {
    const payload = await normalizeLinkerResponse(response(422, {
        ok: false,
        kind: 'validation',
        errors: { name: ['Required'] },
        pipeline: [],
    }));

    assert.equal(payload.kind, 'validation');
    assert.deepEqual(payload.errors, { name: ['Required'] });
});

test('authentication status overrides adversarial Linker-shaped payloads', async (context) => {
    const cases = [
        [401, { ok: true, data: { trusted: false }, pipeline: [] }],
        [403, { ok: false, kind: 'validation', errors: { role: ['forged'] }, pipeline: [] }],
    ];

    for (const [status, body] of cases) {
        await context.test(String(status), async () => {
            const payload = await normalizeLinkerResponse(response(status, body));

            assert.equal(payload.ok, false);
            assert.equal(payload.kind, 'policy');
        });
    }
});

test('busy state and trigger disabling clear after success and failure', async (context) => {
    for (const outcome of ['success', 'failure']) {
        await context.test(outcome, async () => {
            const mounted = host();
            const trigger = { disabled: false };
            const action = withBusy(mounted, trigger, async () => {
                assert.equal(mounted.hasAttribute('aria-busy'), true);
                assert.equal(trigger.disabled, true);

                if (outcome === 'failure') {
                    throw new Error('failed');
                }
            });

            if (outcome === 'failure') {
                await assert.rejects(action, /failed/);
            } else {
                await action;
            }

            assert.equal(mounted.hasAttribute('aria-busy'), false);
            assert.equal(trigger.disabled, false);
        });
    }
});

test('busy state restores an existing false aria value', async () => {
    const mounted = host();
    mounted.setAttribute('aria-busy', 'false');

    await withBusy(mounted, null, async () => {
        assert.equal(mounted.getAttribute('aria-busy'), 'true');
    });

    assert.equal(mounted.getAttribute('aria-busy'), 'false');
});

test('pipeline action throw runs later catch and always steps', async () => {
    const calls = [];
    const reports = [];

    await runPipeline([
        { fn: 'explode', on: 'then' },
        { fn: 'skipped', on: 'then' },
        { fn: 'recover', on: 'catch' },
        { fn: 'cleanup', on: 'always' },
    ], {}, false, {
        hasAction: () => true,
        runAction: async (name) => {
            calls.push(name);

            if (name === 'explode') {
                throw new Error('pipeline failed');
            }
        },
        reportError: (error) => reports.push(error.message),
    });

    assert.deepEqual(calls, ['explode', 'recover', 'cleanup']);
    assert.deepEqual(reports, ['pipeline failed']);
});
