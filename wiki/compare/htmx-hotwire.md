# vs htmx / Hotwire

htmx 與 Hotwire（Turbo + Stimulus）都是「HTML over the wire」：伺服器回 HTML，前端換進去。renderBlade 也是這一派，差異在三個地方。

## 1. 使用者操作到一半的狀態住哪

| | htmx / Turbo | renderBlade |
|---|---|---|
| 展開、分頁、未存檔輸入 | 通常在 DOM 上（class、`hidden`、欄位值） | 客戶端 state（`data-state-*`） |
| 換掉 HTML 之後 | 靠 morph 或保留區塊把狀態留住，否則消失 | 新節點綁上去就讀回舊值 |

這是 renderBlade 敢「不做 diff、整段換」的原因：要保留的東西本來就不在被換掉的 DOM 裡。

## 2. 伺服器怎麼指揮瀏覽器

| | htmx | Turbo Streams | Linker |
|---|---|---|---|
| 形式 | 回應標頭觸發事件、`hx-swap-oob` | `<turbo-stream action="…">` | pipeline 裡的具名動作 |
| 動作範圍 | 換段落 + 自訂事件 | append / replace / remove… + 自訂 action | 動作表上註冊的那幾支 |
| 業務資料 | 包在 HTML 裡 | 包在 HTML 裡 | `data` 寫進 state，`data-state-*` 自己上畫 |

Linker 把「資料」和「HTML」分開：只是要更新一個數字時不必送一段 HTML。

## 3. 誰能被呼叫

| | htmx / Turbo | 本框架 |
|---|---|---|
| 端點 | 任意 URL，屬性寫什麼就打什麼 | renderBlade：只有用 `CanRenderCallSafely` 的 Controller；Linker：只有註冊的別名 + `#[Computable]` |
| 前端屬性的權限 | 無 | `@renderObject` 允許清單（開發期邊界） |

## 對照：搜尋框

htmx 風格：

```html
<input name="q" hx-get="/customers/search" hx-trigger="input changed delay:400ms" hx-target="#results">
<div id="results">…</div>
```

本框架：

```blade
<div @linker('customer') @renderObject('customerPanel', ['render', 'state:read', 'state:write'])>
    <input name="keyword" data-state-bind="keyword"
           data-linker-call="search" data-linker-on="input"
           data-linker-debounce="400" data-linker-args="keyword">
    <p>符合 <span data-state-text="matchCount">0</span> 筆</p>
    <div id="customer-list-results">…</div>
</div>
```

多了什麼：參數驗證（`#[Validate]`）、存取控制屬性、固定的錯誤處理、筆數不必放進 HTML、搜尋框的字在重畫後保留。

代價：概念比較多（物件、state、Linker 三個角色），而 htmx 一個屬性就能開始。

## 什麼時候選 htmx / Hotwire

- 任何後端語言都要能用。
- 想要最小的概念量、最大的生態系。
- 頁面互動簡單，DOM 上的狀態不怕被換掉。
