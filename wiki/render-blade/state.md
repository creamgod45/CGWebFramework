# 客戶端狀態

`state.js` 是一個純記憶體的 key-value 存放區。它是整個「不做 diff」設計能成立的原因。

## 儲存模型

- 單一 `Map<string, string>`，值是 `JSON.stringify` 過的字串。
- **純記憶體**，不碰 `sessionStorage` / `localStorage`。
- 實際 key 是 `<物件名稱>:<key>`；`@` 前綴的 key 是全域的（`@theme` → `theme`）。

## 活多久

```mermaid
stateDiagram-v2
    [*] --> 空的: 頁面載入
    空的 --> 有值: set() / 綁定收下 HTML 預設值
    有值 --> 有值: 片段重新渲染
    有值 --> 有值: page 模式換頁（document 沒換）
    有值 --> 空的: clear()（存檔成功）
    有值 --> [*]: 重新整理 / 關分頁 / 整頁導頁
    有值 --> [*]: 上一頁、下一頁（bfcache 還原視同新載入）
```

- **另一個分頁看不到。**
- **重新整理一定歸零。** 這是刻意的 —— 它不是草稿保存機制。

## JS API

只有 bundle 內部的程式碼（CGEvent）會 `import` 它。模板請用[宣告式綁定](./bindings)。

```js
import state from '../state.js';

const s = state.scope('customerPanel');

s.set('keyword', 'acme');
s.get('keyword', '');            // 深拷貝
s.merge('filters', { sort: 'id' });
s.update('tags', (t = []) => t.concat('vip'));
s.remove('keyword');
s.clear();                       // 只清這個命名空間

const off = s.subscribe('keyword', (value, key, previous) => { /* ... */ });
off();                           // 手寫的訂閱要自己收
```

| 方法 | 會通知訂閱者 | 備註 |
|---|---|---|
| `get(key, fallback)` | — | 回深拷貝，改它不影響 store |
| `set(key, value)` | ✅ | `undefined` 等同 remove；無法序列化回 `false` |
| `merge(key, patch)` | ✅ | 淺層合併 |
| `update(key, fn)` | ✅ | `fn(現值)` 的回傳寫回 |
| `remove(key)` | ✅ | 原本有值才通知 |
| `clear()` | ✅ 逐一 | scope 版只清自己 |
| `subscribe(key, fn)` | — | `'*'` 收全部；回傳 `off()` |

## 值的規則

| 情況 | 行為 |
|---|---|
| 物件、陣列、字串、數字、布林、`null` | 正常 |
| `undefined` | 等同刪除 |
| 函式、`Map`、`Set`、循環參照 | warn 並**不寫入** |
| `Date` | 讀回來是 ISO 字串 |
| `s.get('o').x = 1` | **不會**進 store —— 要用 `merge` |

::: warning 沒有相等性檢查
寫入相同的值一樣通知、一樣重畫。訂閱者若寫回同一個 key 會無窮迴圈。
:::

## 什麼可以放

可以：分頁、展開/收合、篩選條件、排序、頁碼、捲動位置、未存檔的輸入、精靈走到第幾步。

不可以：權限、金額、購物車內容、任何伺服器要信任的東西、密碼、`File` 物件。

## 什麼時候要主動清

| 時機 | 做法 |
|---|---|
| 存檔成功 | `scope.clear()`，否則舊輸入會蓋掉伺服器新值 |
| 切換到另一筆資料 | `scope.clear()` 或改用不同物件名稱 |
| 登出 | 不用管，整頁導向時 `pagehide` 會清 |

從 Linker 也能清：`->then('state.clear', ['scope' => 'customerForm'])`。

## 觀察每一次異動

```js
document.addEventListener('cg:state', e => console.log('state', e.detail.key, '→', e.detail.value));
```
