# 規格書

精確定義。要先理解概念請看 [README.md](README.md)。

本文描述的是**目前程式碼的實際行為**，不是理想行為。做不到的地方列在 [已知缺口](#已知缺口)。

---

## 1. 元件與檔案

| 元件 | 檔案 | 對外提供 |
|---|---|---|
| 授權 | [renderObject.js](../../resources/js/renderObject.js) | `ACTIONS`、`objectOf(el)`、`permit(el, action)` |
| 狀態 | [state.js](../../resources/js/state.js) | `default` 匯出（單例） |
| 綁定 | [stateBind.js](../../resources/js/stateBind.js) | `bindState(root)` |
| 渲染 | [renderBlade.js](../../resources/js/renderBlade.js) | `renderBlade(opts)`、`renderBladeAuto(root)`、`bindState` |
| 屬性產生器 | [RenderAttributes.php](../../app/Support/RenderAttributes.php) | `object()`、`render()`、`auto()`、`inline()`、`on()` |

**沒有任何一個掛在 `window` 上。** 頁面能碰到的只有 HTML 屬性。

---

## 2. 授權

### 2.1 屬性語法

```
data-render-blade-object = <名稱>          必填，非空字串
data-render-allow        = <動作>[ <動作>]* 空白或逗號分隔，可省略（= 全部拒絕）
```

`<動作>` ∈ `render` | `state:read` | `state:write`

Blade 產生器：

```blade
@renderObject('customerPanel', ['render', 'state:read', 'state:write'])
```

名稱為空字串 → PHP 端丟 `InvalidArgumentException`。動作不在清單 → 同樣丟例外（伺服器端就擋掉打錯字）。

### 2.2 解析演算法

```mermaid
flowchart TD
    A["permit(element, action)"] --> B["從 element 往上 closest<br/>'[data-render-blade-object]'"]
    B -->|找到| E{名稱非空？}
    B -->|沒找到| C{"目前的 root 是<br/>ShadowRoot？"}
    C -->|是| D["跳到 root.host<br/>從那裡繼續往上找"]
    D --> B
    C -->|否，已到 document| F["拒絕：不在任何物件裡<br/>console.warn"]
    E -->|否| G["拒絕：物件需要名稱<br/>console.warn"]
    E -->|是| H{"action 在<br/>data-render-allow 裡？"}
    H -->|否| I["拒絕：動作未授權<br/>console.warn（印出實際清單）"]
    H -->|是| J["通過<br/>回傳 { ok: true, name, host }"]

    style F fill:#b91c1c,color:#fff
    style G fill:#b91c1c,color:#fff
    style I fill:#b91c1c,color:#fff
    style J fill:#15803d,color:#fff
```

要點：

- **最近的祖先說了算，不繼承。** 內層物件沒寫 `state:write`，就算外層有也一樣拒絕。
- **跨 shadow root。** `isolated` 模式的片段在 shadow DOM 裡，`closest()` 會停在邊界，所以碰到 `ShadowRoot` 就跳到 `host` 繼續。
- **拒絕不丟例外。** 一律 `console.warn` + 該動作不執行。漏一個屬性不會讓整頁掛掉。
- 允許清單裡有不認得的字串 → 額外警告一次，其餘照常。

### 2.3 權限矩陣

| 觸發 | 需要 | 檢查點 |
|---|---|---|
| `data-cg-event="renderBlade"` | `render` | [renderBlade.js](../../resources/js/renderBlade.js) 的 `RenderBladeEvent.handle` |
| `data-render-auto` | `render` | `renderBladeAuto()` |
| `data-state-text` / `-show` / `-class` | `state:read` | `bindOutput()` |
| `data-state-bind` | `state:write` | `bindField()`（雙向，但拿得到寫就一定讀得到） |
| `data-state-set` / `-toggle` | `state:write` | `bindAction()` |
| 自訂 CGEvent 讀寫狀態 | 由該事件自己決定要不要查 | 慣例：查。見 [Events/calculator.js](../../resources/js/Events/calculator.js) 的 `store()` |

模組直接 `import state` 不會被檢查 —— bundle 內部的程式碼本來就是受信任的。查 `permit()` 是為了讓「模板是真相」這句話成立。

---

## 3. 狀態存放區

### 3.1 儲存模型

- 單一 `Map<string, string>`，值是 `JSON.stringify` 過的字串。
- **純記憶體。** 不碰 `sessionStorage` / `localStorage`。
- key 的實際形式：`<物件名稱>:<key>`；`@` 前綴的 key 直接使用去掉 `@` 之後的字串。

### 3.2 API

`s` 代表 `state` 或 `state.scope(name)` —— 兩者介面相同。

| 方法 | 回傳 | 會通知訂閱者 | 備註 |
|---|---|---|---|
| `s.get(key, fallback)` | 值或 `fallback` | — | 回的是**深拷貝**，改它不影響 store |
| `s.has(key)` | boolean | — | |
| `s.set(key, value)` | boolean | ✅ | `value === undefined` 等同 `remove`；序列化失敗回 `false` 並 warn |
| `s.merge(key, patch)` | boolean | ✅ | 淺層合併；現值不是物件就當空物件 |
| `s.update(key, fn)` | boolean | ✅ | `fn(現值)` 的回傳值寫回去 |
| `s.remove(key)` | `true` | ✅（值原本存在才通知） | |
| `s.keys()` | string[] | — | scope 版只回自己命名空間的，且去掉前綴 |
| `s.all()` | object | — | 同上 |
| `s.clear()` | — | ✅（逐一） | scope 版只清自己的 |
| `s.discard()` | — | ❌ | 整份丟棄不通知。頁面要離開時內部呼叫 |
| `s.subscribe(key, fn)` | `off()` | — | `key` 用 `'*'` 收全部異動 |
| `s.scope(name)` | 同介面的門面 | — | 可再巢狀 |
| `s.driver` | `'memory'` | — | 只給除錯訊息用 |

`subscribe` 的回呼簽章：`fn(value, key, previous)`。scope 版的 `key` 已去掉前綴。

### 3.3 值的規則

| 情況 | 行為 |
|---|---|
| 物件、陣列、字串、數字、布林、`null` | 正常存取 |
| `undefined` | 等同刪除 |
| 函式、`Map`、`Set`、循環參照 | `console.warn` 並**不寫入**，`set` 回 `false` |
| `Date` | 存得進去，讀回來是 ISO 字串 |
| 取回後就地修改（`s.get('o').x = 1`） | **不會**進 store，也不會通知 |

### 3.4 寫入與通知流程

```mermaid
flowchart TD
    A["s.set(key, value)"] --> B{value === undefined？}
    B -->|是| R["走 remove()"]
    B -->|否| C["JSON.stringify(value)"]
    C -->|丟例外| W["console.warn<br/>回傳 false"]
    C -->|成功| D["讀出舊值 previous"]
    D --> E["寫進 Map"]
    E --> F["notify(key, value, previous)"]
    F --> G["subscribe(key) 的每個 fn"]
    F --> H["subscribe('*') 的每個 fn"]
    F --> I["document 上派 cg:state 事件"]
    G --> J["綁定層改 DOM"]
    H --> J

    style W fill:#b91c1c,color:#fff
```

- **同步執行，不 batch。** 一次 `set` = 一輪重畫。
- **沒有相等性檢查。** 寫入相同的值一樣通知、一樣重畫。訂閱者若寫回同一個 key 會無窮迴圈。
- 某個訂閱者丟例外 → 走 `debug.js` 的 `report()`，其他訂閱者照常收到。

### 3.5 生命週期

| 事件 | 行為 |
|---|---|
| `pagehide` | `discard()` —— 重新整理、關分頁、整頁導頁都走這裡 |
| `pageshow` 且 `event.persisted` | `discard()` —— bfcache 還原會把整個 JS heap 搬回來，視同新載入 |
| `page` 模式換頁 | **不受影響**（`document` 沒換） |

---

## 4. 綁定

### 4.1 屬性規格

| 屬性 | 值格式 | 權限 | 方向 | 監聽的 DOM 事件 |
|---|---|---|---|---|
| `data-state-bind` | `key` | `state:write` | 雙向 | `input`（text/textarea）、`change`（select/checkbox/radio） |
| `data-state-text` | `[!]key` | `state:read` | 狀態 → `textContent` | — |
| `data-state-show` | `[!]key` | `state:read` | 狀態 → `hidden` | — |
| `data-state-class` | `[!]key:className` | `state:read` | 狀態 → `classList.toggle` | — |
| `data-state-is` | `key<運算子>值` | `state:read` | 比較結果 → `hidden` | — |
| `data-state-is-class` | `key<運算子>值:className[; …]` | `state:read` | 比較結果 → `classList.toggle` | — |
| `data-state-set` | `key=值` | `state:write` | DOM → 狀態 | `click` |
| `data-state-toggle` | `key` | `state:write` | DOM → 狀態 | `click` |
| `data-state-init` | `k=v[ k=v]*` 或 JSON 物件 | `state:write` | 一次性寫入 | — |

- `!` 前綴：把值取反之後再套用（只有輸出型的三個支援）。
- `@` 前綴：跳出命名空間走全域 key。可與 `!` 併用：`!@theme`。
- `data-state-class` 用**最後一個冒號**切開 key 與 class 名（所以 `@theme:dark:is-on` 的 key 是 `@theme:dark`）。格式不對 → warn 並略過。
- `data-state-set` 的值先試 `JSON.parse`：`1` → 數字、`true` → 布林、`"x"` → 字串 `x`、`list` → 字串 `list`。
- `data-state-is` / `data-state-is-class` 的運算子只有六個：`=`、`!=`、`>`、`>=`、`<`、`<=`。右邊是**字面值**，不能是另一個 key。比較規則：`=` / `!=` 先比 `===`，不成立再比 `String()`（`2` 與 `"2"` 相等）；大小比較兩邊都轉得成數字就比數字，否則比字串。
- `data-state-is-class` 用**分號**分隔多條規則（一個元素只能有一個同名屬性，但步驟卡片同時要 `is-current` 與 `is-done`）。每條規則各自用**最後一個冒號**切開比較式與 class 名。
- 屬性裡**沒有算術運算式**。可以比較，不能運算：沒有 `a+b`、沒有 `step=max-1`、沒有字串插值 —— 要算東西寫成 CGEvent 或讓伺服器回值。

### 4.1.1 `data-state-init`

```blade
<section @renderObject('calcA', ['state:read', 'state:write'])
         data-state-init="display=0 memory=0 showTape=false">

<section @renderObject('calcB', [...])
         data-state-init='{"display": 0, "memory": 0}'>
```

| 規則 | 說明 |
|---|---|
| 寫入時機 | `bindState()` 掃描的**最前面**，早於所有顯示型綁定 |
| 覆蓋策略 | **只在 key 不存在時寫入**。重新渲染不會蓋掉使用者已經操作出來的值 |
| `k=v` 形式 | 空白或逗號分隔多組；值走 `JSON.parse` fallback 字串；**值不能含空白** |
| 省略 `=` | `data-state-init="ready"` 等同 `ready=true` |
| JSON 形式 | 第一個字元是 `{` 就整串 `JSON.parse`。值可以含空白、可以是陣列或物件 |
| 格式錯誤 | JSON parse 失敗 → `console.warn`，整個屬性略過 |
| 權限 | 要 `state:write` |
| 位置 | 任何元素都可以，慣例寫在物件容器上，一次宣告完這塊 UI 的初值 |

### 4.2 `data-state-bind` 的型別對應

| 元素 | 讀出來的型別 | 寫回去的方式 |
|---|---|---|
| `type="checkbox"` | boolean | `checked = Boolean(值)` |
| `type="radio"` | 選中那顆的 `value` | `checked = (value === String(值))` |
| `type="number"` / `range"` | number（空字串 → `null`） | `value = 值` |
| `<select multiple>` | string[] | 逐一比對 `option.value` |
| 其他 | string | `value = 值`（`null`/`undefined` → 空字串） |

一組 radio 綁同一個 key 即可。

### 4.3 掃描流程

```mermaid
flowchart TD
    A["bindState(root)"] --> B["sweep()：把 isConnected === false<br/>的訂閱全部退掉，並鬆開 slot"]
    B --> N["data-state-init：<br/>把還不存在的 key 寫進去"]
    N --> C["querySelectorAll 其餘六種屬性"]
    C --> S{"這個元素的<br/>這個 slot 綁過了？"}
    S -->|是| X
    S -->|否| D{"permit() 通過？"}
    D -->|否| X["略過（已 warn）"]
    D -->|是| E{"是輸出型<br/>(text/show/class)？"}
    E -->|是| F["立刻用現值畫一次"]
    F --> G["subscribe(key) 並記進註冊表"]
    E -->|否| H{"是欄位<br/>(bind)？"}
    H -->|是| I{"state 已有這個 key？"}
    I -->|有| J["把 state 的值寫進欄位"]
    I -->|沒有| K{"欄位有預設值？<br/>(checkbox 一律算有)"}
    K -->|有| L["把欄位的值收進 state"]
    K -->|沒有| M["什麼都不做"]
    J --> N["掛 input/change → 寫回 state<br/>掛 subscribe → 值變了寫回欄位<br/>（該欄位有 focus 時跳過）"]
    L --> N
    M --> N
    H -->|否，是動作型| O["掛 click → 寫 state"]

    style X fill:#71717a,color:#fff
```

呼叫時機：

| 何時 | 呼叫者 | root 是什麼 |
|---|---|---|
| 頁面 boot | [app.js](../../resources/js/app.js) | `document` |
| 每次片段插入後 | `activate()` in renderBlade.js | 插入點（元素或 shadow root） |

順序固定為：跑 inline `<script>` → `CGEvent.bind()` → `bindState()` → `renderBladeAuto()`。

### 4.4 初始化的優先序

對**欄位**（`data-state-bind`）：

```
state 有值  >  HTML 的 value/checked  >  不動
```

```
data-state-init  >  state 已有的值  >  HTML 的 value/checked  >  不動
```

（`data-state-init` 排最前面只是因為它先跑；它本身遇到已有的 key 會讓步。）

對**輸出型**（`text` / `show` / `class`）：綁定當下用 `state.get(key)` 畫一次。

- key **沒有值**時，`data-state-text` 退回綁定當下元素裡的文字（模板寫的初值），不會清成空白。值後來被 `remove()` 也退回同一份。
- `data-state-show` / `-class`：`undefined` 與 `false` 同樣視為假 —— 沒設定過就是還不該出現。

### 4.5 重複綁定保護

每個元素用 `WeakMap<Element, Set<slot>>` 記住已經綁過哪些 slot（`init` / `bind` / `text` / `show` / `class` / `set` / `toggle`）。同一個 slot 掃到第二次直接略過。

- 用 slot 而不是單一旗標：一個元素可以同時有 `data-state-text` 與 `data-state-show`。
- 用 `WeakMap` 而不是 `dataset`：不弄髒 DOM，元素被回收時記錄自動消失。
- `sweep()` 退訂時一併鬆開 slot，所以同一個節點被抽走後又插回來還綁得回去。

### 4.6 退訂

- 註冊表是一個 `Set<{element, slot, off}>`。
- 每次 `bindState()` 開頭 `sweep()`：`element.isConnected === false` → 呼叫 `off()` 並移除。
- 因此片段被換掉後不會留下對死節點寫字的 listener，**呼叫端不用做任何事**。
- 手寫的 `state.subscribe()` 不在這個機制內，要自己收 `off()`。

---

## 5. 事件

| 事件 | 派在哪 | `detail` |
|---|---|---|
| `cg:state` | `document` | `{ key, value, previous }`。刪除時 `value` 為 `undefined`；`discard()` 不派 |
| `cg:rendered` | `document` | 伺服器回傳的欄位 + `{ root }`。**不含狀態物件** —— 這個事件誰都聽得到 |
| `cg:error` | 依 `debug.js` | 渲染或訂閱者的例外 |

---

## 6. 與伺服器的分界

```mermaid
flowchart LR
    subgraph 瀏覽器
        ST[("狀態<br/>（全部）")]
        PICK["明挑幾個值"]
    end
    subgraph 伺服器
        V1["RenderBladeRequest<br/>params.* 純量 ≤2048<br/>name 白名單<br/>key 一次性 token"]
        V2["Controller<br/>業務規則自己驗"]
    end

    ST -.->|"不會自動送出"| X((✕))
    ST --> PICK
    PICK -->|"params"| V1 --> V2

    style X fill:#b91c1c,color:#fff
    style ST fill:#4f46e5,color:#fff
```

- 狀態**永遠**不進 `FormData`。這是靠「沒有那條程式碼路徑」保證的，不是靠約定。
- 送過去的 `params` 一律當使用者輸入處理。
- `@renderObject` 是**開發期的邊界，不是資安機制** —— 使用者當然可以自己加屬性。它的價值是「看模板就知道這塊被允許做什麼」與擋掉手滑。真正的把關永遠在伺服器。

### 6.1 片段指紋（內容沒變就不送 HTML）

`/{prefix}/render` 是 `renderBlade` 路由的路徑範本。瀏覽器透過 `endpoint('render')` 取得實際網址，歷史導覽補發 token 則使用 `endpoint('renderToken')`。前綴與 meta 格式見[網站專屬端點](../site-endpoints.md)。

```
第一次  POST /{prefix}/render { name, method, params }
        ← { html: "…", fingerprint: "a3f9…", key: "…" }

第二次  POST /{prefix}/render { name, method, params, fingerprint: "a3f9…" }
        ← { unchanged: true, fingerprint: "a3f9…", key: "…" }     沒有 html
```

**客戶端不算 hash。** 指紋是伺服器發的不透明 token，前端只負責存與回送 —— 兩邊各自實作演算法的話換一邊就壞，而症狀是「永遠不會 unchanged」，白白多送 HTML 而沒有人會發現。

| 省 | 不省 |
|---|---|
| HTML 位元組、一次 DOM 覆蓋（焦點與捲動不會掉） | **伺服器的渲染** —— 要先算出 HTML 才知道有沒有變 |

規則：

- 指紋算在**最終送出的字串**上（`HtmlMinifier` 之後）。算壓縮前的話兩邊比的是不同字串。
- **只有 `components` 有指紋。** `toast` 每次都要長出新節點，回 `unchanged` 等於通知不見了。
- 客戶端把指紋存在**注入點元素**上（`WeakMap`），而且要連 `target|name|method|params` 的簽章一起對。少了簽章，換了篩選條件卻收到 `unchanged`，畫面會停在舊資料上而且不會報錯。
- 指紋只證明「伺服器這次產生的 HTML 與上次相同」，不證明目前 live DOM 或客戶端狀態仍相同。表單重設、存檔成功、精靈重開等需要重新執行 `data-state-init` 的流程，`render.fragment` 必須帶 `fresh: true`；直接呼叫 `renderBlade` 則帶 `force: true`。客戶端會略過舊指紋，取得完整 HTML 並重新跑 `activate()`。
- `fresh` **只管 DOM 生命週期，不會清狀態**。要載入伺服器標準值或空白表單時，先執行 `state.clear` 再 `fresh`；否則 `data-state-bind` 仍會把命名空間裡的舊值寫回新 DOM。
- `unchanged` 時**不跑 `activate()`**。裡面的 `runScripts()` 不是冪等的，DOM 沒動卻把片段裡的 inline script 再執行一次是憑空製造 bug。事件照發，帶 `unchanged: true`。
- `unchanged` 照樣發新的一次性 `key` —— 這次呼叫一樣消耗掉一個。
- kill switch：`APP_RENDER_BLADE_FINGERPRINT=false`。

**含 `@linker` 的片段永遠不會 unchanged。** 那個 directive 每渲染一次就發一個新的 instance uuid，HTML 必然不同。這不是 bug —— 掛載點本來就該放在不會被重畫的外層，重畫的是內層。某個片段從來沒命中過的話，先看它是不是自己掛了一個 `@linker`。

---

## 已知缺口

以下都是目前**做不到**的事，不是 bug 以外的設計理由。

| # | 缺口 | 現況 | 影響 |
|---|---|---|---|
| 1 | 沒有 computed | 衍生值要自己算完再 `set` | 見計算機 demo 的 `paint()` |
| 2 | 沒有清單渲染 | 陣列要自己組成字串餵 `data-state-text` | 見計算機 demo 的 `tape()` |
| 3 | 沒有相等性檢查 | `set` 寫入相同值一樣通知 | 多餘重畫；訂閱者寫回同 key 會無窮迴圈 |
| 4 | 沒有 `File` 支援 | `data-state-bind` 綁 `type="file"` 會存到 `C:\fakepath\…` | 不要綁 |

### 已經補掉的

這三項曾經列在上表，現在有實作了 —— 定義寫在前面對應的小節：

| 曾經的缺口 | 現在的行為 | 在哪 |
|---|---|---|
| 輸出型綁定會清掉 HTML 初值 | key 沒有值時 `data-state-text` 退回綁定當下的文字 | [4.4](#44-初始化的優先序) |
| 沒有初始化屬性 | `data-state-init="k=v"` 或 JSON，只在 key 不存在時寫入 | [4.1.1](#411-data-state-init) |
| 沒有重複綁定保護 | `WeakMap<Element, Set<slot>>`，同一個 slot 掃到第二次略過 | [4.5](#45-重複綁定保護) |
| 綁定不能比較值 | `data-state-is` / `data-state-is-class` 的六個比較運算子 | [4.1](#41-屬性規格) |
