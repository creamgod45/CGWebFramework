// 元件的瀏覽器端程式直接從 vendor 裡的套件載入（與 Filament 的作法相同），
// 套件引用的 npm 相依（chart.js、amCharts…）裝在專案根目錄的 node_modules。
import { bindComponents, bindState } from '../../vendor/cg/component-framework/resources/js/components.js';

// 歡迎頁的動態效果；刪掉歡迎頁時一起移除這行
import './welcome.js';

window.addEventListener('DOMContentLoaded', () => {
    // 先綁 data-state-*，依賴本地狀態的元件第一次掛載就能讀到初值
    bindState(document);
    bindComponents(document);
});
