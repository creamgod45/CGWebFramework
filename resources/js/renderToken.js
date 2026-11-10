import { endpoint } from './endpoints.js';
/**
 * 上一頁 / 下一頁時換一個新的 render-blade token。
 *
 * <meta name="render-token"> 是一次性的。按「上一頁」回到一個頁面時，
 * 瀏覽器拿到的有兩種：
 *
 *   1. HTTP cache 裡的舊 HTML（沒進 bfcache 的情況）
 *      meta 裡是第一次載入那個 token，早就被 @renderAuto 用掉了。
 *      DOMContentLoaded 照常觸發，renderBladeAuto 帶著它出門 → 422
 *      「render token 無效或已使用」。
 *
 *   2. bfcache 整個搬回來（pageshow 且 persisted）
 *      meta 是最後一次回應給的新 token，但離開期間其他分頁 / 頁面
 *      可能已經把它擠出池子（RenderBladeController::POOL 只留 16 個），
 *      下一次點擊才會失敗。
 *
 * 兩種都在「還原的當下」向 /render-blade/token 換一個新的，再讓
 * renderBladeAuto 出門。一般載入與重新整理拿到的本來就是新 token，不多打一趟。
 *
 * 只放 token，不碰 renderBlade 本身：失敗時 renderBlade 照舊回報並在
 * 容器留錯誤卡，使用者看到的訊息跟以前一樣是「請重新載入頁面」。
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

let pending = null;

/** 這份 document 是不是經由上一頁 / 下一頁載入的 */
export function isHistoryNavigation() {
    const entry = typeof performance !== 'undefined' && performance.getEntriesByType
        ? performance.getEntriesByType('navigation')[0]
        : null;

    if (entry) {
        return entry.type === 'back_forward';
    }

    // 舊版 Navigation Timing：TYPE_BACK_FORWARD = 2
    return typeof performance !== 'undefined' && performance.navigation?.type === 2;
}

/**
 * 換一個新 token 寫回 meta。同一時間只會有一趟在路上，重複呼叫拿同一個 Promise。
 *
 * 一律 resolve（true = 換到了）：換不到就讓後面的請求照舊帶舊的，
 * 由 renderBlade 既有的錯誤處理接手，不在這裡多一種失敗路徑。
 */
export function refreshRenderToken() {
    if (pending) {
        return pending;
    }

    let url;

    try {
        url = endpoint('renderToken');
    } catch (error) {
        // 設定缺失：明確報錯，不回退到舊的固定網址
        console.warn('renderToken：', error.message);

        return Promise.resolve(false);
    }

    pending = fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        cache: 'no-store',
        headers: {
            'X-CSRF-TOKEN': meta('csrf-token'),
            'X-Requested-With': 'XMLHttpRequest',
            Accept: 'application/json',
        },
    })
        .then((response) => {
            if (!response.ok) {
                throw new Error('render token refresh HTTP ' + response.status);
            }

            return response.json();
        })
        .then((payload) => {
            if (!payload || !payload.key) {
                return false;
            }

            setMeta('render-token', payload.key);

            return true;
        })
        .catch((error) => {
            console.warn('renderToken：無法換到新的 render token，沿用頁面上的', error);

            return false;
        })
        .finally(() => {
            pending = null;
        });

    return pending;
}

/** 頁面載入時用：歷史導覽先換 token，其餘直接放行 */
export function renderTokenReady() {
    return isHistoryNavigation() ? refreshRenderToken() : Promise.resolve(true);
}

// bfcache 還原：DOMContentLoaded 不會再觸發，要自己聽
window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
        refreshRenderToken();
    }
});
