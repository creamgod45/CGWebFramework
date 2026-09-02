const MAX_PIPELINE = 20;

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
        url: stateless ? host.dataset.linkerUrl : endpoint,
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
    } catch (error) {
        payload = null;
    }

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
    } catch (error) {
        const requestUrl = String(request?.url || '');

        reportError(error, {
            request: {
                method: request?.options?.method || 'POST',
                url: requestUrl.split('?')[0],
            },
        });

        return failure('fatal', error?.message || 'Linker 網路請求失敗。', { reported: true });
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
        const guarded = next.catch((error) => {
            reportError(error, {
                host: {
                    alias: host.dataset.linker || '',
                    mode: host.dataset.linkerMode || 'stateful',
                },
            });

            return failure('fatal', error?.message || 'Linker 呼叫失敗。');
        });

        queues.set(host, guarded);

        return guarded;
    };
}

export async function withBusy(host, element, action) {
    const hostWasBusy = host.hasAttribute('aria-busy');
    const canDisable = element !== null && element !== undefined && 'disabled' in element;
    const elementWasDisabled = canDisable ? element.disabled : false;

    host.setAttribute('aria-busy', 'true');

    if (canDisable) {
        element.disabled = true;
    }

    try {
        return await action();
    } finally {
        if (!hostWasBusy) {
            host.removeAttribute('aria-busy');
        }

        if (canDisable) {
            element.disabled = elementWasDisabled;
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
