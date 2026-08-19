import CGEvent from './Events/Event.js';
import { report, renderErrorCard } from './debug.js';
import { start as progressStart, done as progressDone, reset as progressReset } from './progress.js';
import state from './state.js';

/**
 * renderBlade — 向伺服器要一段 Blade 片段並放進畫面
 *
 *   window.renderBlade({
 *       name: 'App\\Http\\Controllers\\CustomerController',
 *       method: 'components',      // isolated | toast | components | page
 *       target: '#customer-panel', // components / isolated 需要
 *       params: { id: 1 },
 *   });
 *
 * 放進畫面後會做兩件事，這是「載入後 JS 仍能運作」的關鍵：
 *   1. 重建 <script> 節點 —— innerHTML 塞進去的 script 瀏覽器不會執行
 *   2. 對新節點呼叫 CGEvent.bind() —— 讓 data-cg-event 重新生效
 *
 * 狀態：window.renderBlade.state（見 state.js）是純客戶端的存放區，
 * 只在瀏覽器裡，不會併進上面這個請求。片段被換掉後仍讀得回來。
 */

const meta = (name) => {
    const el = document.querySelector('meta[name="' + name + '"]');
    return el ? el.getAttribute('content') : '';
};

const setMeta = (name, value) => {
    const el = document.querySelector('meta[name="' + name + '"]');
    if (el) {
        el.setAttribute('content', value);
    }
};

/**
 * innerHTML 插入的 <script> 不會執行（HTML 規格如此）。
 * 複製成新節點才會跑，順序保持原樣。
 */
function runScripts(root) {
    if (!root) {
        return;
    }

    root.querySelectorAll('script').forEach((old) => {
        const script = document.createElement('script');

        Array.from(old.attributes).forEach((attr) => {
            script.setAttribute(attr.name, attr.value);
        });

        script.textContent = old.textContent;
        old.replaceWith(script);
    });
}

/**
 * 這次渲染要用的狀態命名空間。
 * 以 target 為準（同一個容器重新渲染就是同一份狀態，這正是要接回去的東西）；
 * 沒有 target 的 toast / page 退而用 name + method，至少不會互相蓋。
 */
function scopeOf(config, method) {
    const target = config.target;
    const key = target
        ? (typeof target === 'string' ? target : (target.id ? '#' + target.id : ''))
        : '';

    return state.scope(key || ((config.name || 'anonymous') + '@' + method));
}

/** 插入後的共同收尾：跑 script、重新綁事件、通知頁面 */
function activate(root, payload, scope) {
    // 片段內的 inline script 用 window.cgRenderRoot 定位自己。
    // shadow DOM 裡 document.getElementById / currentScript 都拿不到東西，
    // 這是唯一在四種 method 下都成立的方式。
    window.cgRenderRoot = root;

    // 同理，inline script 用 window.cgRenderState 拿到自己這一份狀態，
    // 不用知道命名空間怎麼拼。只在 script 執行期間有值。
    window.cgRenderState = scope;

    try {
        runScripts(root);
    } finally {
        window.cgRenderRoot = null;
        window.cgRenderState = null;
    }

    CGEvent.bind(root);

    // 插進來的內容可能還有自動渲染容器
    if (window.renderBladeAuto) {
        window.renderBladeAuto(root);
    }

    document.dispatchEvent(new CustomEvent('cg:rendered', {
        // payload 先展開：root / state 是本地算出來的，不讓伺服器回傳同名欄位蓋掉
        detail: { ...payload, root: root, state: scope },
        bubbles: true,
    }));

    return root;
}

/** data-param-xxx="1" → params[xxx]=1 */
function paramsOf(element) {
    const params = {};

    Object.keys(element.dataset).forEach((key) => {
        if (key.startsWith('param') && key !== 'param') {
            const name = key.slice(5);
            params[name.charAt(0).toLowerCase() + name.slice(1)] = element.dataset[key];
        }
    });

    return params;
}

/**
 * 頁面載入時自動渲染的容器：
 *
 *   <div id="x" data-render-auto
 *        data-render-name="App\Http\Controllers\CustomerController"
 *        data-param-id="3" data-param-mode="detail"></div>
 *
 * 需要 id，因為 renderBlade 是靠 CSS 選擇器決定插入位置。
 * 渲染完成後移除 data-render-auto，避免巢狀內容被重複觸發。
 */
window.renderBladeAuto = function (root) {
    const hosts = (root || document).querySelectorAll('[data-render-auto]');

    return Promise.all(Array.from(hosts).map((host) => {
        if (!host.id) {
            console.warn('renderBladeAuto：容器需要 id', host);
            return Promise.resolve(null);
        }

        host.removeAttribute('data-render-auto');

        return window.renderBlade({
            name: host.dataset.renderName,
            method: host.dataset.renderMethod || 'components',
            target: '#' + host.id,
            params: paramsOf(host),
            element: host,
        }).catch(() => {
            // renderBlade 內部已經回報並在容器留下錯誤卡，這裡只是不讓
            // Promise.all 因為單一容器失敗就整個 reject
            return null;
        });
    }));
};

function resolveTarget(target) {
    if (!target) {
        return null;
    }
    return typeof target === 'string' ? document.querySelector(target) : target;
}

function toastContainer() {
    let container = document.querySelector('.cg-toast-container');

    if (!container) {
        container = document.createElement('div');
        container.className = 'cg-toast-container';
        document.body.appendChild(container);
    }

    return container;
}

/** 四種放置方式 */
const placers = {
    /** 整頁替換 body */
    page(html) {
        document.body.innerHTML = html;
        return document.body;
    },

    /** 換掉 target 的內容 */
    components(html, target) {
        const host = resolveTarget(target);

        if (!host) {
            console.warn('renderBlade：components 需要有效的 target');
            return null;
        }

        host.innerHTML = html;
        return host;
    },

    /** 疊加到右下角，預設 6 秒後自己收掉 */
    toast(html, target, options) {
        const node = document.createElement('div');
        node.className = 'cg-toast';
        node.setAttribute('role', 'status');
        node.innerHTML = html;

        toastContainer().appendChild(node);

        const timeout = Number(options.timeout) || 6000;
        if (timeout > 0) {
            setTimeout(() => node.remove(), timeout);
        }

        return node;
    },

    /** 塞進 shadow root：外面的 CSS 進不來，裡面的選擇器也漏不出去 */
    isolated(html, target) {
        const host = resolveTarget(target) || document.body.appendChild(document.createElement('div'));

        const shadow = host.shadowRoot || host.attachShadow({ mode: 'open' });
        shadow.innerHTML = html;

        return shadow;
    },
};

window.renderBlade = function (options) {
    const config = options || {};
    const method = config.method || 'components';

    if (!placers[method]) {
        return Promise.reject(new Error('renderBlade：不支援的 method ' + method));
    }

    // 這次渲染的狀態命名空間。只給片段自己用，下面組 FormData 時不碰它 ——
    // 狀態永遠不出瀏覽器。
    const scope = scopeOf(config, method);

    const body = new FormData();
    body.append('name', config.name || '');
    body.append('method', method);
    body.append('key', meta('render-token'));
    body.append('_token', meta('csrf-token'));

    if (config.target) {
        body.append('target', String(config.target));
    }

    // 目標網址：伺服器靠它反解路由，選單的 isActive 才會亮對
    if (config.url) {
        body.append('url', String(config.url));
    }

    Object.entries(config.params || {}).forEach(([key, value]) => {
        body.append('params[' + key + ']', value === null ? '' : String(value));
    });

    // 目標容器標記忙碌中，輔助技術與 CSS 都用得到
    const busyHost = resolveTarget(config.target);
    if (busyHost) {
        busyHost.setAttribute('aria-busy', 'true');
    }

    progressStart();

    return fetch(meta('render-url'), {
        method: 'POST',
        body: body,
        credentials: 'same-origin',
        headers: {
            'X-CSRF-TOKEN': meta('csrf-token'),
            'X-Requested-With': 'XMLHttpRequest',
            Accept: 'application/json',
        },
    })
        .then((response) => {
            if (response.ok) {
                return response.json();
            }

            // 非 2xx 一律解析 body。Laravel 在 APP_DEBUG=true 會回
            // { message, exception, file, line, trace }，那是最有價值的線索
            return response.json().catch(() => ({})).then((body) => {
                const error = new Error(
                    body.message || ('renderBlade HTTP ' + response.status)
                );

                error.status = response.status;

                if (response.status === 422) {
                    error.name = 'ValidationError';
                    error.errors = body.errors || {};
                    error.message = 'renderBlade 驗證失敗：'
                        + Object.values(body.errors || {}).flat().join(' / ');
                } else if (body.exception) {
                    error.name = 'ServerError';
                    error.server = {
                        exception: body.exception,
                        file: body.file,
                        line: body.line,
                        trace: body.trace,
                    };
                }

                throw error;
            });
        })
        .then((payload) => {
            // token 一次性，伺服器已經換過，這裡跟上
            if (payload.key) {
                setMeta('render-token', payload.key);
            }

            const root = placers[method](payload.html, config.target, config);

            return activate(root, payload, scope);
        })
        .finally(() => {
            progressDone();

            // page 模式把 body 換掉了，指示條節點也跟著消失，要重建
            if (method === 'page') {
                progressReset();
            } else if (busyHost && busyHost.isConnected) {
                busyHost.removeAttribute('aria-busy');
            }
        })
        .catch((error) => {
            // 統一回報：console 分組 + 注入點顯示錯誤卡 + cg:error 事件
            report(error, {
                scope: 'renderBlade',
                element: config.element || null,
                request: {
                    name: config.name,
                    method: method,
                    target: config.target,
                    params: config.params,
                },
            });

            renderErrorCard(resolveTarget(config.target), error, { scope: 'renderBlade' });

            // 標記過的錯誤不再被 unhandledrejection 重複回報
            error.cgReported = true;

            throw error;
        });
};

/**
 * 客戶端狀態掛在函式物件上，呼叫端只要記得一個名字：
 *
 *   window.renderBlade.state.set('panel.tab', 'detail');
 *   window.renderBlade.state.scope('#panel').get('tab', 'summary');
 *
 * 這份資料只在瀏覽器（預設 sessionStorage），不會出現在任何請求裡。
 */
window.renderBlade.state = state;

/**
 * 也註冊成 CGEvent，讓 HTML 直接宣告即可觸發：
 *
 *   <button data-cg-event="renderBlade"
 *           data-render-name="App\Http\Controllers\CustomerController"
 *           data-render-method="components"
 *           data-render-target="#panel">開啟</button>
 */
function RenderBladeEvent() {
    CGEvent.call(this, RenderBladeEvent.eventName);
}

RenderBladeEvent.eventName = 'renderBlade';

RenderBladeEvent.prototype = Object.create(CGEvent.prototype);
RenderBladeEvent.prototype.constructor = RenderBladeEvent;

RenderBladeEvent.prototype.handle = function (element) {
    const data = element.dataset;
    const params = paramsOf(element);

    this.lock(element, true);

    return window.renderBlade({
        name: data.renderName,
        method: data.renderMethod || 'components',
        target: data.renderTarget,
        params: params,
        element: element,
    }).finally(() => this.lock(element, false));
};

CGEvent.register(RenderBladeEvent);

export default window.renderBlade;
