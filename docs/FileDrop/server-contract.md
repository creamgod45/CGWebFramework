# 伺服器端規格

六個端點。要接 Rails / Django / Express / Go 只要照這份實作，前端一行都不用改。

所有請求都是 `multipart/form-data`（`status` 除外），並帶：

```
X-CSRF-TOKEN: <meta[name=csrf-token] 的值>
X-Requested-With: XMLHttpRequest
Accept: application/json
```

CSRF header 名稱寫在 `resources/js/FileDrop/uploader.js` 的 `headers()`，換框架時改那裡。

---

## 1. `POST /file-drop/init`

開一次上傳工作階段。

**送出**

| 欄位 | 型別 | 說明 |
|---|---|---|
| `name` | string | 原始檔名 |
| `size` | int | 總位元組數 |
| `mime` | string | 瀏覽器判斷的 MIME |

**回應 200**

```json
{ "uploadId": "9f1c…uuid", "token": "隨機 64 字元", "offset": 0 }
```

伺服器要把 `name` / `size` / `mime` / 擁有者**記在自己這邊**（session、Redis、資料表都行）。
後續階段一律以這份為準，不再信任前端重送的值 —— 否則使用者可以在 `complete`
階段宣稱檔案是別的東西。

---

## 2. `POST /file-drop/chunk`

收一個分塊。

**送出**

| 欄位 | 說明 |
|---|---|
| `uploadId` | init 拿到的 |
| `token` | init 拿到的 |
| `offset` | 這一塊在檔案中的起始位置 |
| `chunk` | 二進位分塊 |

**伺服器必須做的三件事**

1. 驗票（定值比對，`hash_equals` 而不是 `==`）
2. **`offset` 必須等於暫存檔目前的長度**
3. `目前長度 + 這塊大小` 不得超過 init 宣告的 `size`

**回應 200**

```json
{ "offset": 2097152, "done": false, "inflight": 3, "busy": false }
```

`offset` 是**寫入後**的位置。前端以這個為準更新自己的指標。

**回應 409（位置不同步）**

```json
{ "message": "offset mismatch", "offset": 1048576 }
```

不要當成錯誤 —— 這是續傳的正常路徑。前端會從回傳的 `offset` 繼續，不是整份重來。

### 寫入方式

```php
$out = fopen($target, 'ab');   // append，不需要 fseek
flock($out, LOCK_EX);          // 擋同一個 uploadId 的並行寫入
stream_copy_to_stream($in, $out);
```

**不要**用 `file_get_contents` + `file_put_contents`，那會把整塊讀進記憶體，
分塊的意義就沒了。

---

## 3. `POST /file-drop/complete`

合併並列管。

**送出**：`uploadId`、`token`、`displayName`（使用者改過的顯示名稱，可空）

**伺服器必須驗證**：暫存檔的實際大小 `=== ` init 宣告的 `size`。不合就 422，
代表傳輸過程有缺塊。

**回應 200**

```json
{
  "id": 42,
  "name": "去年度報表.pdf",
  "size": 348112,
  "mime": "application/pdf",
  "url": "/storage/filedrop/files/xxxx.pdf"
}
```

`id` 會被寫進表單的 hidden input 送出。

**存檔名與顯示名要分開**：實際檔名用隨機字串（避免使用者控制路徑、避免碰撞），
`name` 存使用者看得懂的顯示名稱。

---

## 4. `POST /file-drop/abort`

**送出**：`uploadId`、`token`
**動作**：刪暫存檔、撤票
**回應**：`{ "ok": true }`

即使票已失效也回 200 —— 前端只是在做清理，不該因此顯示錯誤。

---

## 5. `POST /file-drop/remove`

刪除已列管的檔案。

**送出**：`id`
**必須驗證擁有權**，否則就是任意刪除漏洞：

```php
abort_unless($file->user_id === $request->user()?->id, 403);
```

---

## 6. `GET /file-drop/status`

```json
{ "ok": true, "inflight": 3, "capacity": 8, "busy": false, "retryAfter": 0 }
```

`busy` 為真時前端會等 `retryAfter` 毫秒再送下一塊。

實作可以很簡單 —— **「能回應」本身就是主要訊號**。前端會量 RTT，
超過門檻（預設 1200ms）即使 `busy` 是 false 也會自行退讓。

---

## 安全檢查清單

| 項目 | 為什麼 |
|---|---|
| 票用 `hash_equals` 比對 | `==` 的比對時間會洩漏內容 |
| chunk 階段不信任前端的檔名／大小 | 否則 complete 時可宣稱是別的檔案 |
| `offset` 對照實際檔案長度 | 擋亂序、重放、損毀 |
| 累計大小不得超過宣告值 | 否則可用小檔案的票灌爆磁碟 |
| `remove` 驗擁有權 | 否則是任意刪除 |
| 存檔名用隨機字串 | 使用者控制檔名 → 路徑穿越、覆寫 |
| 票有 TTL 與數量上限 | 否則 session 無限膨脹 |
| 暫存檔有排程清理 | abort 不一定叫得到 |

---

## 部署注意

分塊之後，這些限制**只需要容得下一個分塊**，不是整個檔案：

```nginx
client_max_body_size 4m;    # chunkSize 的兩三倍就夠
```

```ini
upload_max_filesize = 4M
post_max_size = 8M
```

把它們開到 2GB 是常見的錯誤 —— 不但沒必要，還讓單一請求就能吃掉大量記憶體。
