# 問題單的設計決策

每一條都寫「選了什麼、放棄了什麼」。實作對照 [README.md](README.md)。

---

## 1. 為什麼是兩個 Linker 元件而不是一個

一個元件加 `if ($isAdmin)` 也能動。不這樣做的理由不是潔癖，是**攻擊面要看得見**：

```php
// 想知道管理員能做什麼，就是這個檔案的 #[Computable] 清單
grep Computable app/Http/LinkerComponents/IssueAdminLinker.php
```

混在一起的話，「哪些人能做什麼」會散進每個方法內部的 if 裡，稽核時得把每支方法讀完。分開之後，兩個元件的暴露面是兩份互不重疊的清單。

代價：`filter` 這種相似的方法會出現兩次。可接受 —— 它們的查詢範圍本來就不同（一個 `reportedBy()`，一個全部）。

**檢查腳本有驗這條**：使用者端的元件叫 `bulkDelete` 會拿到 `policy`。

---

## 2. 業務規則放 Service，不放 Linker

`IssueService` 是唯一寫 `issue_revision` 的地方，也是唯一決定狀態轉移合不合法的地方。

理由：使用者端與管理端都要改狀態。規則寫在元件裡的話，第二個元件會複製貼上，然後兩邊慢慢長歪 —— 通常是管理端多了一條捷徑，然後那條捷徑變成漏洞。

Linker 元件只做三件事：收參數、問 Service、組回應。

---

## 3. 處理者與接手者是兩個欄位

| | 處理者 `handler_id` | 接手者 `pivot_issue_assignee` |
|---|---|---|
| 數量 | 一個 | 多個 |
| 語意 | 現在歸誰（責任） | 有誰參與過（歷史） |
| 轉單時 | 換人 | 前一個人**留著** |

合成一個欄位的話，「我處理過哪些單」在轉單之後就查不到了 —— 對客服的績效與交接都是必要資訊。

`IssueService::assignHandler()` 換人時會把新舊兩個都 `syncWithoutDetaching` 進接手者，所以歷史是自動累積的，不用呼叫端記得。

---

## 4. 狀態機在伺服器，模板只是投影

```php
enum IssueStatus: string {
    public function allowedForReporter(): array { … }   // 開單者能走的路
    public function allowedForHandler(): array { … }    // 處理者能走的路
}
```

模板照 `allowedForReporter()` 長出按鈕，送出時 `IssueService::transition()` 再用**同一份規則**驗一次。

這是「把 UI 當提示，把伺服器當真相」的實作：

- 模板少列一個按鈕 → 功能少一個，不會出事
- 前端多送一個狀態 → 被擋下，回 `service` kind

之所以能這麼乾脆，是因為 Linker 的模型是 **RPC + 伺服器端狀態**：沒有屬性往返，前端手上沒有任何「伺服器會照單全收」的欄位。

### 為什麼不做通用狀態機

只有五個狀態、兩張轉移表，寫成兩個 `match` 比引進一個狀態機套件清楚。等到轉移規則需要條件（例如「金額超過 X 要主管核可」）再說 —— 那時候要的是流程引擎，不是 enum。

---

## 5. 編輯紀錄獨立成表

不塞 JSON 欄位的理由：要能回答「這個欄位被誰改過幾次」。那是查詢，不是顯示。塞 JSON 就只能整包撈出來在 PHP 裡爬。

兩個細節：

- **只記真的變了的欄位**（`$issue->getDirty()`）。全記的話，「按了儲存但沒改」會把紀錄洗掉。
- **`user_name` 是快照**。人被刪掉之後 `user_id` 變 null，但稽核紀錄要能獨立存在。
- **排序帶 id**：`created_at` 是秒級精度，同一秒內寫兩筆就順序不定，畫面上的「最新一筆」會跳。這是檢查腳本抓到的 —— 連續兩次儲存剛好落在同一秒。

---

## 6. 附件走既有的 file 表

不新建一張 `issue_attachment`：FileDrop 已經有完整的上傳、分塊、擁有權、清理流程。中間表只存關聯。

跟客戶頭像的差別：頭像會 **claim**（把檔案搬進模組自己管的路徑、刪掉 file 記錄），附件**不 claim** —— 附件的生命週期就跟著 file 走，單被刪時 pivot cascade，檔案本身仍歸使用者。

安全點在 `IssueService::syncFiles()`：前端送的 id **不可信**，只收 `user_id` 相符的。不合的直接被濾掉，不丟例外 —— 這是使用者可能無意觸發的情況（換帳號後貼舊的表單），不該炸給他看。

---

## 7. 單號與 id 分開

`code`（`ISS-000123`）給人看，`id` 給系統用。

- 單號會出現在信件、電話、截圖裡 → 要穩定、好念、好搜尋
- id 會出現在網址與參數裡 → 只要唯一

產生方式是「目前最大 id + 1」而不是 `count()`：刪過的單不該讓號碼重複。併發下可能撞號，靠 `unique` 索引接住，撞到就重算重試三次。用 SELECT 再 INSERT 只是把窗口變小，擋不住。

---

## 8. 產品與問題種類用 enum，不是資料表

它們會出現在權限判斷與統計分組裡，改動應該走發版而不是讓人在後台隨手新增。

反例：如果哪天「產品線」需要有負責人、SLA、可見範圍，那它就變成實體，該進資料表。屆時 enum → 表的遷移很直接，反過來難。

---

## 9. 篩選條件走 query string，不走 session

兩條路徑（正常導頁、render-blade）共用同一個來源。render-blade 送的是 POST params，由 controller 的 `bridgeFilters()` 搬進 query。

放 session 的話會有：跨分頁互相蓋、上一頁行為不直覺、分享網址時對方看到的不是同一份清單。

---

## 10. 這個模組沒有寫的東西

| 沒寫 | 因為 |
|---|---|
| 錯誤處理 JS | Linker 的統一失敗契約已經處理（`validation` / `policy` / `service` …） |
| 送出後重載列表 | 伺服器回 `render.fragment` 動作 |
| 表單狀態清理 | 伺服器回 `state.clear{scope:'issueForm'}` |
| API 路由 / JsonResource | 只有 linker 的單一端點 |
| 前端驗證規則 | 規則只有伺服器一份，錯誤回來會自己畫到欄位上 |

唯一的模組級 JS 是表格勾選（[`Events/issueAdmin.js`](../../resources/js/Events/issueAdmin.js)），理由見 [admin-table.md](admin-table.md)。

---

## 11. 已知的取捨

| 項目 | 現況 | 什麼時候要改 |
|---|---|---|
| 沒有留言 / 對話串 | 用「編輯描述 + 編輯紀錄」代替 | 要多人往返討論時就該有 comment 表 |
| 沒有通知 | 指派、狀態變更都不發信 | 接上 notification 即可，`IssueService` 是唯一的觸發點 |
| 沒有 SLA / 到期時間 | — | 要做的話是 `issue` 加欄位 + 排程 |
| 附件沒有刪除介面 | 只能新增 | pivot 有了，補一個 `#[Computable]` 即可 |
| 附件網址是公開的 | 走 public disk，拿到連結就下載得到 | 要私有得改簽章網址或 controller 代理。這是既有檔案模組的行為，不是問題單引入的 |
| 指派下拉列出全部使用者 | `IssueAdminViewComposer` 沒有過濾 | 要限制成客服團隊就在那裡加條件（例如只列有 support 角色的） |
| 管理端沒有「我的單」快捷 | 有 handler 篩選器 | 加一個預設篩選就好 |
| 批次動作上限 200 | `#[Validate(['ids' => 'max:200'])]` | 要更多就得改成佇列，同步做會逾時 |
