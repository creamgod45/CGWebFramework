# 前端與 XSS

## 框架已經做的

| 路徑 | 防線 |
|---|---|
| Blade 輸出 | `{{ }}` 跳脫（Laravel 預設） |
| 欄位錯誤訊息 | `textContent` 寫入，訊息當資料處理 |
| `data-state-text` | `textContent` |
| `dom.repeat` | 不經過 HTML 解析器；佔位符位置白名單；URL 只放行 http(s)/mailto/tel/相對 |
| `@linkerRefSeed` | `<script type="application/json">`，`< > & ' "` 全部跳脫，關不掉標籤 |
| Linker 錯誤 toast | 固定文字，不顯示伺服器訊息 |
| `dump()` 除錯框 | sandbox iframe（無 `allow-same-origin`） |
| 圖表 | 色彩只接受 `#hex` / `rgb()`；欄位與方法名走白名單 regex；資料以 `JSON_HEX_*` 編碼 |
| 動作 | 沒有 eval；動作名必須已註冊 |

## 你要注意的

### 1. 不要用 `{!! !!}` 輸出使用者資料

renderBlade 片段就是 Blade，規則跟一般頁面一樣。

### 2. `dom.repeat` 不要開放指令屬性

```blade
{{-- ✅ 純文字屬性 --}}
<tr data-linker-ref-dom="orders" data-linker-ref-allow="data-status aria-busy">

{{-- ❌ 框架會拒絕，但也不要嘗試 --}}
<tr data-linker-ref-dom="orders" data-linker-ref-allow="data-linker-call">
```

資料決定按鈕要呼叫哪個方法 = 資料能控制行為。`data-linker-*`、`data-state-*`、`data-render-*`、`data-cg-*`、`data-param-*` 永遠不能開。

### 3. 片段裡的 inline script

renderBlade 插入片段後會執行其中的 `<script>`。所以**片段裡絕不能出現未跳脫的使用者資料**。需要邏輯請寫成 CGEvent，放在 bundle 裡。

### 4. 客戶端 state 不放敏感資料

純記憶體、不寫 storage，但同頁面的任何程式碼都讀得到（`cg:state` 事件誰都聽得到）。不放密碼、token、個資。

### 5. 自己寫 CGEvent 時查 `permit()`

bundle 內部的程式碼直接 `import state` 不會被檢查。慣例是先查：

```js
const { ok, name } = permit(element, 'state:write');
if (!ok) return;
state.scope(name).set('x', 1);
```

這讓「模板就是真相」這句話成立。

## CSP

因為沒有 eval 路徑，可以使用不含 `unsafe-eval` 的 CSP。圖表引擎與 FileDrop 等模組也照這個原則設計。若頁面片段含 inline script，則需要 nonce 或改寫成 CGEvent。
