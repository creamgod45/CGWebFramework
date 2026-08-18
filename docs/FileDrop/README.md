# FileDrop

分塊上傳元件。伺服器端只需要六個端點，前端不依賴任何框架。

- [standalone.html](standalone.html) — 不用 Laravel 的完整 HTML 範本
- [server-contract.md](server-contract.md) — 端點規格，接其他後端看這份
- [debugging.md](debugging.md) — 除錯技巧

---

## 為什麼分塊

單次 `POST` 一個 2GB 檔案會同時撞到四道牆：`upload_max_filesize`、`post_max_size`、
`client_max_body_size`、以及 PHP 把整個上傳讀進暫存的記憶體與磁碟壓力。而且中途斷線就得整份重來。

分塊之後這些限制**只需要容得下一個分塊**（預設 1MB）。伺服器端用 `fopen($path, 'ab')`
把每一塊附加到暫存檔尾端，全程只有 8KB 在記憶體裡：

```php
$out = fopen($target, 'ab');   // append binary，寫入指標永遠在檔尾
flock($out, LOCK_EX);
stream_copy_to_stream($in, $out);
```

合併階段是 `rename()` —— 同一個檔案系統上的 metadata 操作，不複製內容。

---

## 三個必要條件

FileDrop 只認這些，其餘 DOM 結構隨你排：

| 東西 | 說明 |
|---|---|
| `[data-filedrop]` 容器 | 需要 `id` |
| `[data-filedrop-config]` | `<script type="application/json">`，設定來源 |
| `data-filedrop-*` 錨點 | zone / file / list / inputs 等 |

**設定不經過 `window`。** JS 從自己容器內的 JSON 讀，所以同一頁可以放任意多個實例，
互不干擾，也不會被其他腳本竄改全域狀態。

---

## Laravel 用法

```blade
@fileDrop('attachments', fn ($d) => $d
    ->multiple(5)
    ->layout('grid')
    ->manual()
    ->accept('image/*', '.pdf')
    ->maxSize('20MB')
    ->chunk('2MB')
    ->thumbnail(240, 240, 'contain')
    ->retry(times: 3, backoff: 800)
    ->guard('strict')
    ->existing($files->map->toFileDropArray())
    ->on('complete', 'console.log(detail.result)'))
```

元件寫法等價：

```blade
<x-forms.file-drop name="attachments" :config="fn ($d) => $d->multiple(5)" />
```

### Builder 方法

| 分類 | 方法 |
|---|---|
| 基本 | `id()` `multiple(max)` `single()` `layout()` `template(html)` `auto()` `manual()` |
| 驗證 | `accept(...$patterns)` `maxSize()` `chunk()` `concurrency()` |
| 外觀 | `preview(image:, video:, audio:)` `thumbnail(w, h, fit)` `animate(bool)` |
| 行為 | `retry(times:, backoff:)` `probe(bool)` `guard(mode)` `unguarded()` |
| 資料 | `existing(iterable)` `removedField(name)` `on(event, jsExpression)` `with(array)` `uploader(name)` |

`maxSize()` / `chunk()` 吃 `'20MB'` 字串或整數位元組。

---

## 版型

`layout()` 只改 `.cg-filedrop-list` 的排列方式，**項目結構是共用的**，所以換版型不動任何 JS。

| 值 | 排列 |
|---|---|
| `filepond` | 垂直清單（預設） |
| `grid` | 兩欄網格 |
| `flex` | 彈性換行 |
| `table` | 分欄表格（需要 `.cg-filedrop-head`） |
| `card` | 鍥形排列（CSS columns） |
| `tag` | 行內 chip（tag input 風格），檔名截斷、狀態用色點 |
| `custom` | 由 `template()` 提供樣板 |

### 沒有 File 記錄的既有項目

`existing()` 的項目 `id` 給 `null` 時，前端只做**本地移除**，不打 remove 端點 ——
適用於「這筆資料不是獨立的 File 記錄」的情況，例如使用者頭像存在 `users.avatar`。

搭配 `removedField('remove_avatar')`，移除後會在表單裡放：

```html
<input type="hidden" name="remove_avatar" value="1">
```

由 controller 決定實際怎麼刪，FileDrop 不需要知道你的資料模型。

```php
->existing($avatar ? [[
    'id' => null,                       // null = 沒有可刪的資料列
    'name' => basename($user->avatar),
    'size' => 0,
    'mime' => 'image/*',
    'url' => $avatar,
]] : [])
->removedField('remove_avatar')
```

### 自訂樣板

放一個 `<template data-filedrop-template>`。JS 只認這些鉤子：

- `data-item` — 項目根節點（必要）
- `data-slot="preview|size|status|error|bar|cancel|retry|remove"`
- `data-action="cancel|retry|remove"`
- `data-rename` — 顯示名稱輸入框

其餘 class 與巢狀結構完全自由。

---

## 表單阻擋

`guard()` 攔住所屬 `<form>` 的送出，避免上傳還沒結束就把表單送出去。

| 模式 | 擋住的狀態 |
|---|---|
| `'strict'`（預設） | queued / uploading / finalizing / paused / **failed** / **cancelled** |
| `'pending'` | queued / uploading / finalizing / paused |
| `false` | 不擋 |

攔截點是 form 的 `submit` 事件**capture 階段** —— 在所有其他 handler 之前跑，
所以原生送出、`x-forms.submit` 的 `submit` 屬性、CGEvent 的流程都擋得到。

---

## 事件

全部從容器 bubble 上來，`detail` 一律含 `instance`。

| 事件 | detail |
|---|---|
| `cg:filedrop:ready` | `{ instance }` |
| `cg:filedrop:added` | `{ item }` |
| `cg:filedrop:rejected` | `{ file, reason }` |
| `cg:filedrop:progress` | `{ item, ratio }` |
| `cg:filedrop:notice` | `{ item, code }` — `busy` / `offset` |
| `cg:filedrop:complete` | `{ item, result }` |
| `cg:filedrop:failed` | `{ item, error, willRetry }` |
| `cg:filedrop:removed` | `{ item }` |
| `cg:filedrop:allDone` | `{ items }` |
| `cg:filedrop:blocked` | `{ items, message }` |

Blade 的 `on('complete', '...')` 是同一組事件，字串會被包成 `Function(detail, instance)`。

---

## 背壓（智能上傳）

兩個訊號決定要不要退讓：

1. **伺服器回報的 `busy`** — in-flight 分塊數達到 `config('filedrop.capacity')`。
   用 `Cache::increment/decrement` 計數，對應的是 PHP-FPM worker 佔用。
2. **RTT** — 「能多快回應」本身就是健康指標。worker 全滿時請求會排隊，
   往返時間自然拉長，不需要查任何系統指標。

刻意**不用** `sys_getloadavg()` / `nproc`：需要 `shell_exec`、在容器裡量到的是宿主機、
而且跟這個應用忙不忙相關性很低。

分塊回應本身就帶 `busy`，所以連續上傳時不會每塊都多打一次 `status`。

---

## 斷點續傳

`offset` **由伺服器說了算**，前端不自己累加。

前端宣告的 offset 必須等於暫存檔實際長度，不合就回 **409 並附上真實位置**，
前端從那裡續傳而不是整份重來。這一個檢查同時擋掉三件事：亂序、重放、
以及前端算錯導致檔案損毀。

---

## 授權票

每次上傳一張票（`uploadId` + `token`），存在 session：

- 票裡記著檔名／大小／擁有者，**chunk 階段不再信任前端送的 metadata**
- 一次上傳被中止不影響其他同時進行的上傳
- TTL 2 小時、同時上限 40 張

---

## 換掉伺服器實作

在自己的 controller 用同一個 trait，覆寫需要的部分：

```php
class MyUploadController extends Controller
{
    use HandlesFileDropUploads;

    protected function fileDropDisk(): string { return 's3'; }
    protected function fileDropTargetDir(): string { return 'uploads/2026'; }

    protected function fileDropPersist(array $attributes): FileModel
    {
        // 寫進你自己的模型
    }
}
```

前端完全不用改。

## 換掉前端傳輸層

`uploader('myUploaderFactory')` 讓 `extra.uploader` 指向一個全域函式名稱，
自行實作 `run()` / `abort()` 即可接上 tus、S3 multipart 之類的協定。

---

## 清理

中斷、關瀏覽器、斷線都會留下 `.part`。`abort` 端點只在前端有機會呼叫時才清得掉，
所以有排程兜底：

```bash
php artisan filedrop:prune
```

每小時自動跑（`routes/console.php`）。判斷用**最後寫入時間**而不是建立時間 ——
大檔案可能傳很久，只要還在寫就不該被清掉。
