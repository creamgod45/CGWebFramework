/**
 * Table 展開列。
 *
 * 伺服器輸出的切換鈕是真實的 #anchor：沒有 JavaScript 時靠 CSS :target 展開
 * 單一列；這裡接手後改成可同時展開多列的切換，並維護 aria-expanded。
 */
const wired = new WeakSet();

function toggle(button, open) {
    const target = document.getElementById(button.getAttribute('aria-controls'));

    if (!target) {
        return;
    }

    const next = open ?? button.getAttribute('aria-expanded') !== 'true';
    button.setAttribute('aria-expanded', next ? 'true' : 'false');
    target.classList.toggle('is-open', next);

    // :target 會蓋過收合，關閉時把 hash 拿掉。
    if (!next && window.location.hash === `#${target.id}`) {
        window.history.replaceState(window.history.state, '', window.location.pathname + window.location.search);
    }
}

function wire(button) {
    if (wired.has(button)) {
        return;
    }

    button.addEventListener('click', (event) => {
        event.preventDefault();
        toggle(button);
    });
    button.addEventListener('keydown', (event) => {
        // role="button" 的 <a> 原生只回應 Enter；補上 Space。
        if (event.key === ' ') {
            event.preventDefault();
            toggle(button);
        }
    });

    // 從 #detail-id 進站（無 JS 時的展開狀態）時同步 aria-expanded。
    if (window.location.hash !== '' && window.location.hash === button.getAttribute('href')) {
        toggle(button, true);
    }

    wired.add(button);
}

export function bindTables(root) {
    if (!root || !root.querySelectorAll) {
        return;
    }

    root.querySelectorAll('[data-component="table"] [data-table-detail-toggle]').forEach(wire);
}

document.addEventListener('cg:rendered', (event) => bindTables(event.detail.root));

export default bindTables;
