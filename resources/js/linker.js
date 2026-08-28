import state from './state.js';
import { permit } from './renderObject.js';
import { report } from './debug.js';
import { run as runAction, has as hasAction } from './linker/actions.js';

/**
 * $linker —— DOM 與伺服器 LinkerComponent 之間的橋。
 *
 * 模型是 RPC：前端送「呼叫哪一支業務方法、參數是什麼」，伺服器回
 *   data     —— 寫進客戶端狀態存放區，由既有的 data-state-* 自己上畫
 *   pipeline —— 具名動作序列，查表執行
 *
 * **沒有 eval。** 伺服器送的是資料不是程式，能力上限等於
 * resources/js/linker/actions.js 註冊了什麼 —— 那份清單就是
 * 「伺服器最多能叫瀏覽器做什麼」的完整答案。
 *
 * 這一支不含任何業務邏輯，也不會因為新增模組而長大。模組要做的事
 * 全部在 PHP 的 #[Computable] 方法裡。
 *
 * 宣告式屬性：
 *   <div @linker('customer')>                    掛載點（伺服器產生 instance）
 *   <button data-linker-call="edit"              呼叫哪一支方法
 *           data-linker-args='{"id": 3}'>        參數：JSON、欄位名清單、或 "form"
 *   <input  data-linker-call="search"
 *           data-linker-on="input"               預設 click；表單元素預設 change
 *           data-linker-debounce="400"           節流，避免每個鍵一次請求
 *           data-linker-args="keyword"           從狀態或欄位取值
 *           data-linker-confirm="確定刪除？">     送出前二次確認
 */

const ENDPOINT = () => meta('linker-url');
const MAX_PIPELINE = 20;

/** 每個實例一條佇列：前一個呼叫沒回來之前不送下一個，rev 才不會打架 */
const queues = new Map();

function meta(name) {
    const el = document.querySelector('meta[name="' + name + '"]');
    return el ? el.getAttribute('content') : '';
}

/** 往上找最近的 [data-linker] 掛載點，跨 shadow root */
function hostOf(element) {
    let node = element;

    while (node) {
        if (node.nodeType === Node.ELEMENT_NODE) {
            const found = node.closest('[data-linker]');

            if (found) {
                return found;
            }

            node = node.getRootNode();
            continue;
        }

        node = node.host || null;
    }

    return null;
}

/**
 * 收集參數。三種寫法：
 *   data-linker-args='{"id": 3}'   固定值（JSON）
 *   data-linker-args="form"        最近的 form 全部欄位
 *   data-linker-args="keyword,tab" 具名：先找同名欄位，再找狀態
 */
function argsOf(element, scope) {
    const raw = (element.dataset.linkerArgs || '').trim();

    if (!raw) {
        return {};
    }

    if (raw.charAt(0) === '{') {
        try {
            return JSON.parse(raw);
        } catch (error) {
            console.warn('linker：data-linker-args JSON 格式錯誤', element, error);
            return {};
        }
    }

    if (raw === 'form') {
        const form = element.closest('form');

        if (!form) {
            console.warn('linker：data-linker-args="form" 但找不到 form', element);
            return {};
        }

        /*
         * 讓已註冊的 submit guard 有機會擋下（FileDrop 在上傳中 / 失敗時會擋）。
         * 對 form 派事件不會真的送出，只是讓 handler 有機會 preventDefault()。
         * 這一段是從 CGEvent.guardSubmit() 搬過來的 —— 換了通訊層，
         * 但「上傳沒完成就不准送」這條規則不該重寫一次。
         */
        if (!form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }))) {
            return null;
        }

        const out = {};

        // 檔案欄位不進 JSON —— 上傳走 FileDrop 自己的端點，見架構書
        new FormData(form).forEach((value, key) => {
            if (!(value instanceof File) && key !== '_token') {
                out[key] = value;
            }
        });

        return out;
    }

    const out = {};

    raw.split(/[\s,]+/).filter(Boolean).forEach((key) => {
        const field = element.form?.elements?.[key] ?? document.querySelector('[name="' + key + '"]');

        if (element.dataset.stateBind === key) {
            // 綁定層與這支掛在同一個元素上時，元素本身才是最新的值
            out[key] = element.type === 'checkbox' ? element.checked : element.value;
        } else if (field) {
            out[key] = field.type === 'checkbox' ? field.checked : field.value;
        } else if (scope) {
            out[key] = scope.get(key, null);
        }
    });

    return out;
}

/**
 * 統一的失敗處理。這一段是整套設計省下最多程式碼的地方 ——
 * 每個模組不再各寫一次「這次失敗是哪一種、要畫在哪」。
 */
function handleFailure(payload, element) {
    const form = element.closest('form');

    switch (payload.kind) {
        case 'validation':
            paintFieldErrors(form, payload.errors || {});
            break;

        case 'policy':
        case 'service':
            runAction('ui.toast', { level: 'error', message: payload.message || '' }, { element });
            break;

        case 'expired':
            // 實例過期是正常流程：重載這一塊，伺服器會發新的 instance
            runAction('ui.toast', { level: 'warning', message: payload.message || '' }, { element });
            break;

        case 'conflict':
            runAction('ui.toast', { level: 'warning', message: payload.message || '' }, { element });
            break;

        default:
            report(new Error(payload.message || 'linker fatal'), { scope: 'linker', element: element });
    }
}

function paintFieldErrors(form, errors) {
    if (!form) {
        return;
    }

    form.querySelectorAll('[data-linker-error]').forEach((node) => node.remove());
    form.querySelectorAll('[aria-invalid="true"]').forEach((node) => node.removeAttribute('aria-invalid'));

    Object.keys(errors).forEach((field) => {
        const input = form.querySelector('[name="' + field + '"]');
        const message = Array.isArray(errors[field]) ? errors[field][0] : errors[field];

        if (!input) {
            return;
        }

        input.setAttribute('aria-invalid', 'true');

        const hint = document.createElement('span');
        hint.className = 'form-input-error';
        hint.setAttribute('data-linker-error', field);
        // textContent：訊息來自伺服器，但一律當資料處理
        hint.textContent = message;
        input.insertAdjacentElement('afterend', hint);
    });
}

/** 依序執行 pipeline。stop-on-error，失敗跳到最近的 catch */
async function runPipeline(pipeline, context) {
    if (!Array.isArray(pipeline) || pipeline.length === 0) {
        return;
    }

    if (pipeline.length > MAX_PIPELINE) {
        console.warn('linker：pipeline 超過 ' + MAX_PIPELINE + ' 步，只跑前面的');
        pipeline = pipeline.slice(0, MAX_PIPELINE);
    }

    let failed = false;

    for (const step of pipeline) {
        const on = step.on || 'then';

        if ((on === 'then' && failed) || (on === 'catch' && !failed)) {
            continue;
        }

        if (!hasAction(step.fn)) {
            // 不安靜略過：半套執行是最難查的 bug
            console.warn('linker：沒有註冊的動作 ' + step.fn);
            failed = true;
            continue;
        }

        try {
            await runAction(step.fn, step.args || {}, context);
        } catch (error) {
            failed = true;
            report(error, { scope: 'linker.pipeline', request: { fn: step.fn } });
        }
    }
}

/**
 * 送一次呼叫。同一個實例會排隊，避免 rev 對不上。
 */
function call(host, method, args, element) {
    const alias = host.dataset.linker;
    const instance = host.dataset.linkerInstance;
    const key = alias + ':' + instance;
    const previous = queues.get(key) || Promise.resolve();

    const next = previous.then(() => send(host, method, args, element)).catch(() => null);

    queues.set(key, next);

    return next;
}

async function send(host, method, args, element) {
    const alias = host.dataset.linker;

    host.setAttribute('aria-busy', 'true');

    try {
        const response = await fetch(ENDPOINT(), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': meta('csrf-token'),
                'X-Requested-With': 'XMLHttpRequest',
                Accept: 'application/json',
            },
            body: JSON.stringify({
                component: alias,
                instance: host.dataset.linkerInstance,
                rev: Number(host.dataset.linkerRev || 0),
                method: method,
                args: args,
            }),
        });

        const payload = await response.json().catch(() => ({ ok: false, kind: 'fatal' }));

        // rev 一律跟著伺服器走，包含失敗的情況
        if (typeof payload.rev === 'number') {
            host.dataset.linkerRev = String(payload.rev);
        }

        if (!payload.ok) {
            handleFailure(payload, element);

            return payload;
        }

        // 先寫狀態再跑 pipeline：順序反過來的話，dom.scrollTo 會看到還沒更新的畫面。
        // 有東西要寫才去要 scope —— 沒有 data 的呼叫不需要 state:write，
        // 也就不該因為缺權限而在 console 留紀錄
        const entries = Object.entries(payload.data || {});

        if (entries.length > 0) {
            const scope = scopeFor(element);

            if (scope) {
                entries.forEach(([key, value]) => scope.set(key, value));
            }
        }

        await runPipeline(payload.pipeline, { element, host });

        return payload;
    } finally {
        host.removeAttribute('aria-busy');
    }
}

/**
 * linker 寫狀態一樣要過允許清單，模板才會是真相。
 *
 * 但**只在真的要寫的時候問**：permit() 被拒絕會 console.warn，
 * 如果每個 data-linker-call 元素一觸發就先要 scope，畫面上有幾顆按鈕
 * 就會洗幾行警告 —— 即使那次呼叫根本沒有 data 要寫。
 */
function scopeFor(element) {
    const { ok, name } = permit(element, 'state:write');

    return ok ? state.scope(name) : null;
}

/** 給 argsOf 用的延遲版本：真的需要從狀態取值時才解析 */
function lazyScope(element) {
    let resolved;

    return {
        get(key, fallback) {
            if (resolved === undefined) {
                resolved = scopeFor(element);
            }

            return resolved ? resolved.get(key, fallback) : fallback;
        },
    };
}

/* 綁定 --------------------------------------------------------------- */

const bound = new WeakSet();
const timers = new Map();

export function bindLinker(root) {
    if (!root || !root.querySelectorAll) {
        return;
    }

    root.querySelectorAll('[data-linker-call]').forEach((element) => {
        if (bound.has(element)) {
            return;
        }

        bound.add(element);

        const host = hostOf(element);

        if (!host) {
            console.warn('linker：這個元素不在任何 @linker 掛載點裡面', element);
            return;
        }

        const isField = ['INPUT', 'SELECT', 'TEXTAREA'].includes(element.tagName);
        const type = element.dataset.linkerOn || (isField ? 'change' : 'click');
        const wait = Number(element.dataset.linkerDebounce || 0);

        element.addEventListener(type, (event) => {
            if (type === 'click') {
                event.preventDefault();
            }

            const confirmText = element.dataset.linkerConfirm;

            const fire = () => {
                const args = argsOf(element, lazyScope(element));

                // null 代表被 guard 擋下（例如 FileDrop 還在上傳）
                if (args === null) {
                    return Promise.resolve(null);
                }

                return call(host, element.dataset.linkerCall, args, element);
            };

            const go = () => {
                if (!confirmText) {
                    return fire();
                }

                return runAction('ui.confirm', { message: confirmText }, { element })
                    .then((confirmed) => (confirmed ? fire() : null));
            };

            if (wait > 0) {
                const key = element.dataset.linkerCall + ':' + (element.name || '');
                clearTimeout(timers.get(key));
                timers.set(key, setTimeout(go, wait));

                return;
            }

            go();
        });
    });
}

/**
 * 片段插入後重新掃描。
 *
 * 用事件而不是讓 renderBlade 直接 import 這支 —— linker.js 已經 import 了
 * renderBlade（render.fragment 動作要用），反過來再 import 會形成循環。
 */
document.addEventListener('cg:rendered', (event) => bindLinker(event.detail.root));

window.addEventListener('DOMContentLoaded', () => bindLinker(document));

export default bindLinker;
