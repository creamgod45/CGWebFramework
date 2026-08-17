import CGEvent from './Events/Event.js';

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

/** 插入後的共同收尾：跑 script、重新綁事件、通知頁面 */
function activate(root, payload) {
    // 片段內的 inline script 用 window.cgRenderRoot 定位自己。
    // shadow DOM 裡 document.getElementById / currentScript 都拿不到東西，
    // 這是唯一在四種 method 下都成立的方式。
    window.cgRenderRoot = root;

    try {
        runScripts(root);
    } finally {
        window.cgRenderRoot = null;
    }

    CGEvent.bind(root);

    document.dispatchEvent(new CustomEvent('cg:rendered', {
        detail: { root: root, ...payload },
        bubbles: true,
    }));

    return root;
}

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

    const body = new FormData();
    body.append('name', config.name || '');
    body.append('method', method);
    body.append('key', meta('render-token'));
    body.append('_token', meta('csrf-token'));

    if (config.target) {
        body.append('target', String(config.target));
    }

    Object.entries(config.params || {}).forEach(([key, value]) => {
        body.append('params[' + key + ']', value === null ? '' : String(value));
    });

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
            if (response.status === 422) {
                // 把驗證訊息帶出來，不然只看到一個 422 很難查
                return response.json().catch(() => ({})).then((body) => {
                    const error = new Error(
                        'renderBlade 驗證失敗：'
                        + Object.values(body.errors || {}).flat().join(' / ')
                    );
                    error.name = 'ValidationError';
                    error.errors = body.errors || {};
                    throw error;
                });
            }
            if (!response.ok) {
                throw new Error('renderBlade HTTP ' + response.status);
            }
            return response.json();
        })
        .then((payload) => {
            // token 一次性，伺服器已經換過，這裡跟上
            if (payload.key) {
                setMeta('render-token', payload.key);
            }

            const root = placers[method](payload.html, config.target, config);

            return activate(root, payload);
        });
};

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
    const params = {};

    // data-param-xxx="1" → params[xxx]=1
    Object.keys(data).forEach((key) => {
        if (key.startsWith('param') && key !== 'param') {
            const name = key.slice(5);
            params[name.charAt(0).toLowerCase() + name.slice(1)] = data[key];
        }
    });

    this.lock(element, true);

    return window.renderBlade({
        name: data.renderName,
        method: data.renderMethod || 'components',
        target: data.renderTarget,
        params: params,
    }).finally(() => this.lock(element, false));
};

CGEvent.register(RenderBladeEvent);

export default window.renderBlade;
