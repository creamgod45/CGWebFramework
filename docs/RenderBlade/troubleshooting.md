# 疑難排解

先看 console。這套東西被拒絕時**一定**會留下訊息，不會安靜失敗。

---

## console 訊息對照表

| 訊息開頭 | 意思 | 修法 |
|---|---|---|
| `端點設定缺失` / `端點設定格式錯誤` | 頁面缺少端點設定，或 Blade 與 JS 使用不同版本的格式 | 確認已啟用 `app.render_blade`、`<html data-cg-endpoints>` 指向同名 JSON meta，且 Blade 與前端資產一起部署。重新整理後再試 |
| `render-blade：<動作> 被拒絕 —— 這個元素不在任何 data-render-blade-object 裡面` | 觸發元素的祖先鏈上找不到物件 | 用 `@renderObject('名稱', [...])` 把那塊包起來 |
| `render-blade：<動作> 被拒絕 —— 物件 "X" 的 data-render-allow 只有 [...]` | 物件存在，但沒給這個動作 | 把動作加進允許清單。顯示要 `state:read`，寫入要 `state:write`，渲染要 `render` |
| `render-blade：data-render-blade-object 需要名稱` | 屬性寫了但值是空字串 | 給名稱，它同時是命名空間 |
| `render-blade：data-render-allow 有不認得的動作 X` | 打錯字 | 只有 `render`、`state:read`、`state:write` |
| `data-state-class 需要 "key:class" 格式` | 少了冒號 | `data-state-class="advanced:is-open"` |
| `data-state-init：JSON 格式錯誤` | 值以 `{` 開頭但不是合法 JSON | 檢查引號；或改用 `k=v` 寫法 |
| `renderBlade.state：X 無法序列化，略過` | 值裡有函式、DOM 節點或循環參照 | 只放能 JSON 化的資料 |
| `renderBladeAuto：容器需要 id` | `data-render-auto` 的容器沒有 `id` | 加 `id`，renderBlade 靠選擇器決定插入位置 |
| `calcKey：不認得的按鍵 X` | demo 專用，`data-param-key` 打錯 | — |

用 `@renderObject` 時，動作打錯字會在**伺服器端**就丟 `InvalidArgumentException`，看到的是 Laravel 錯誤頁而不是 console。

---

## 症狀對照

### 升級後端點回 404

在 Network 面板確認請求路徑。若仍是舊固定路徑，先重新整理頁面，讓 Blade 和 JS 取得同一版本的端點設定。若已帶網站前綴，用 `php artisan route:list --name=renderBlade` 核對伺服器註冊的路徑。多節點部署也要核對 `APP_KEY` 一致，並依序重建設定與路由快取。見[網站專屬端點](../site-endpoints.md#部署與遷移)。

### 按鈕按了完全沒反應

依序確認：

1. console 有沒有「被拒絕」訊息 → 照上表處理
2. 有沒有 `data-cg-event` 拼錯（`renderBlade` 大小寫敏感）
3. 該事件有沒有在 [app.js](../../resources/js/app.js) 被 `import`
4. 這段 HTML 是不是自己用 `innerHTML` 插進去的 → 沒有經過 `renderBlade` 就不會重新綁定

### 值存進去了，畫面沒動

- 檢查改的是不是**取回來的拷貝**：`s.get('o').x = 1` 不會通知，要 `s.merge('o', { x: 1 })`。
- 陣列同理，`push` 到拷貝上沒用，要 `s.update('list', (l = []) => l.concat(x))`。
- 確認顯示端的 key 與寫入端**在同一個命名空間**。不同物件底下的同名 key 是兩個東西。

### 顯示的文字一載入就變空白

`data-state-text` 在 key 沒有值時會退回**綁定當下元素裡的文字**，所以模板寫的初值會留著。真的變空白通常是：

- 模板本來就沒寫初值 → 用 `data-state-init="display=0"`
- 有人 `set(key, '')` 或 `set(key, null)` → 那是真的把值設成空字串，不是 fallback

### 重新渲染後狀態不見了

- 是不是按了 F5？重新整理一定歸零，這是規格。
- 是不是換到另一個分頁？兩個分頁 = 兩份狀態。
- 是不是走了整頁導頁（`<a href>` 沒有攔截）？`pagehide` 會清掉。
- `page` 模式換頁**不會**清 —— 如果這種情況也不見了，才是真的有問題。

### 存檔成功後畫面顯示舊值

`data-state-bind` 的優先序是「state 有值就蓋回欄位」。存檔成功那條路要清狀態：

```js
state.scope('customerForm').clear();
```

### 使用者打字打到一半被蓋掉

正常情況不會 —— 綁定層在該欄位有 focus 時不覆蓋。會發生的是：欄位失去 focus 後別處寫了同一個 key。檢查是不是有兩個地方在寫同一個 key。

### `data-state-init` 沒有生效

- 值裡有空白（`data-state-init="title=hello world"`）→ 會被切成兩組。改用 JSON 物件寫法。
- key 已經有值 → 這是設計：`init` 只在 key 不存在時寫入。要強制重設用 `scope.clear()`。
- 該元素沒有 `state:write` 權限 → console 有拒絕訊息。

### 同一頁兩個元件互相干擾

它們的 `@renderObject` 名稱一樣。改成兩個不同名稱即可，模板裡的 key 不用動。

---

## 怎麼觀察現在的狀態

狀態**不掛 window**，所以 DevTools console 打不到。三種看法：

**1. 監聽 `cg:state`**（貼進 console 即可，不需要碰到模組）

```js
document.addEventListener('cg:state', e => console.log(e.detail.key, e.detail.previous, '→', e.detail.value));
```

**2. 在 CGEvent 裡下中斷點** —— `resources/js/Events/` 底下的程式碼 import 得到 `state`。

**3. 看畫面** —— 綁定是同步的，DOM 就是狀態的鏡子。

---

## 確認綁定有沒有生效

```js
document.querySelectorAll('[data-state-bind], [data-state-text], [data-state-show]').forEach(el => {
    const host = el.closest('[data-render-blade-object]');
    console.log(el, host ? host.dataset.renderBladeObject : '❌ 沒有物件', host?.dataset.renderAllow);
});
```

沒有物件、或允許清單缺對應動作的，就是不會動的那些。
