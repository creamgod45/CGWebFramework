import { report } from './debug.js';

/**
 * renderBlade 的客戶端狀態存放區 —— 只活在瀏覽器，永遠不會跟著請求送出去。
 *
 *   window.renderBlade.state.set('panel.tab', 'detail');
 *   window.renderBlade.state.get('panel.tab', 'summary');   // 'detail'
 *
 * 為什麼需要它：
 *   renderBlade 是把整段 HTML 換掉，被換掉的節點連同它身上的 JS 變數一起消失。
 *   片段自己記不住「使用者剛剛展開了哪一列」，重新渲染後全部歸零。
 *   把狀態放在片段外面（這裡），重新渲染後再讀回來，才接得上。
 *
 * 設計取捨：
 *   - 預設 sessionStorage：跟著分頁走，重新整理與 page 模式換頁都還在，
 *     關掉分頁就清掉。localStorage 會殘留到下次開瀏覽器，狀態這種東西
 *     留太久反而是 bug 來源；要跨分頁再自己呼叫 persist('local')。
 *   - 存取即測試：Safari 無痕、配額 0 的情況下 sessionStorage 物件存在
 *     但一寫就丟例外，所以初始化時先試寫一筆，失敗就退回記憶體驅動。
 *     退回後 API 完全一樣，只是重新整理會消失。
 *   - 值一律走 JSON。存不進去（circular、函式）就警告並不寫，
 *     不做部分寫入，避免讀回來是半殘的物件。
 *   - 只有這裡碰 storage。renderBlade() 組 FormData 時不讀這個模組，
 *     「僅存在客戶端」是靠沒有那條路徑保證的，不是靠約定。
 */

const PREFIX = 'cg:state:';

/** 記憶體驅動：storage 不能用時的退路，API 與 web 驅動一致 */
function memoryDriver() {
    const map = new Map();

    return {
        name: 'memory',
        get: (key) => (map.has(key) ? map.get(key) : null),
        set: (key, raw) => map.set(key, raw),
        remove: (key) => map.delete(key),
        keys: () => Array.from(map.keys()),
    };
}

/** sessionStorage / localStorage 驅動，建構時就試寫一筆確認真的能用 */
function webDriver(kind) {
    const store = kind === 'local' ? window.localStorage : window.sessionStorage;
    const probe = PREFIX + '__probe__';

    store.setItem(probe, '1');
    store.removeItem(probe);

    return {
        name: kind,
        get: (key) => store.getItem(key),
        set: (key, raw) => store.setItem(key, raw),
        remove: (key) => store.removeItem(key),
        keys: () => Object.keys(store),
    };
}

function pickDriver(kind) {
    if (kind === 'memory') {
        return memoryDriver();
    }

    try {
        return webDriver(kind);
    } catch (error) {
        console.warn('renderBlade.state：' + kind + 'Storage 不可用，改用記憶體', error);
        return memoryDriver();
    }
}

let driver = pickDriver('session');

/** key → Set<fn>，'*' 是全部異動都收 */
const listeners = new Map();

function keysOf(target) {
    return target.keys()
        .filter((key) => key.indexOf(PREFIX) === 0)
        .map((key) => key.slice(PREFIX.length));
}

function ownKeys() {
    return keysOf(driver);
}

function notify(key, value, previous) {
    [listeners.get(key), listeners.get('*')].forEach((set) => {
        if (!set) {
            return;
        }

        Array.from(set).forEach((fn) => {
            try {
                fn(value, key, previous);
            } catch (error) {
                // 一個訂閱者爆掉不該讓其他訂閱者收不到
                report(error, { scope: 'renderBlade.state', request: { key: key } });
            }
        });
    });

    // 片段裡的 inline script 不方便 import，改聽 DOM 事件
    document.dispatchEvent(new CustomEvent('cg:state', {
        detail: { key: key, value: value, previous: previous },
        bubbles: true,
    }));
}

function readRaw(key) {
    const raw = driver.get(PREFIX + key);

    if (raw === null || raw === undefined) {
        return undefined;
    }

    try {
        return JSON.parse(raw);
    } catch (error) {
        // 手動改壞或版本間格式不同：丟掉比回半個值安全
        driver.remove(PREFIX + key);
        return undefined;
    }
}

const state = {
    /** 目前的保存位置：'session' | 'local' | 'memory' */
    get driver() {
        return driver.name;
    },

    has(key) {
        return readRaw(key) !== undefined;
    },

    get(key, fallback) {
        const value = readRaw(key);
        return value === undefined ? fallback : value;
    },

    /** 寫入並通知訂閱者；存不進去時回傳 false，不丟例外中斷呼叫端 */
    set(key, value) {
        if (value === undefined) {
            return state.remove(key);
        }

        let raw;

        try {
            raw = JSON.stringify(value);
        } catch (error) {
            console.warn('renderBlade.state：' + key + ' 無法序列化，略過', error);
            return false;
        }

        const previous = readRaw(key);

        try {
            driver.set(PREFIX + key, raw);
        } catch (error) {
            // 多半是配額滿。降級到記憶體再寫一次，這一輪不掉資料，
            // 只是重新整理後不在了。
            console.warn('renderBlade.state：寫入失敗，降級為記憶體', error);
            driver = memoryDriver();
            driver.set(PREFIX + key, raw);
        }

        notify(key, value, previous);

        return true;
    },

    /** 物件淺層合併，省掉 get → 展開 → set 三步 */
    merge(key, patch) {
        const current = state.get(key);
        const base = (current && typeof current === 'object' && !Array.isArray(current)) ? current : {};

        return state.set(key, Object.assign({}, base, patch));
    },

    /** 用現值算新值：state.update('count', (n = 0) => n + 1) */
    update(key, updater) {
        return state.set(key, updater(state.get(key)));
    },

    remove(key) {
        const previous = readRaw(key);

        driver.remove(PREFIX + key);

        if (previous !== undefined) {
            notify(key, undefined, previous);
        }

        return true;
    },

    keys() {
        return ownKeys();
    },

    all() {
        const result = {};

        ownKeys().forEach((key) => {
            result[key] = readRaw(key);
        });

        return result;
    },

    /** 只清掉本模組的 key，同網域其他程式存的東西不動 */
    clear() {
        ownKeys().forEach((key) => state.remove(key));
    },

    /**
     * 訂閱單一 key，或用 '*' 收全部。回傳解除訂閱的函式：
     *   const off = state.subscribe('panel.tab', (value) => paint(value));
     */
    subscribe(key, fn) {
        if (!listeners.has(key)) {
            listeners.set(key, new Set());
        }

        listeners.get(key).add(fn);

        return () => {
            const set = listeners.get(key);

            if (!set) {
                return;
            }

            set.delete(fn);

            if (!set.size) {
                listeners.delete(key);
            }
        };
    },

    /**
     * 命名空間版本，讓片段各管各的，不用自己拼 key：
     *   const s = window.renderBlade.state.scope('#customer-panel');
     *   s.set('tab', 'detail');            // 實際存成 '#customer-panel:tab'
     */
    scope(name) {
        const head = name + ':';
        const at = (key) => head + key;
        const mine = () => ownKeys().filter((key) => key.indexOf(head) === 0);

        return {
            get driver() {
                return driver.name;
            },
            has: (key) => state.has(at(key)),
            get: (key, fallback) => state.get(at(key), fallback),
            set: (key, value) => state.set(at(key), value),
            merge: (key, patch) => state.merge(at(key), patch),
            update: (key, updater) => state.update(at(key), updater),
            remove: (key) => state.remove(at(key)),
            keys: () => mine().map((key) => key.slice(head.length)),
            all: () => {
                const result = {};

                mine().forEach((key) => {
                    result[key.slice(head.length)] = readRaw(key);
                });

                return result;
            },
            clear: () => mine().forEach((key) => state.remove(key)),
            subscribe: (key, fn) => (key === '*'
                ? state.subscribe('*', (value, full, previous) => {
                    if (full.indexOf(head) === 0) {
                        fn(value, full.slice(head.length), previous);
                    }
                })
                : state.subscribe(at(key), fn)),
            scope: (child) => state.scope(at(child)),
        };
    },

    /**
     * 換保存位置並把現有資料搬過去：
     *   'session'（預設，跟著分頁）｜'local'（跨分頁、關掉瀏覽器還在）｜'memory'
     */
    persist(kind) {
        const snapshot = state.all();
        const old = driver;
        const next = pickDriver(kind);

        if (next === old || next.name === old.name) {
            return driver.name;
        }

        driver = next;

        Object.entries(snapshot).forEach(([key, value]) => {
            try {
                driver.set(PREFIX + key, JSON.stringify(value));
            } catch (error) {
                console.warn('renderBlade.state：搬移 ' + key + ' 失敗', error);
            }
        });

        keysOf(old).forEach((key) => old.remove(PREFIX + key));

        return driver.name;
    },
};

// localStorage 模式下另一個分頁改了值，這裡也要跟上；sessionStorage 不會觸發此事件
window.addEventListener('storage', (event) => {
    if (driver.name !== 'local' || !event.key || event.key.indexOf(PREFIX) !== 0) {
        return;
    }

    const parse = (raw) => {
        try {
            return raw === null ? undefined : JSON.parse(raw);
        } catch (error) {
            return undefined;
        }
    };

    notify(event.key.slice(PREFIX.length), parse(event.newValue), parse(event.oldValue));
});

// 片段裡的 inline script 用得到，跟 window.cgReport / cgRenderRoot 同一套慣例
window.cgState = state;

export default state;
