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
| 422 錯誤畫到欄位（`renderErrors`，每個模組各自呼叫） | `kind: "validation"` → linker.js 統一處理 | 每個模組不再各寫一次 |

`customerSave` / `customerView` / `customerIndex` **維持原樣**，理由在下面。

---

## 改了哪些檔案

**新增**

```
app/Http/LinkerComponents/CustomerLinker.php     業務方法（search / checkEmail / edit / reset / save / remove）
resources/views/partials/customer/results.blade.php   從 list 抽出來的結果清單
scripts/linker-check.php                          回歸檢查（不需要瀏覽器）
```

**修改**

```
resources/views/partials/customer/list.blade.php  變成外殼：@linker 掛載點 + 搜尋列 + 注入點
resources/views/partials/customer/results.blade.php  編輯/刪除按鈕改成 data-linker-call
app/Http/Controllers/CustomerController.php       加 mode=results；standalone 改看 $method
app/Http/ViewComposers/CustomerViewComposer.php   加關鍵字篩選
```

---

## 三件順手修掉的舊帳

1. **`standalone` 寫死。** `mode=list` 原本一律回「含選單列的整頁」，用 `components` 模式取的話會在元件裡長出第二個頁首。改成看 `$method`。這是 Notebook 那邊實測撞過的同一個坑。

2. **注入點與掛載點重疊。** 原本整個列表是一塊，搜尋要重畫就會把自己包進自己。拆成 `list`（外殼 + 搜尋列）與 `results`（只有清單），只重畫後者。

3. **重畫吃掉焦點。** 承上：搜尋框留在原地，打字時游標不會跳。

---

## 刻意沒改的部分

### 儲存仍走傳統表單 POST

客戶表單有**頭像檔案**，走的是 FileDrop 的分塊上傳。Linker 的 `args` 是 JSON，傳不了檔案。

`CustomerLinker::save()` 有寫，但這一頁沒有用它 —— 它是同一份業務的 linker 版本，適用於沒有檔案欄位的表單。要把整個表單搬過來，得先決定「FileDrop 完成後把 file id 當一般參數送」這條路，那是另一個題目。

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
    L->>C: POST /linker/call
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
docker exec filament-test-case php scripts/linker-check.php
```

二十一項，涵蓋：別名表白名單、實例隔離（別的使用者讀不到）、`#[Computable]` 閘門、驗證契約、pipeline 只含註冊過的動作、LIKE 萬用字元逃逸、`#[Authorize]`、動作參數規格。目前全部通過。

**還沒驗到**：所有瀏覽器行為（debounce、佇列、焦點、pipeline 執行）。那需要真的開頁面點。

---

## 遷移建議

要把其他模組搬過來的話，順序是：

1. 先抽出「只重畫一小塊」的注入點（跟這次的 `results` 一樣）
2. 把最單純的按鈕搬過去（只有 id 的動作，例如編輯 / 刪除）
3. 再搬有驗證的（表單），這時才會用到 `kind: validation` 的統一處理
4. 檔案上傳留在最後，或永遠留在傳統表單

不要一次搬完。每搬一個就跑一次 check script。
