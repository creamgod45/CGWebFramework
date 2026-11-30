# 錯誤處理

**寫一次，全站生效。** 這是這套設計省下最多程式碼的地方。

## 失敗形狀

```json
{ "ok": false, "kind": "validation", "message": "…", "errors": { "email": ["已被使用"] } }
```

| kind | 來源 | 前端自動做什麼 |
|---|---|---|
| `validation` | 伺服器 | errors 畫到對應欄位旁 |
| `policy` | 伺服器 | toast |
| `service` | 伺服器 | toast（訊息由你給） |
| `expired` | 伺服器 | 提示重新整理 |
| `conflict` | 伺服器 | 有呼叫帶舊 rev |
| `fatal` | 伺服器 / 無法解析的回應 | 固定文字 toast + 錯誤回報 |
| `debug` | `dd()` | 顯示除錯框 |
| `network` | **只在前端產生** | 固定文字 toast + 全站離線提示 |

模組端一行都不用寫。

## 欄位錯誤

`paintFieldErrors` 每次呼叫都先清掉舊的 `[data-linker-error]`，所以是「最後回來的贏」。

錯的欄位在隱藏的步驟裡？用 `catch` 把畫面帶回去：

```php
return LinkerResponse::validation($errors)
    ->catch('state.set', ['scope' => 'wizard', 'key' => 'step', 'value' => 2]);
```

## 斷線與伺服器不在

| 情況 | kind / reason | 使用者看到 | 回報 |
|---|---|---|---|
| fetch 失敗（斷網、DNS） | `network` / `offline` | toast + 全站離線提示 | 不送 |
| 502/503/504 且不是 Linker JSON | `network` / `unavailable` | toast | 不送 |
| 500 或無法解析 | `fatal` | toast | 送；細節只在 `APP_DEBUG=true` |

五條規則：

1. **訊息是固定文字**（`lang/*/linker.php`），伺服器例外訊息不會出現在畫面上。
2. **輸入留在畫面上，不寫持久儲存。** 失敗不跑 `then`，所以 `form.reset` 不會發生。
3. **寫入不自動重送。** 斷線那次可能已經寫進去，重送會變兩筆。只有明確標記的讀取會在恢復連線時重抓：

   ```blade
   <button data-linker-call="show" data-linker-args='{"page":2}' data-linker-refresh-on-reconnect>重新整理</button>
   ```

4. **不為了重送去換 token。** 419 照舊回 `expired`。
5. **全站提示的文字在模板裡**：`partials/offline-banner.blade.php`。

## 對照：傳統寫法 vs Linker

```js
// 傳統：每個模組都要寫一次
const res = await fetch('/api/customers', { method: 'POST', body });
if (res.status === 422) { paintErrors((await res.json()).errors); }
else if (res.status === 403) { toast('沒有權限'); }
else if (res.status === 409) { toast('請重新整理'); }
else if (!res.ok) { showErrorCard(); }
else { reloadList(); }
```

```blade
{{-- Linker：這樣就好 --}}
<button type="button" data-linker-call="create" data-linker-args="form">建立</button>
```
