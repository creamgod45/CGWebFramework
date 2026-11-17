# 除錯技巧

---

## 先分清楚壞在哪一層

上傳有五層，每層的症狀不同。**先確認是哪一層再往下查**，不然很容易在錯的地方找很久。

| 症狀 | 最可能的層 | 第一步 |
|---|---|---|
| 拖進去完全沒反應 | DOM 錨點 | 檢查 `[data-filedrop-config]` 是否為合法 JSON |
| 項目出現但沒開始傳 | behavior | `behavior` 是不是 `manual`？要按「開始上傳」 |
| 項目變「不符合條件」 | 驗證器 | 看 `accept` / `maxSize` |
| init 就 4xx | 路由 / CSRF | Network 看 `/file-drop/init` |
| 一直 409 | offset | 見下方「409 迴圈」 |
| 傳完但 complete 422 | 大小不符 | 有缺塊，見下方 |
| 檔案存了但看不到 | storage:link | `php artisan storage:link` |
| 表單送不出去 | guard | 正常行為，見下方 |

---

## 容器沒啟動

FileDrop 只在 `DOMContentLoaded` 與 `cg:rendered` 時掃描。動態插入的容器
若不是走 renderBlade，要自己呼叫：

```js
import boot from './FileDrop/index.js';
boot(document.querySelector('#my-panel'));
```

**確認實例真的建立了：**

```js
document.addEventListener('cg:filedrop:ready', e => console.log(e.detail.instance));
```

沒有印出來的話，多半是：

1. `[data-filedrop-config]` 的 JSON 壞掉 —— console 會有 `FileDrop：設定不是合法 JSON`
2. 容器沒有 `data-filedrop` 屬性
3. `app.js` 沒有 import `FileDrop/index.js`

### JSON 被 `</script>` 打斷

設定裡若含使用者資料而沒有逃逸，字串中的 `</script>` 會**提早結束標籤**，
剩下的 JSON 變成頁面文字。Blade 元件用 `JSON_HEX_TAG` 處理掉了；
手寫 HTML 要自己注意。

症狀很好認：頁面上出現一段裸露的 JSON 片段。

---

## 409 迴圈

正常情況 409 只會出現一次然後自動續傳。**連續 409 不前進**代表暫存檔沒有被寫入：

```bash
docker exec filament-test-case ls -la storage/app/public/filedrop/tmp
```

- 沒有 `.part` 檔 → 寫入權限問題，跑 `scripts/fix-permissions.sh`
- 有檔但大小不變 → `appendChunk()` 丟例外被吞掉了，看 `laravel.log`

前端要看每一次回報的位置：

```js
document.addEventListener('cg:filedrop:notice', e => {
    if (e.detail.code === 'offset') {
        console.warn('位置不同步', e.detail.item.offset);
    }
});
```

---

## complete 回 422 size mismatch

暫存檔大小 ≠ init 宣告的大小，代表有分塊沒寫進去。查兩個地方：

**1. nginx 悄悄截斷**

`client_max_body_size` 小於 `chunkSize` 時，nginx 直接回 413，
而且錯誤在 nginx 的 log 不在 Laravel 的：

```bash
docker exec global_nginx tail -30 /var/log/nginx/error.log
```

**2. 使用者傳到一半換了檔案**

`File` 物件是磁碟上檔案的參照，不是快照。使用者在上傳過程中改了那個檔案，
`slice()` 讀到的內容就跟一開始宣告的大小對不上。這種情況只能重傳。

---

## 看清楚每一塊

Network 面板篩 `chunk`，重點看三欄：

| 欄 | 正常 | 異常 |
|---|---|---|
| Status | 200 | 連續 409 / 413 / 419 |
| Size（送出） | ≈ chunkSize | 遠小於 → 檔案讀取有問題 |
| Time | 穩定 | 越來越慢 → 伺服器吃緊，probe 應該要退讓 |

**419** 是 Laravel 的 CSRF 失效。session 過期或 `<meta name="csrf-token">` 不存在。

---

## 背壓沒有生效

```js
document.addEventListener('cg:filedrop:notice', e => {
    if (e.detail.code === 'busy') console.log('退讓中');
});
```

沒印出來的話，先確認伺服器的計數器有在動：

```bash
curl -s http://127.0.0.1:8000/file-drop/status
```

`inflight` 永遠是 0 → `fileDropEnter()` / `fileDropLeave()` 沒被呼叫，
或 cache driver 沒設好（`array` driver 在 FPM 下每個請求都是新的，**計數不會累積**，
要用 `redis` 或 `database`）。

`inflight` 只增不減 → 有例外路徑沒經過 `finally`，計數器會永久偏高，
最後所有人都被判定為忙碌。重置：

```bash
docker exec filament-test-case php artisan cache:forget cg_filedrop_inflight
```

---

## 縮圖出不來

`preview.build()` 失敗時回 `null`，項目就只有空的預覽框，**不會報錯**。
這是刻意的（縮圖失敗不該擋住上傳），但除錯時要知道。

手動測：

```js
import { imageThumbnail } from './FileDrop/preview.js';
imageThumbnail(file, {width:160,height:160,fit:'cover'}).then(console.log).catch(console.error);
```

常見原因：

- HEIC / AVIF 等瀏覽器不支援解碼的格式
- 影片的 `onseeked` 永遠不觸發 —— 某些容器格式無法在未完整載入時定位
- 記憶體：連續選幾十張大圖，`URL.createObjectURL` 沒 revoke 會爆。
  `preview.release(file)` 在項目移除時會呼叫，自訂流程要記得跟上

---

## 表單送不出去

這是 `guard` 在運作，不是 bug。console 會有：

```
cg:filedrop:blocked
```

`data-blocking` 屬性寫在容器上，可以直接看：

```js
document.querySelector('[data-filedrop]').dataset.blocking   // "2"
```

要看是哪些項目卡住：

```js
document.addEventListener('cg:filedrop:blocked', e => console.table(
    e.detail.items.map(i => ({ name: i.name, status: i.status }))
));
```

`strict` 模式連**失敗與已取消**都擋。只想擋還沒完成的就改 `guard('pending')`。

---

## 中斷沒有真的停

`abort()` 做兩件事：`AbortController.abort()` 切斷連線 + 通知伺服器刪暫存檔。

如果按了中斷但 Network 還在跑，通常是**目前這一塊已經送出**。分塊送出後無法收回，
但下一塊不會再送。chunkSize 越大這個延遲越明顯 —— 這是調大 chunkSize 的隱藏成本。

---

## 磁碟留下一堆 .part

正常。中斷、關瀏覽器、斷線時 `abort` 端點不一定叫得到。

```bash
docker exec filament-test-case php artisan filedrop:prune
```

想看會清掉什麼而不真的清：先用短一點的門檻試跑

```bash
docker exec filament-test-case php artisan filedrop:prune --minutes=0
```

---

## 多實例互相干擾

不會。設定存在各自容器的 JSON 裡，實例存在模組作用域的 `WeakMap`，
**沒有任何 window 全域**。

如果真的看到干擾，檢查兩個容器的 `id` 是不是重複了 —— `sync()` 用 id 找 hidden input 容器。

---

## 快速健檢

```bash
docker exec filament-test-case php artisan route:list | grep filedrop
```

```bash
php artisan test tests/Feature/Regression/FileDropBuilderTest.php
```

```bash
curl -s http://127.0.0.1:8000/file-drop/status
```

三個都正常的話，問題八成在前端或權限，往上面對應的段落查。
