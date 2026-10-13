// 錯誤回報層要最先載入：後面每一支都可能用到 window.cgReport
import './debug.js';

// 載入指示條：註冊 window.cgProgress
import './progress.js';

import CGEvent from './Events/Event.js';

// 註冊事件：每新增一個事件就 import 一次
import './Events/login.js';
import './Events/register.js';
import './Events/selectLanguage.js';
import './Events/mask.js';
import './Events/customer.js';
import './Events/file.js';
import './Events/menu.js';
import './Events/calculator.js';
import './Events/note.js';
import './Events/issueAdmin.js';

// renderBlade：註冊 renderBlade 事件。函式本身不掛 window，
// 需要的模組自己 import，頁面只能靠 data-render-blade-object 授權的屬性觸發
import { renderBladeAuto, bindState } from './renderBlade.js';

// 上一頁 / 下一頁還原的頁面手上是用過的 render token，先換新的
import { renderTokenReady } from './renderToken.js';

// linker：$linker 通訊層。自行掃描 [data-linker-call] 並聽 cg:rendered，
// 不掛 window，也不含任何業務邏輯
import './linker.js';

// FileDrop 上傳元件：自行掃描 [data-filedrop]，不掛 window
import './FileDrop/index.js';

// 彈出視窗（中心／左抽屜／右抽屜）：開關是純客戶端狀態，不發請求。
// 自行聽 cg:rendered 重掃，同樣不掛 window
import { bindComponents } from './components.js';

// notify helper：註冊 window.notify（toast / callout）
// 必須排在 renderBlade 之後，遠端渲染模式會用到 renderBlade
import './notify.js';

window.addEventListener('DOMContentLoaded', () => {
    // 實例化並 init() 所有已註冊事件，之後 window.fireEvent() 直接取用
    CGEvent.boot();

    // 綁定 [data-cg-event]；動態插入的 HTML 由 renderBlade 自己再呼叫一次
    CGEvent.bind(document);

    // 綁定 [data-state-*]；同樣地，片段那一份由 renderBlade 負責
    bindState(document);

    // 元件套件的公開 entrypoint；內含 Modal、Tabs、進階欄位與媒體互動。
    // 排在 bindState 後，依賴本地狀態的元件第一次掛載就能讀到初值。
    bindComponents(document);

    // 渲染 [data-render-auto] 容器。上一頁回來的話要等新 token 到手，
    // 否則會帶著第一次載入時就用掉的那個出門
    renderTokenReady().then(() => renderBladeAuto(document));
});
