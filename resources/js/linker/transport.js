const MAX_PIPELINE = 20;
const busyHosts = new WeakMap();
const busyElements = new WeakMap();

function failure(kind, message, extra = {}) {
    return {
        ok: false,
        data: {},
        pipeline: [],
        kind,
        message,
        errors: {},
        ...extra,
    };
}

function isLinkerPayload(payload) {
    return payload !== null
        && typeof payload === 'object'
        && typeof payload.ok === 'boolean';
}

export function buildLinkerRequest(host, method, args, { endpoint, csrfToken }) {
    const stateless = host.dataset.linkerMode === 'stateless';
    const url = stateless ? host.dataset.linkerUrl : endpoint;

    if (typeof url !== 'string' || url.trim() === '') {
        throw new Error('Missing Linker endpoint.');
    }

    const body = stateless
        ? { method, args }
        : {
            component: host.dataset.linker,
            instance: host.dataset.linkerInstance,
            rev: Number(host.dataset.linkerRev || 0),
            method,
            args,
        };

    return {
        url,
        options: {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
                Accept: 'application/json',
            },
            body: JSON.stringify(body),
        },
    };
}

export async function normalizeLinkerResponse(response) {
    let payload = null;

    try {
        payload = await response.json();
    } catch {
        payload = null;
    }

    const result = classifyLinkerResponse(response, payload);

    // 失敗回應也可能帶著失敗前的 dump（例外前呼叫過 dump()），不要丟掉
    if (payload && typeof payload === 'object' && payload.debug && result !== payload) {
        result.debug = payload.debug;
    }

    return result;
}

function classifyLinkerResponse(response, payload) {
    if (response.status === 419) {
        return failure('expired', '頁面驗證已過期，請重新整理後再試。');
    }

    if (response.status === 429) {
        return failure('service', payload?.message || '操作過於頻繁，請稍後再試。');
    }

    if (response.status >= 500) {
        return failure('fatal', payload?.message || ('HTTP ' + response.status), {
            server: payload,
        });
    }

    if (response.status === 401 || response.status === 403) {
        return failure('policy', payload?.message || '沒有權限執行此操作。');
    }

    if (isLinkerPayload(payload)) {
        return payload;
    }

    return failure('fatal', response.ok ? 'Linker 回應不是有效 JSON。' : ('HTTP ' + response.status));
}

export async function requestLinker(host, method, args, {
    endpoint,
    csrfToken,
    fetchImpl = globalThis.fetch,
    reportError = () => {},
}) {
    let request;

    try {
        request = buildLinkerRequest(host, method, args, { endpoint, csrfToken });
        const response = await fetchImpl(request.url, request.options);

        return await normalizeLinkerResponse(response);
    } catch {
        const requestUrl = String(request?.url || '');
        const safeError = new Error('Linker 網路請求失敗。');

        safeError.name = 'LinkerTransportError';

        reportError(safeError, {
            request: {
                method: request?.options?.method || 'POST',
                url: requestUrl.split('?')[0],
            },
        });

        return failure('fatal', safeError.message, { reported: true });
    }
}

export function applyTransportCursor(host, payload) {
    if (host.dataset.linkerMode === 'stateless') {
        if (typeof payload.url === 'string' && payload.url !== '') {
            host.dataset.linkerUrl = payload.url;
        }

        return;
    }

    if (typeof payload.rev === 'number') {
        host.dataset.linkerRev = String(payload.rev);
    }
}

export function createHostQueue(reportError = () => {}) {
    const queues = new WeakMap();

    return function enqueue(host, task) {
        const previous = queues.get(host) || Promise.resolve();
        const next = previous.then(task);
        const guarded = next.catch(() => {
            const safeError = new Error('Linker 呼叫失敗。');

            safeError.name = 'LinkerQueueError';
            reportError(safeError, {
                host: {
                    alias: host.dataset.linker || '',
                    mode: host.dataset.linkerMode || 'stateful',
                },
            });

            return failure('fatal', safeError.message);
        });

        queues.set(host, guarded);

        const release = () => {
            if (queues.get(host) === guarded) {
                queues.delete(host);
            }
        };

        guarded.then(release, release);

        return guarded;
    };
}

export async function withBusy(host, element, action) {
    let hostState = busyHosts.get(host);

    if (!hostState) {
        const hadBusy = host.hasAttribute('aria-busy');
        hostState = {
            count: 0,
            hadBusy,
            busyValue: hadBusy ? host.getAttribute('aria-busy') : null,
        };
        busyHosts.set(host, hostState);
    }

    hostState.count++;

    const canDisable = element !== null && element !== undefined && 'disabled' in element;
    let elementState = canDisable ? busyElements.get(element) : null;

    if (canDisable && !elementState) {
        elementState = { count: 0, wasDisabled: element.disabled };
        busyElements.set(element, elementState);
    }

    host.setAttribute('aria-busy', 'true');

    if (canDisable) {
        elementState.count++;
        element.disabled = true;
    }

    try {
        return await action();
    } finally {
        hostState.count--;

        if (hostState.count === 0) {
            busyHosts.delete(host);

            if (hostState.hadBusy) {
                host.setAttribute('aria-busy', hostState.busyValue ?? '');
            } else {
                host.removeAttribute('aria-busy');
            }
        }

        if (canDisable) {
            elementState.count--;

            if (elementState.count === 0) {
                busyElements.delete(element);
                element.disabled = elementState.wasDisabled;
            }
        }
    }
}

export async function runPipeline(pipeline, context, failed = false, {
    hasAction,
    runAction,
    reportError,
    warn = () => {},
}) {
    if (!Array.isArray(pipeline) || pipeline.length === 0) {
        return;
    }

    if (pipeline.length > MAX_PIPELINE) {
        warn('linker：pipeline 超過 ' + MAX_PIPELINE + ' 步，只跑前面的');
        pipeline = pipeline.slice(0, MAX_PIPELINE);
    }

    for (const step of pipeline) {
        const on = step.on || 'then';

        if ((on === 'then' && failed) || (on === 'catch' && !failed)) {
            continue;
        }

        if (!hasAction(step.fn)) {
            warn('linker：沒有註冊的動作 ' + step.fn);
            failed = true;
            continue;
        }

        try {
            await runAction(step.fn, step.args || {}, context);
        } catch (error) {
            failed = true;
            reportError(error, { request: { fn: step.fn } });
        }
    }
}
