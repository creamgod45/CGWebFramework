// 套件的瀏覽器端程式直接從 vendor 載入（與 Filament 的作法相同），
// 套件引用的 npm 相依（chart.js、amCharts…）裝在專案根目錄的 node_modules。
//
// runtime.js = 元件 + renderBlade + Linker；只要元件的話可以改 import components.js。
import { boot } from '../../vendor/cg/component-framework/resources/js/runtime.js';

// 專案自己的 Linker 動作（php artisan make:linker-action 會寫進這個檔案）
import './linker/actions.js';

// 歡迎頁的動態效果；刪掉歡迎頁時一起移除這行
import './welcome.js';

window.addEventListener('DOMContentLoaded', () => boot(document));
