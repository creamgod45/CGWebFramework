/**
 * 專案自己的 Linker 動作：伺服器回應裡的 { fn: 'ui.spinner', args: {...} } 會查到這裡。
 *
 * 內建動作（dom.*、form.*、state.*、render.*、ui.toast、ui.confirm）在套件的
 * vendor/cg/component-framework/resources/js/linker/actions.js。
 * 參數規格在 app/Providers/LinkerServiceProvider.php，兩邊一對一。
 */
// within(context, selector)：選擇器限制在該 Linker 掛載點內，產生器的樣板會用到
import { registerLinkerAction as register, within } from '../../../vendor/cg/component-framework/resources/js/runtime.js';

/*
 * 新的動作插在下面那一行上面。標記不要刪 —— php artisan make:linker-action 靠它定位。
 */

// make:linker-action
