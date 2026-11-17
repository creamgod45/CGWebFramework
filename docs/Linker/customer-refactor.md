# 客戶頁重構：從 CGEvent 到 Linker

拿既有的客戶頁當第一個實例。這份記錄「改了什麼、為什麼、哪些刻意沒改」。

---

## 對照表

| 原本 | 現在 | 省下什麼 |
|---|---|---|
| `customerEdit` 事件（14 行 JS） | `data-linker-call="edit"` | 整段 JS。而且「正在編輯誰」改記在伺服器 |
| `customerReset` 事件（8 行） | `data-linker-call="reset"` | 整段 JS |
| `customerDelete` 事件（26 行） | `data-linker-call="remove"` + `data-linker-confirm` | 整段 JS，含二次確認的組裝 |
| 搜尋（原本沒有） | `data-linker-call="search"` + debounce 屬性 | 新功能，零 JS |
| email 重複檢查（原本沒有） | `CustomerLinker::checkEmail()` | 規則只有一份，前端不重寫 |
| `customerSave` 事件（前端重寫一次必填檢查 + 送出 + 判斷 redirect + `location.reload()`，約 60 行） | `data-linker-call="save" data-linker-args="form"` | 整段 JS。驗證規則回到伺服器唯一一份 |
| 422 錯誤畫到欄位（`renderErrors`，每個模組各自呼叫） | `kind: "validation"` → linker.js 統一處理 | 每個模組不再各寫一次 |
| 存檔後 `location.reload()` | pipeline：toast → `state.clear` → 重畫表單 → 重畫列表 | 不再整頁重載，狀態也不用手動清 |

`customerView` / `customerIndex` **維持原樣**，理由在下面。

`resources/js/Events/customer.js` 從 267 行剩下 52 行 —— 只剩那兩支換頁事件。

---

## 改了哪些檔案

**新增**

```
app/Http/LinkerComponents/CustomerLinker.php     業務方法（search / checkEmail / edit / reset / save / remove）
resources/views/partials/customer/results.blade.php   從 list 抽出來的結果清單
tests/Feature/Regression/LinkerRegressionTest.php  回歸檢查（不需要瀏覽器）
```

**修改**

```
resources/views/partials/customer/list.blade.php     變成外殼：@linker 掛載點 + 搜尋列 + 注入點
resources/views/partials/customer/results.blade.php  編輯 / 刪除按鈕改成 data-linker-call
resources/views/partials/customer/form.blade.php     送出 / 取消改成 data-linker-call
resources/js/Events/customer.js                      267 行 → 52 行，只剩兩支換頁事件
resources/js/linker.js                               args="form" 前先派可取消的 submit（FileDrop guard）
app/Http/LinkerComponents/LinkerComponent.php        abort() 的 HttpException 翻成對應的 kind
app/Http/Controllers/CustomerController.php          加 mode=results；standalone 改看 $method
app/Http/ViewComposers/CustomerViewComposer.php      加關鍵字篩選
```

---

## 三件順手修掉的舊帳

1. **`standalone` 寫死。** `mode=list` 原本一律回「含選單列的整頁」，用 `components` 模式取的話會在元件裡長出第二個頁首。改成看 `$method`。這是 Notebook 那邊實測撞過的同一個坑。

2. **注入點與掛載點重疊。** 原本整個列表是一塊，搜尋要重畫就會把自己包進自己。拆成 `list`（外殼 + 搜尋列）與 `results`（只有清單），只重畫後者。

3. **重畫吃掉焦點。** 承上：搜尋框留在原地，打字時游標不會跳。

---

## 頭像怎麼走過去的

一開始判斷「有檔案欄位所以搬不了」，那是看錯了。**真正上傳的位元組本來就不經過表單送出**：

```
使用者選檔 → FileDrop 分塊上傳 → /file-drop/complete 建立 file 資料列
          → 表單裡只留一個 avatar_file="123"（純量）
```

所以 linker 的 JSON `args` 完全夠用。`<input type="file">` 只是 `<noscript>` 的退路，`argsOf()` 也會把 `File` 物件濾掉。

伺服器端沿用 `ClaimsUploadedFiles`：`claimUploadedFile()` 會擋掉「別人上傳的 id」（`abort(403)`）與「不是圖片」（`abort(422)`），兩者由 `dispatch()` 翻成 `policy` / `validation` kind 回給前端。

**原則沒有變：檔案位元組永遠不走 linker，走的是上傳完成後的 id。**

### 上傳中不准送出

原本 `customerSave` 會呼叫 `guardSubmit()` 讓 FileDrop 有機會擋下（還在上傳 / 上傳失敗）。換成 linker 之後沒有原生 submit 事件，所以 `data-linker-args="form"` 在收集參數前會派一個可取消的 `submit` 事件 —— 規則不重寫，只是換一個地方觸發。

### 無 JS 還是能用

送出鈕保留 `type="submit"`，`<form action method="POST">` 也留著。沒有 JS 時走原本的 `customer.create` / `customer.update` 路由；有 JS 時 linker 接手並 `preventDefault()`。

兩條路徑指向同一份業務規則，差別只在誰執行 —— `CustomerController` 的 `create()` / `update()` 因此**沒有刪掉**。

---

## 刻意沒改的部分

### `customerView` / `customerIndex` 沒動

它們做的是**整頁換頁**，本來就是 renderBlade 的 `page` 模式，跟 linker 沒關係。改過去只會多繞一層。

**判準：只有「要做業務決策」的互動才進 linker。** 純換頁、純顯示切換都不該進。

---

## 資料流：按下「編輯」會發生什麼

```mermaid
sequenceDiagram
    autonumber
    actor U as 使用者
    participant B as 按鈕
    participant L as linker.js
    participant C as CustomerLinker
    participant RB as renderBlade

    U->>B: 點「編輯」
    B->>L: data-linker-call="edit" args={"id":42}
    L->>C: POST /{prefix}/linker（linker.call）
    C->>C: #[Computable] → #[Authorize('update', Customer)] → #[Validate]
    C->>C: state.editing = 42（存伺服器）
    C-->>L: data{editing:42} + pipeline[render.fragment, dom.scrollTo, form.focus]
    L->>L: 寫 data 進客戶端狀態
    L->>RB: render.fragment → 換掉 #customer-form-host
    RB-->>U: 表單 HTML
    L->>U: 捲到表單、聚焦 name 欄位
```

重點：**「正在編輯誰」存在伺服器**。之後的 `save()` 不需要相信前端送來的 id —— 前端根本沒送。這是 RPC 模型比往返模型省事的地方。

---

## 驗證

```bash
php artisan test tests/Feature/Regression/LinkerRegressionTest.php
```

二十八項，涵蓋：別名表白名單、實例隔離（別的使用者讀不到）、`#[Computable]` 閘門、驗證契約、pipeline 只含註冊過的動作、LIKE 萬用字元逃逸、`#[Authorize]`、動作參數規格，以及**完整的建立 → 更新 → 刪除一輪**（含 email 重複、別人的 file id 被擋、不存在的 file id）。目前全部通過。

其中兩項是這次搬過來才驗得到的：

- **擁有權是伺服器指派的** —— `user_id` 不從參數來
- **更新走的是伺服器記住的 `editing`** —— 前端沒送 id，所以改不了別人的資料

**還沒驗到**：所有瀏覽器行為（debounce、佇列、焦點、pipeline 執行）。那需要真的開頁面點。

---

## 遷移建議

要把其他模組搬過來的話，順序是：

1. 先抽出「只重畫一小塊」的注入點（跟這次的 `results` 一樣）
2. 把最單純的按鈕搬過去（只有 id 的動作，例如編輯 / 刪除）
3. 再搬有驗證的（表單），這時才會用到 `kind: validation` 的統一處理
4. 有上傳的表單最後搬 —— 先確認送出的是 id 而不是檔案；如果是原生
   `<input type="file">` 直送，那就先接上 FileDrop 再搬

不要一次搬完。每搬一個就跑一次 check script。
