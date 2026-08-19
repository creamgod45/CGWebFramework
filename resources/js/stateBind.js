import state from './state.js';
import { permit } from './renderObject.js';

/**
 * 把狀態綁到 HTML 上。這是頁面唯一碰得到狀態的入口 —— 沒有 window，
 * 沒有 inline script 管道，只有這幾個屬性，而且要先過允許清單。
 *
 *   <section data-render-blade-object="filters"
 *            data-render-allow="state:read state:write">
 *       <input data-state-bind="keyword">                表單值雙向同步
 *       <span data-state-text="keyword"></span>          顯示文字
 *       <div data-state-show="advanced">…</div>          真值才顯示
 *       <li data-state-class="advanced:is-open">…</li>   真值才加 class
 *       <button data-state-set="tab=detail">明細</button> 點了寫入
 *       <button data-state-toggle="advanced">進階</button> 點了反轉布林
 *   </section>
 *
 * 授權：
 *   單向顯示（text / show / class）要 state:read；
 *   會寫入的（bind / set / toggle）要 state:write。
 *   雙向的 data-state-bind 也會讀，但拿得到寫的權限就一定讀得到，不另外要求。
 *
 * 命名空間：key 落在最近那個 data-render-blade-object 的名稱底下，
 * 所以同一個片段渲染在兩個物件裡不會互相蓋。要跨物件共用就加 @：
 * data-state-text="@theme"（一樣要有該物件的 state:read）。
 *
 * 綁定時機與 CGEvent.bind() 一樣：頁面 boot 一次，renderBlade 每次插入內容再一次。
 *
 * 生命週期最麻煩的是「解除訂閱」——片段被換掉後節點沒了，訂閱卻還在，
 * 會對死節點寫字。這裡的作法是每次綁定前先掃一遍註冊表，
 * 把 isConnected === false 的通通退訂。不需要呼叫端配合，也就不會有人忘記。
 */

/** { element, off } —— off() 是 state.subscribe 回傳的解除函式 */
const bindings = new Set();

function sweep() {
    bindings.forEach((entry) => {
        if (!entry.element.isConnected) {
            entry.off();
            bindings.delete(entry);
        }
    });
}

function track(element, off) {
    bindings.add({ element: element, off: off });
}

/**
 * 解析 key 並檢查授權。
 * 'foo' → 該物件命名空間裡的 foo；'@foo' → 跨物件共用的 foo。
 *
 * @returns {{store: Object, key: string}|null} null 代表被拒絕（已經 warn 過）
 */
function resolve(element, rawKey, action) {
    const { ok, name } = permit(element, action);

    if (!ok) {
        return null;
    }

    return rawKey.charAt(0) === '@'
        ? { store: state, key: rawKey.slice(1) }
        : { store: state.scope(name), key: rawKey };
}

/** data-state-set="tab=detail" 的右半邊：能當 JSON 就當 JSON，不行就是字串 */
function literal(raw) {
    try {
        return JSON.parse(raw);
    } catch (error) {
        return raw;
    }
}

function readField(element) {
    if (element.type === 'checkbox') {
        return element.checked;
    }

    // 一組 radio 綁同一個 key：只有被選中的那顆代表目前的值
    if (element.type === 'radio') {
        return element.checked ? element.value : undefined;
    }

    if (element.multiple && element.selectedOptions) {
        return Array.from(element.selectedOptions).map((option) => option.value);
    }

    if (element.type === 'number' || element.type === 'range') {
        return element.value === '' ? null : Number(element.value);
    }

    return element.value;
}

function writeField(element, value) {
    if (element.type === 'checkbox') {
        element.checked = Boolean(value);
        return;
    }

    if (element.type === 'radio') {
        element.checked = element.value === String(value);
        return;
    }

    if (element.multiple && element.options) {
        const wanted = Array.isArray(value) ? value.map(String) : [];
        Array.from(element.options).forEach((option) => {
            option.selected = wanted.indexOf(option.value) !== -1;
        });
        return;
    }

    // null / undefined 寫進 value 會變成字串 'null'
    element.value = value === null || value === undefined ? '' : value;
}

/** 表單元素雙向：初值以 state 為準（有存過才蓋），之後兩邊互相跟 */
function bindField(element) {
    const bound = resolve(element, element.dataset.stateBind, 'state:write');

    if (!bound) {
        return;
    }

    const { store, key } = bound;

    // 一組 radio 只有選中的那顆算數，否則後面的空白 radio 會把前面寫的值清掉
    const seedable = element.type === 'radio'
        ? element.checked
        : (element.type === 'checkbox' || element.value !== '');

    if (store.has(key)) {
        writeField(element, store.get(key));
    } else if (seedable) {
        // HTML 寫死的預設值當成初始狀態，省掉「第一次讀是 undefined」的分支
        store.set(key, readField(element));
    }

    // text 用 input（打字即時），select / checkbox / radio 只有 change
    const eventName = (element.tagName === 'SELECT' || element.type === 'checkbox' || element.type === 'radio')
        ? 'change'
        : 'input';

    const onChange = () => store.set(key, readField(element));
    element.addEventListener(eventName, onChange);

    // 別人改了同一個 key 時跟上，但不要把使用者正在打的字覆蓋掉
    const off = store.subscribe(key, (value) => {
        if (document.activeElement !== element) {
            writeField(element, value);
        }
    });

    track(element, () => {
        element.removeEventListener(eventName, onChange);
        off();
    });
}

/** 單向：state → DOM。raw 支援 '!' 前綴反相 */
function bindOutput(element, raw, paint) {
    const negate = raw.charAt(0) === '!';
    const bound = resolve(element, negate ? raw.slice(1) : raw, 'state:read');

    if (!bound) {
        return;
    }

    const { store, key } = bound;
    const apply = (value) => paint(element, negate ? !value : value);

    apply(store.get(key));

    track(element, store.subscribe(key, apply));
}

/** 點擊寫入。走原生 click，不經過 CGEvent，所以沒有節流鎖 */
function bindAction(element, raw, compute) {
    const [name, value] = raw.split('=');
    const bound = resolve(element, name.trim(), 'state:write');

    if (!bound) {
        return;
    }

    const { store, key } = bound;

    const onClick = () => store.set(key, compute(store.get(key), value));
    element.addEventListener('click', onClick);

    track(element, () => element.removeEventListener('click', onClick));
}

const paintText = (element, value) => {
    element.textContent = value === null || value === undefined ? '' : String(value);
};

const paintShow = (element, value) => {
    element.hidden = !value;
};

/**
 * 掃一段 DOM 並完成綁定。root 可以是 document、一般節點，或 shadow root。
 *
 * @param {Document|Element|ShadowRoot} root
 */
export function bindState(root) {
    if (!root || !root.querySelectorAll) {
        return;
    }

    sweep();

    root.querySelectorAll('[data-state-bind]').forEach((el) => bindField(el));

    root.querySelectorAll('[data-state-text]').forEach(
        (el) => bindOutput(el, el.dataset.stateText, paintText)
    );

    root.querySelectorAll('[data-state-show]').forEach(
        (el) => bindOutput(el, el.dataset.stateShow, paintShow)
    );

    // data-state-class="advanced:is-open" —— 最後一個冒號後面是要切換的 class
    // （用 lastIndexOf 是因為 key 本身可能帶前綴，例如 @theme:dark）
    root.querySelectorAll('[data-state-class]').forEach((el) => {
        const raw = el.dataset.stateClass;
        const cut = raw.lastIndexOf(':');

        if (cut < 1) {
            console.warn('data-state-class 需要 "key:class" 格式', el);
            return;
        }

        const className = raw.slice(cut + 1);

        bindOutput(el, raw.slice(0, cut), (element, value) => {
            element.classList.toggle(className, Boolean(value));
        });
    });

    root.querySelectorAll('[data-state-set]').forEach(
        (el) => bindAction(el, el.dataset.stateSet, (current, value) => literal(value))
    );

    root.querySelectorAll('[data-state-toggle]').forEach(
        (el) => bindAction(el, el.dataset.stateToggle, (current) => !current)
    );
}

export default bindState;
