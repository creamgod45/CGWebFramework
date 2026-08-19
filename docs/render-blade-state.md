# renderBlade 客戶端狀態（`window.renderBlade.state`）

只存在瀏覽器的鍵值存放區。**任何值都不會併進 render-blade 請求**，伺服器看不到、也不會收到。

實作在 [`resources/js/state.js`](../resources/js/state.js)，由 [`resources/js/renderBlade.js`](../resources/js/renderBlade.js) 掛上去。

## 為什麼需要

`renderBlade` 是整段 HTML 換掉。舊節點連同它身上的 JS 變數一起消失，片段記不住「使用者剛剛切到哪個分頁」「哪幾列被展開」。把這些放在片段外面，重新渲染後再讀回來就接得上。

不適合放這裡的東西：權限、金額、任何伺服器要信任的資料。使用者按 F12 就能改。

## 保存位置

| driver | 生存期 | 何時用 |
| --- | --- | --- |
| `session`（預設） | 跟著分頁，重新整理與 `page` 模式換頁都還在，關掉分頁就沒了 | 一般 UI 狀態 |
| `local` | 跨分頁、關掉瀏覽器仍在，另一個分頁改值會即時同步 | 使用者偏好（排序、密度） |
| `memory` | 重新整理就沒 | 明確不想留痕跡時 |

```js
window.renderBlade.state.persist('local');   // 現有資料會一起搬過去
window.renderBlade.state.driver;             // 'local'
```

sessionStorage 不可用時（無痕、配額 0）會自動退回 `memory`，API 不變。

## API

```js
const state = window.renderBlade.state;

state.set('panel.tab', 'detail');        // 存不進去回 false，不丟例外
state.get('panel.tab', 'summary');       // 沒有就回預設值
state.has('panel.tab');
state.merge('filters', { page: 2 });     // 物件淺層合併
state.update('count', (n = 0) => n + 1); // 用現值算新值
state.remove('panel.tab');
state.keys();                            // ['filters', 'count']
state.all();                             // { filters: {...}, count: 1 }
state.clear();                           // 只清本模組的 key

const off = state.subscribe('panel.tab', (value, key, previous) => paint(value));
off();                                   // 解除訂閱；key 用 '*' 收全部異動
```

值走 JSON。函式、循環參照存不進去，會 `console.warn` 並略過，不做部分寫入。

## 命名空間

同一個容器重複渲染會共用同一份狀態，所以用容器當命名空間最省事：

```js
const s = window.renderBlade.state.scope('#customer-panel');
s.set('tab', 'detail');                  // 實際存成 '#customer-panel:tab'
s.clear();                               // 只清這個容器的
```

`renderBlade()` 每次渲染都會自動建一份，命名空間取 `target`（沒有 target 的 `toast` / `page` 則用 `name@method`）。片段裡的 inline script 直接拿：

```blade
<script>
    // 只在片段 script 執行期間有值，跟 window.cgRenderRoot 同一套慣例
    var state = window.cgRenderState;
    var tab = state.get('tab', 'summary');
</script>
```

外面的程式碼從 `cg:rendered` 事件拿：

```js
document.addEventListener('cg:rendered', (e) => {
    e.detail.state.set('lastSeenAt', Date.now());
});
```

## 事件

每次異動都會在 `document` 上發 `cg:state`，給不方便 import 的 inline script 用：

```js
document.addEventListener('cg:state', (e) => {
    console.log(e.detail.key, e.detail.previous, '→', e.detail.value);
});
```

刪除時 `value` 是 `undefined`。

## 實測

`/render-demo` 的片段會累計「這個位置渲染了幾次」，連按 components 數字會往上加，重新整理後不歸零 —— 這就是狀態活在片段之外的證據。
