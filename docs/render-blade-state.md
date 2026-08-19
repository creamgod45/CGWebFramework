# render-blade 物件與客戶端狀態

`renderBlade()` 與狀態存放區**都不掛 `window`**。bundle 內部的模組直接 `import`；頁面只剩宣告式屬性一條路，而且要先被授權。

四條規格：

1. **不出瀏覽器** —— 狀態不會併進 render-blade 請求，伺服器看不到也收不到。
2. **每個分頁獨立** —— 純記憶體，沒有 storage、沒有 `storage` 事件、沒有 BroadcastChannel。
3. **重新整理就丟** —— 明確掛在 `pagehide` 與 bfcache 還原上。
4. **預設不給權** —— 沒有 `@renderObject` 包住的觸發屬性一律拒絕，並在 console 說明原因。

相關檔案：[`renderObject.js`](../resources/js/renderObject.js)（授權）、[`state.js`](../resources/js/state.js)（存放）、[`stateBind.js`](../resources/js/stateBind.js)（綁定）、[`renderBlade.js`](../resources/js/renderBlade.js)（渲染）、[`RenderAttributes.php`](../app/Support/RenderAttributes.php)（屬性產生器）。

## 授權：`@renderObject`

```blade
<section @renderObject('customerPanel', ['render', 'state:read', 'state:write'])>
    <button @renderBlade(CustomerController::class, 'components', [], '#customer-panel')>重新載入</button>
    <input data-state-bind="keyword">
</section>
```

產出兩個屬性：

```html
<section data-render-blade-object="customerPanel"
         data-render-allow="render state:read state:write">
```

| 動作 | 管到什麼 |
| --- | --- |
| `render` | `data-cg-event="renderBlade"`（`@renderBlade`）、`data-render-auto`（`@renderAuto`） |
| `state:read` | `data-state-text`、`data-state-show`、`data-state-class` |
| `state:write` | `data-state-bind`、`data-state-set`、`data-state-toggle` |

規則：

- 觸發元素要嘛自己帶 `data-render-blade-object`，要嘛在帶著它的祖先裡面。找不到 → 拒絕。
- 動作沒列在 `data-render-allow` → 拒絕。
- **巢狀不繼承**：最近的祖先說了算。內層物件想要什麼就自己寫，外層開了 `state:write` 不會滲進去。
- 拒絕 = 不執行 + `console.warn` 說明是哪個動作、哪個物件、允許清單有什麼。不丟例外，漏一個屬性不會讓整頁掛掉。
- `isolated` 模式的片段在 shadow root 裡，往上找會跨過 shadow 邊界從 host 繼續找。
- 動作名稱打錯字，`@renderObject` 在伺服器端就丟 `InvalidArgumentException`；直接手寫屬性則在 console 警告。

物件名稱同時是**狀態的命名空間**，所以同一個片段渲染在兩個物件裡不會互相蓋。

## 綁到 HTML（`data-state-*`）

這是頁面唯一碰得到狀態的入口。掃描時機跟 `CGEvent.bind()` 一樣：頁面 boot 一次，`renderBlade` 每次插入內容再一次。

| 屬性 | 作用 | 需要 |
| --- | --- | --- |
| `data-state-bind="key"` | 表單雙向（text / textarea / checkbox / radio / select / multi-select / number） | `state:write` |
| `data-state-text="key"` | 值 → `textContent` | `state:read` |
| `data-state-show="key"` | 真值才顯示（切 `hidden`）；`!key` 反相 | `state:read` |
| `data-state-class="key:cls"` | 真值就加 `cls`；`!key:cls` 反相 | `state:read` |
| `data-state-set="key=value"` | 點擊寫入，值能當 JSON 就當 JSON | `state:write` |
| `data-state-toggle="key"` | 點擊反轉布林 | `state:write` |

key 落在最近那個物件的名稱底下；要跨物件共用就加 `@`：`data-state-text="@theme"`（一樣要有該物件的 `state:read`）。

完整例子 —— 篩選列的狀態全部宣告在 HTML，重新渲染後自動接回去：

```blade
<div id="customer-panel" @renderObject('customerPanel', ['render', 'state:read', 'state:write'])>
    <input type="search" data-state-bind="keyword" placeholder="搜尋">

    <button type="button" data-state-toggle="advanced">進階</button>

    <div data-state-show="advanced">
        <select data-state-bind="sort">
            <option value="id">編號</option>
            <option value="name">姓名</option>
        </select>
        <label><input type="checkbox" data-state-bind="onlyActive"> 只看啟用中</label>
    </div>

    <nav>
        <button type="button" data-state-set="tab=list"
                data-state-class="tab:is-current">清單</button>
        <button type="button" data-state-set="tab=chart"
                data-state-class="tab:is-current">圖表</button>
    </nav>

    <p>目前關鍵字：<span data-state-text="keyword"></span></p>
</div>
```

細節：

- **初值**：state 有存過就以 state 為準；沒存過則把 HTML 寫死的 value / checked 收進 state。第一次渲染不用特別處理預設值。
- **不搶輸入**：別處改了同一個 key，只有在該欄位沒有 focus 時才覆蓋。
- **自動退訂**：每次綁定前掃一遍註冊表，把已經離開 DOM（`isConnected === false`）的訂閱退掉。片段被換掉不會留下對死節點寫字的 listener。
- **靜態頁面**：boot 時已經對 `document` 跑過一次。
- **`data-state-set` 走原生 `click`**，不經過 CGEvent，所以沒有節流鎖。要節流的動作寫成 CGEvent。

## 片段裡的 inline script

拿得到的只有 `window.cgRenderRoot`（自己那段 DOM，`isolated` 模式下 `document` 查不到節點，只能靠它），而且只在 script 執行期間有值。

碰不到 `renderBlade`，碰不到狀態。片段要記東西就用 `data-state-*`，要觸發渲染就用 `@renderBlade` / `@renderAuto`。需要跑邏輯的互動寫成 CGEvent（`resources/js/Events/`），那是 bundle 內部的程式碼。

`cg:rendered` 事件的 `detail` 只有伺服器回傳值與 `root` 節點 —— 不帶狀態物件，因為那個事件誰都聽得到。

## 生命週期

| 情境 | 狀態 |
| --- | --- |
| `components` / `isolated` / `toast` 重新渲染 | **在** |
| `page` 模式換頁（[navigate.js](../resources/js/navigate.js) 換掉 body，document 沒換） | **在** |
| 重新整理、F5 | **丟** |
| 關分頁、整頁導頁 | **丟** |
| 上一頁 / 下一頁（`popstate` 會 `reload`；bfcache 還原也視同新載入） | **丟** |
| 另一個分頁 | **看不到**（不同的記憶體） |

為什麼不用 sessionStorage：寫進去就會撐過重新整理，而這裡要的正是重整即丟。附帶三個好處 —— DevTools 的 Storage 乾淨、同一台電腦換帳號不會殘留、跨分頁天然隔離。

## 與伺服器的分界

後端完全不知道這裡存了什麼，也不該知道。分界只有一條：

**狀態不會自動送出。要讓伺服器知道，就自己挑必要的值放進 `params`，然後由伺服器重驗。**

```blade
<button @renderBlade(CustomerController::class, 'components', ['page' => 2, 'sort' => 'id'], '#customer-panel')>
    第 2 頁
</button>
```

送過去的 `params` 一律當使用者輸入處理，伺服器端關卡（[`RenderBladeRequest`](../app/Http/Requests/RenderBladeRequest.php)）：

- `params.*` 只收純量字串、上限 2048 字元 —— 巢狀結構灌不進來
- `name` 過 `ViewControllerCallableRule` 白名單 —— 前端指定哪個 controller 不算數
- `key` 過 `ValidatorRenderBladeCSRF`，一次性 token
- 業務規則（這個使用者能不能看第 2 頁）由被呼叫的 controller 自己驗

所以「使用者改了 state」的最壞結果是送出一組不合法的 `params`，然後被 422 或 controller 擋掉 —— 跟直接用 curl 亂送同一條路徑，沒有多開任何面。

`@renderObject` 是**開發期的邊界**，不是資安機制：使用者當然可以自己加屬性。它的價值在於「看模板就知道這塊區域被允許做什麼」，以及擋掉手滑（複製貼上一顆按鈕到不該生效的地方）。真正的把關永遠在伺服器。

## 內部 API（bundle 內才拿得到）

`resources/js/Events/` 底下的事件、`navigate.js`、`notify.js` 這類模組直接 import：

```js
import { renderBlade } from '../renderBlade.js';
import state from '../state.js';

const s = state.scope('customerPanel');
s.set('tab', 'detail');
```

`state` 的方法：`get / set / has / merge / update / remove / keys / all / clear / discard / subscribe / scope`。值走 JSON 深拷貝，函式與循環參照會 `console.warn` 並略過，`Date` 讀回來是字串。`subscribe()` 回傳的 `off()` 要自己收 —— 只有 `data-state-*` 那條路是自動退訂的。

## 實測

`/render-demo`：

- demo 區被 `@renderObject('renderDemo', …)` 包住，四種 method 都按得動。
- 頁尾那顆按鈕故意放在物件外面，按了什麼都不會發生，console 說明被拒絕的原因。
- 片段裡的草稿欄位與「切換進階」完全沒有 JS：打字後再渲染一次，值還在；重新整理歸零；另開分頁互不相干。
