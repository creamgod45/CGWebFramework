import assert from 'node:assert/strict';
import test from 'node:test';

const windowListeners = new Map();
const documentListeners = new Map();
const originalFetch = globalThis.fetch;

globalThis.Node = { ELEMENT_NODE: 1 };
globalThis.CustomEvent = class CustomEvent {
    constructor(type, options = {}) {
        this.type = type;
        this.detail = options.detail;
    }
};
globalThis.window = {
    addEventListener(type, listener) {
        windowListeners.set(type, listener);
    },
    CGEvents: [],
};
globalThis.document = {
    documentElement: { getAttribute: (name) => (name === 'data-cg-endpoints' ? 'm-test' : null) },
    addEventListener(type, listener) {
        documentListeners.set(type, listener);
    },
    dispatchEvent() {},
    querySelector(selector) {
        const name = selector.match(/meta\[name="([^"]+)"\]/)?.[1];
        const values = {
            'app-debug': '0',
            'csrf-token': 'csrf',
            'm-test': JSON.stringify({ r: '/p/render', t: '/p/render/token', l: '/p/linker' }),
        };

        return name && values[name] !== undefined
            ? { getAttribute: () => values[name] }
            : null;
    },
    createElement() {
        return {};
    },
};
globalThis.fetch = async () => {
    throw new Error('Unexpected real network request from linker runtime test.');
};

test.after(() => {
    globalThis.fetch = originalFetch;
});

function mountedHost(dataset) {
    const attributes = new Set();

    return {
        nodeType: Node.ELEMENT_NODE,
        dataset: {
            renderBladeObject: 'linker-test',
            renderAllow: 'state:write',
            ...dataset,
        },
        setAttribute(name) {
            attributes.add(name);
        },
        removeAttribute(name) {
            attributes.delete(name);
        },
        hasAttribute(name) {
            return attributes.has(name);
        },
        querySelector() {
            return null;
        },
    };
}

function triggerFor(host, method = 'ping') {
    const listeners = new Map();

    return {
        nodeType: Node.ELEMENT_NODE,
        tagName: 'BUTTON',
        dataset: { linkerCall: method },
        disabled: false,
        listeners,
        addEventListener(type, listener) {
            listeners.set(type, listener);
        },
        hasAttribute() {
            return false;
        },
        closest(selector) {
            if (selector === '[data-linker]' || selector === '[data-render-blade-object]') {
                return host;
            }

            return null;
        },
    };
}

function rootWith(...triggers) {
    return {
        querySelectorAll() {
            return triggers;
        },
    };
}

function response(body) {
    return {
        status: 200,
        ok: true,
        async json() {
            return body;
        },
    };
}

function deferred() {
    let resolve;
    const promise = new Promise((resolvePromise) => {
        resolve = resolvePromise;
    });

    return { promise, resolve };
}

const { bindLinker, refreshOnReconnect } = await import('../../resources/js/linker.js');
const { register } = await import('../../resources/js/linker/actions.js');

test('installed handlers route both transport modes and update their cursors', async () => {
    const statefulHost = mountedHost({
        linker: 'statefulProbe',
        linkerInstance: '11111111-1111-4111-8111-111111111111',
        linkerRev: '4',
    });
    const statelessHost = mountedHost({
        linker: 'statelessProbe',
        linkerMode: 'stateless',
        linkerUrl: '/linker/stateless/statelessProbe/call?signature=old',
    });
    const statefulTrigger = triggerFor(statefulHost);
    const statelessTrigger = triggerFor(statelessHost);
    const requests = [];
    const pipelineCalls = [];

    register('test.capture', (args) => pipelineCalls.push(args.value));

    const fetchImpl = async (url, options) => {
        requests.push({ url, body: JSON.parse(options.body) });

        if (url === '/p/linker') {
            return response({ ok: true, data: {}, pipeline: [], rev: 5 });
        }

        return response({
            ok: false,
            data: {},
            kind: 'validation',
            message: 'Invalid input',
            errors: {},
            pipeline: [{ fn: 'test.capture', args: { value: 'caught' }, on: 'catch' }],
            url: '/linker/stateless/statelessProbe/call?signature=renewed',
        });
    };

    bindLinker(rootWith(statefulTrigger, statelessTrigger), { fetchImpl });

    const event = { preventDefault() {} };
    await statefulTrigger.listeners.get('click')(event);
    await statelessTrigger.listeners.get('click')(event);

    assert.deepEqual(requests, [
        {
            url: '/p/linker',
            body: {
                component: 'statefulProbe',
                instance: '11111111-1111-4111-8111-111111111111',
                rev: 4,
                method: 'ping',
                args: {},
            },
        },
        {
            url: '/linker/stateless/statelessProbe/call?signature=old',
            body: { method: 'ping', args: {} },
        },
    ]);
    assert.equal(statefulHost.dataset.linkerRev, '5');
    assert.equal(statelessHost.dataset.linkerUrl, '/linker/stateless/statelessProbe/call?signature=renewed');
    assert.deepEqual(pipelineCalls, ['caught']);
    assert.equal(statefulHost.hasAttribute('aria-busy'), false);
    assert.equal(statelessHost.hasAttribute('aria-busy'), false);
});

test('pipeline can await a nested same-host call after cursor advances', async () => {
    const mounted = mountedHost({
        linker: 'nestedProbe',
        linkerInstance: '22222222-2222-4222-8222-222222222222',
        linkerRev: '0',
    });
    const trigger = triggerFor(mounted);
    const requests = [];

    register('test.nested-call', (args, context) => context.callLinker('nested', {}));

    const fetchImpl = async (url, options) => {
        const body = JSON.parse(options.body);
        requests.push({ url, body });

        if (body.method === 'ping') {
            return response({
                ok: true,
                data: {},
                pipeline: [{ fn: 'test.nested-call', args: {}, on: 'then' }],
                rev: 1,
            });
        }

        return response({ ok: true, data: {}, pipeline: [], rev: 2 });
    };

    bindLinker(rootWith(trigger), { fetchImpl });

    const completed = trigger.listeners.get('click')({ preventDefault() {} });
    const result = await Promise.race([
        completed.then(() => 'completed'),
        new Promise((resolve) => setImmediate(() => resolve('deadlocked'))),
    ]);

    assert.equal(result, 'completed');
    assert.deepEqual(requests.map(({ body }) => [body.method, body.rev]), [
        ['ping', 0],
        ['nested', 1],
    ]);
    assert.equal(mounted.dataset.linkerRev, '2');
    assert.equal(mounted.hasAttribute('aria-busy'), false);
    assert.equal(trigger.disabled, false);
});

test('external calls preserve full response and pipeline order', async () => {
    const mounted = mountedHost({
        linker: 'orderedProbe',
        linkerInstance: '33333333-3333-4333-8333-333333333333',
        linkerRev: '0',
    });
    const firstTrigger = triggerFor(mounted, 'first');
    const secondTrigger = triggerFor(mounted, 'second');
    const pipelineStarted = deferred();
    const releasePipeline = deferred();
    const events = [];

    register('test.block-pipeline', async () => {
        events.push('first:pipeline:start');
        pipelineStarted.resolve();
        await releasePipeline.promise;
        events.push('first:pipeline:end');
    });
    register('test.second-pipeline', () => events.push('second:pipeline'));

    const fetchImpl = async (url, options) => {
        const body = JSON.parse(options.body);
        events.push(body.method + ':fetch');

        if (body.method === 'first') {
            return response({
                ok: true,
                data: {},
                pipeline: [{ fn: 'test.block-pipeline', args: {}, on: 'then' }],
                rev: 1,
            });
        }

        return response({
            ok: true,
            data: {},
            pipeline: [{ fn: 'test.second-pipeline', args: {}, on: 'then' }],
            rev: 2,
        });
    };

    bindLinker(rootWith(firstTrigger, secondTrigger), { fetchImpl });

    const first = firstTrigger.listeners.get('click')({ preventDefault() {} });
    await pipelineStarted.promise;
    const second = secondTrigger.listeners.get('click')({ preventDefault() {} });

    await Promise.resolve();
    assert.deepEqual(events, ['first:fetch', 'first:pipeline:start']);

    releasePipeline.resolve();
    await Promise.all([first, second]);

    assert.deepEqual(events, [
        'first:fetch',
        'first:pipeline:start',
        'first:pipeline:end',
        'second:fetch',
        'second:pipeline',
    ]);
    assert.equal(mounted.dataset.linkerRev, '2');
    assert.equal(mounted.hasAttribute('aria-busy'), false);
});

test('pipeline rejects a different-host nested element without poisoning its queue', async () => {
    const currentHost = mountedHost({
        linker: 'currentProbe',
        linkerInstance: '44444444-4444-4444-8444-444444444444',
        linkerRev: '0',
    });
    const otherHost = mountedHost({
        linker: 'otherProbe',
        linkerInstance: '55555555-5555-4555-8555-555555555555',
        linkerRev: '0',
    });
    const firstTrigger = triggerFor(currentHost, 'first');
    const laterTrigger = triggerFor(currentHost, 'later');
    const otherTrigger = triggerFor(otherHost, 'other');
    const requests = [];
    let rejectionChecked = false;

    register('test.reject-other-host', async (args, context) => {
        await assert.rejects(
            context.callLinker('nested', {}, otherTrigger),
            /Nested Linker call must use the current host/,
        );
        rejectionChecked = true;
    });

    const fetchImpl = async (url, options) => {
        const body = JSON.parse(options.body);
        requests.push({ url, component: body.component, method: body.method, rev: body.rev });

        if (body.method === 'first') {
            return response({
                ok: true,
                data: {},
                pipeline: [{ fn: 'test.reject-other-host', args: {}, on: 'then' }],
                rev: 1,
            });
        }

        return response({ ok: true, data: {}, pipeline: [], rev: 2 });
    };

    bindLinker(rootWith(firstTrigger, laterTrigger, otherTrigger), { fetchImpl });

    await firstTrigger.listeners.get('click')({ preventDefault() {} });
    await laterTrigger.listeners.get('click')({ preventDefault() {} });

    assert.equal(rejectionChecked, true);
    assert.deepEqual(requests, [
        { url: '/p/linker', component: 'currentProbe', method: 'first', rev: 0 },
        { url: '/p/linker', component: 'currentProbe', method: 'later', rev: 1 },
    ]);
    assert.equal(currentHost.dataset.linkerRev, '2');
    assert.equal(otherHost.dataset.linkerRev, '0');
    assert.equal(currentHost.hasAttribute('aria-busy'), false);
    assert.equal(otherHost.hasAttribute('aria-busy'), false);
});

function captureToasts() {
    const toasts = [];
    const originalWarn = console.warn;

    console.warn = () => {};
    register('ui.toast', (args) => toasts.push(args));
    console.warn = originalWarn;

    return toasts;
}

test('network failure shows the fixed translated toast once and is not retried', async () => {
    const toasts = captureToasts();
    const mounted = mountedHost({
        linker: 'offlineProbe',
        linkerInstance: '55555555-5555-4555-8555-555555555555',
        linkerRev: '0',
    });
    const trigger = triggerFor(mounted, 'save');
    let attempts = 0;

    window.__ = (key) => ({ 'linker.network': '（語系）網路連線失敗' })[key] ?? key;

    try {
        bindLinker(rootWith(trigger), {
            fetchImpl: async () => {
                attempts++;
                throw new TypeError('Failed to fetch');
            },
        });

        const payload = await trigger.listeners.get('click')({ preventDefault() {} });

        assert.equal(payload.kind, 'network');
        assert.equal(attempts, 1);
        assert.deepEqual(toasts, [{ level: 'warning', message: '（語系）網路連線失敗' }]);
        assert.equal(mounted.hasAttribute('aria-busy'), false);
        assert.equal(trigger.disabled, false);
    } finally {
        delete window.__;
    }
});

test('fatal toast is fixed text and never echoes the server message', async () => {
    const toasts = captureToasts();
    const mounted = mountedHost({
        linker: 'fatalProbe',
        linkerInstance: '66666666-6666-4666-8666-666666666666',
        linkerRev: '0',
    });
    const trigger = triggerFor(mounted, 'save');
    const originalError = console.error;

    console.error = () => {};

    try {
        bindLinker(rootWith(trigger), {
            fetchImpl: async () => ({
                status: 500,
                ok: false,
                async json() {
                    return { message: 'SQLSTATE[42P01] secret_table', exception: 'QueryException' };
                },
            }),
        });

        await trigger.listeners.get('click')({ preventDefault() {} });
    } finally {
        console.error = originalError;
    }

    assert.equal(toasts.length, 1);
    assert.equal(toasts[0].level, 'error');
    assert.equal(JSON.stringify(toasts).includes('secret_table'), false);
});

test('reconnect refresh only re-runs elements marked as reads, never confirmed writes', async () => {
    const mounted = mountedHost({
        linker: 'reconnectProbe',
        linkerInstance: '77777777-7777-4777-8777-777777777777',
        linkerRev: '0',
    });
    const methods = [];

    // 同一個 host 綁上 fetch：refreshOnReconnect 走的是 callLinker，吃 bindLinker 註冊的 runtime
    bindLinker(rootWith(triggerFor(mounted, 'noop')), {
        fetchImpl: async (url, options) => {
            const body = JSON.parse(options.body);
            methods.push({ method: body.method, args: body.args });

            return response({ ok: true, data: {}, pipeline: [] });
        },
    });

    const marked = (method, attributes = {}) => ({
        ...triggerFor(mounted, method),
        hasAttribute: (name) => name in attributes,
        getAttribute: (name) => attributes[name] ?? null,
    });

    const read = marked('show', { 'data-linker-args': '{"page": 2}' });
    const destructive = marked('delete', { 'data-linker-confirm': '確定刪除？', 'data-linker-args': '{"id": 1}' });

    refreshOnReconnect({ querySelectorAll: () => [read, destructive] });
    await new Promise((resolve) => setTimeout(resolve, 0));

    assert.deepEqual(methods, [{ method: 'show', args: { page: 2 } }]);
});
