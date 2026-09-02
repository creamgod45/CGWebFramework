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
    addEventListener(type, listener) {
        documentListeners.set(type, listener);
    },
    dispatchEvent() {},
    querySelector(selector) {
        const name = selector.match(/meta\[name="([^"]+)"\]/)?.[1];
        const values = {
            'app-debug': '0',
            'csrf-token': 'csrf',
            'linker-url': '/linker/call',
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

function triggerFor(host) {
    const listeners = new Map();

    return {
        nodeType: Node.ELEMENT_NODE,
        tagName: 'BUTTON',
        dataset: { linkerCall: 'ping' },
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

const { bindLinker, callLinker } = await import('../../resources/js/linker.js');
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

        if (url === '/linker/call') {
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
            url: '/linker/call',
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

    register('test.nested-call', (args, context) => callLinker(context.element, 'nested', {}));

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
