# 問題單（Issue）

第一個**完整**用 renderBlade + Linker + 客戶端狀態三層寫成的模組。兩個畫面：使用者開單追蹤，管理員批次處理。

- [design.md](design.md) — 設計決策：為什麼是這些表、這些邊界、這些狀態
- [admin-table.md](admin-table.md) — 管理端表格：三種狀態怎麼分工、bulk / record action 怎麼做
- 回歸檢查：`php artisan test tests/Feature/Regression/IssueRegressionTest.php`

先看這裡的全貌，再看那兩份。

---

## 1. 這個模組長什麼樣

| 畫面 | 路由 | 元件 | 誰能用 |
|---|---|---|---|
| 使用者端 | `/issue/index`、`/issue/view/{issue}` | `IssueLinker` | 所有登入者，只看得到自己開的單 |
| 管理端 | `/admin/issue` | `IssueAdminLinker` | 管理員 |

欄位：產品、問題種類、客戶、附件、問題描述、處理者、接手者（多個）、編輯紀錄、往返訊息（含內部備註）。

**模組級 JavaScript 只有一支** —— [`Events/issueAdmin.js`](../../resources/js/Events/issueAdmin.js)，而且只做一件事：把表格勾選的陣列塞進批次動作的參數。其餘互動（篩選、排序、分頁、開單、編輯、狀態轉移、單列指派）全部是屬性。

---

## 2. 三層怎麼分工

```mermaid
flowchart LR
    subgraph 瀏覽器
        A["模板屬性<br/>data-linker-* / data-state-*"]
        S[("客戶端狀態<br/>勾選、篩選欄的值")]
        R["renderBlade<br/>HTML 運輸"]
    end

    subgraph 伺服器
        L["IssueLinker / IssueAdminLinker<br/>#[Computable] 方法"]
        V["IssueService<br/>業務規則 + 編輯紀錄"]
        C["IssueController / IssueAdminController<br/>只渲染片段"]
        D[("issue / issue_revision<br/>pivot_issue_*")]
    end

    A -->|"呼叫 + 參數"| L
    L --> V --> D
    L -->|"data"| S
    S -->|"data-state-* 上畫"| A
    L -->|"pipeline: render.fragment"| R
    R -->|"要 HTML"| C
    C --> D
    R -->|"插入"| A

    style S fill:#4f46e5,color:#fff
    style D fill:#0f766e,color:#fff
```

一句話版本：**Linker 決定「發生什麼」，renderBlade 負責「HTML 從哪來」，狀態層負責「畫面上記得什麼」。**

---

## 3. 使用者端

### 開單

```blade
<form class="issue-form" @renderObject('issueForm', ['render', 'state:read', 'state:write'])>
    <input name="subject" data-state-bind="subject">
    <select name="product" data-state-bind="product">…</select>
    @fileDrop('files', fn ($d) => $d->multiple(5)->auto())

    <button type="button" data-linker-call="save" data-linker-args="form">送出</button>
</form>
```

送出時 `data-linker-args="form"` 會把整份表單收成 JSON。**附件不是檔案本身** —— FileDrop 早就把位元組傳到 `/file-drop/complete` 了，表單裡留的是 file id。

伺服器端：

```php
#[Computable]
#[Validate(['subject' => 'required|string|max:160', /* … */])]
public function save(array $args): LinkerResponse
```

驗證沒過就回 `kind: validation`，前端統一的 handler 把錯誤畫到對應欄位 —— 這個模組沒有寫任何錯誤處理程式碼。

### 狀態：規則在伺服器，模板只是把它畫出來

```blade
@foreach($issue->status->allowedForReporter() as $target)
    <button data-linker-call="changeStatus"
            data-linker-args='{"id": {{ $issue->id }}, "status": "{{ $target->value }}"}'>
        {{ $target->label() }}
    </button>
@endforeach
```

按鈕是照 `IssueStatus::allowedForReporter()` 長出來的，而**同一份規則在送出時會再驗一次**（`IssueService::transition()`）。前端硬送 `closed` 會拿到 `service` kind 的失敗 —— 檢查腳本有驗這一條。

開單者能走的路只有兩條：補資料（回到待處理）、確認關單。想把單改成「處理中」得是處理者。

### 往返訊息

明細頁有對話串。開單者、處理者、接手者都能回覆（結案後不行，由 policy 擋）：

```blade
@can('comment', $issue)
    <textarea data-state-bind="body"></textarea>

    @can('viewInternal', $issue)
        <label><input type="checkbox" data-state-bind="internal"> 內部備註</label>
    @endcan

    <button data-linker-call="reply"
            data-linker-args="body,internal"
            data-linker-extra='{"id": {{ $issue->id }}}'>送出回覆</button>
@endcan
```

**內部備註**只有處理端看得到 —— 過濾在查詢層（`comments()->visibleTo()`），不是模板的 `@if`。開單者就算把 `internal` 送成 `true` 也會被伺服器擋下。

回覆還會順手推進狀態：處理端回覆待處理的單 → 處理中；開單者回覆等待回覆的單 → 處理中。

### 編輯紀錄

每次 `save()` 只記**真的變了**的欄位：

```
王小明  2026-08-28 14:02
  主旨：舊的主旨 → 改過的主旨
  狀態：待處理 → 處理中
```

「按了儲存但什麼都沒改」不留紀錄 —— 否則紀錄會被洗版，之後沒人想看。改動者的名字是**快照**，人被刪掉之後仍然看得到是誰改的。

---

## 4. 管理端

完整說明在 [admin-table.md](admin-table.md)，這裡只給輪廓：

| 功能 | 怎麼做 |
|---|---|
| 篩選 | `data-linker-call="filter"` + debounce |
| 排序 | 表頭 `data-linker-call="sort"`，欄位有白名單，方向記在伺服器 |
| 分頁 | `data-linker-call="page"`，**不是 `<a href>`** —— 整頁導向會沖掉勾選 |
| 單列指派（record action） | 下拉 `data-linker-call="assign"` |
| 單列狀態（record action） | 按鈕列，畫的是伺服器認為現在允許的轉移 |
| 批次動作（bulk action） | 勾選存客戶端狀態，送出時由唯一那支 JS 組成 `ids` 參數 |

批次動作的關鍵：**伺服器對清單裡的每一張單重新過 policy**，擋下來的算「跳過」而不是整批失敗，回傳「完成 N 筆、跳過 M 筆」。

---

## 5. 資料表

```mermaid
erDiagram
    users ||--o{ issue : "開單 user_id"
    users ||--o{ issue : "處理 handler_id"
    customer ||--o{ issue : "customer_id"
    issue ||--o{ issue_revision : "編輯紀錄"
    issue }o--o{ users : "pivot_issue_assignee 接手者"
    issue }o--o{ file : "pivot_issue_file 附件"
```

| 表 | 用途 |
|---|---|
| `issue` | 單本體。`code`（給人看的單號）與 `id` 分開 |
| `issue_revision` | 誰在什麼時候把哪個欄位從 A 改成 B |
| `pivot_issue_assignee` | 接手者（多個） |
| `pivot_issue_file` | 附件，指向既有的 `file` 表 |

**處理者與接手者是兩件事**：處理者是「現在歸誰」（一個，責任歸屬），接手者是「有誰參與過」（累積）。轉單時前一個處理者會自動留進接手者 —— 否則「我處理過哪些單」查不到。

---

## 6. 安全邊界

| 風險 | 處理 |
|---|---|
| `renderBlade` 路由可由訪客呼叫 | 兩個 controller 第一行都 `abort_unless(auth())`；管理端再過 `Gate::authorize('viewAdmin')` |
| 客戶欄位掛到別人的客戶 | `save()` 檢查客戶屬於自己（寫入型 IDOR） |
| 附件掛別人的檔案 | `IssueService::syncFiles()` 只收 `user_id` 相符的 file id |
| 前端硬送狀態 | `IssueService::transition()` 走 `canTransitionTo()`，規則只在伺服器 |
| 批次動作送別人的 id | 每一張單重新過 policy |
| 排序欄位注入 | 白名單，不合就落回 `updated_at` |
| 使用者端叫管理端的方法 | 兩個元件分開，`#[Computable]` 各自獨立 |
| 管理入口出現在每個人的選單 | 管理端路由名稱不放在 `issue.*` 底下 —— `MenuViewComposer` 會把該前綴的無參數 GET 自動變成子選單 |

---

## 7. 管理員怎麼判定

`IssuePolicy::isAdmin()`：

1. `User` 有 `hasRole()`（spatie/laravel-permission）就用角色，名稱看 `config('issue.admin_role')`
2. 沒有的話退回 `config('issue.admin_ids')` 白名單

```dotenv
ISSUE_ADMIN_ROLE=admin
ISSUE_ADMIN_IDS=1,7
```

兩段式是為了讓功能在還沒接角色機制的資料庫上也跑得起來。正式環境應該用角色。

---

## 8. 驗證

```bash
php artisan test tests/Feature/Regression/IssueRegressionTest.php
```

二十六項，**全部通過**。驗的是設計承諾而不是實作細節：狀態機在伺服器、暴露面不重疊、批次動作逐張過 policy、IDOR、編輯紀錄只記有變的、排序白名單、模板的觸發都在邊界內。

管理端那段會**暫時把測試使用者加進白名單**（只改記憶體裡的 config），跑完再收回並確認「收回之後立刻被擋」。

**還沒驗到**：瀏覽器行為（勾選、debounce、批次送出、FileDrop 上傳）。那需要真的開頁面點。
