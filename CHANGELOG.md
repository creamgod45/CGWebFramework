# 變更紀錄

格式參考 [Keep a Changelog](https://keepachangelog.com/zh-TW/1.1.0/)。

**還沒發過版，也沒有向後相容承諾** —— 這是實驗性框架，API 會動。以下用開發里程碑分段，日期是該段最後一個 commit 的日期。

---

## 未發行

- **Table 的 Linker 模式**：`Table::linkerNavigation()` 讓表格內的連結、工具列表單與欄位順序改呼叫 Linker（送出目標狀態的 query string），由伺服器回 `render.fragment` 只重畫表格；連結仍保留完整網址。分頁連結改以 `request()` 指定的網址為基準。`/table-demo` 新增 Stateless 與 Stateful 兩個「動態載入表格」範例（需要登入），Stateful 版由伺服器保存狀態與歷史，支援上一步與不帶參數重新載入。
- **日期篩選**：依當下時間會超出 `range()` 的 `presets()` 選項改為停用並標示「超出可選範圍」（網址已選上的保持選取，讓錯誤訊息對得上）。`/table-demo` 的訂單日期改為相對今天，範圍改成 `range('-30d')`，原本固定在 11 月的範圍會讓「最近 7 天」永遠無法使用。
- **修正**：同一頁有多個 `@renderAuto`（或同時送出多個 renderBlade）時，第二個請求會帶著已用過的 render token 而回 422。改為排隊取用 token，下一個請求等上一個回應換發新 token 後才送出。
- **Table 日期篩選**：新增 `DateFilter`（以天為單位）與 `DateTimeFilter`（到分鐘或秒）。接受 Carbon、日期字串、區間字串、時間週期（`-7d`、`+5h`、`1M2w`）與多段時間；`range()` 限制可選範圍（支援多段與相對週期），`presets()` 提供週期快速選項。驗證日期是否存在、起始不晚於結束（`validateOrder(false)` 改為自動對調）、是否落在範圍內與段數上限，驗證失敗時不套用並在控制項下方顯示錯誤。`BaseFilter` 新增 `validate()`，`TableResult` 新增 `filterInputs`／`filterErrors`。
- **Table 進階功能**：欄位群組（`ColumnGroup`）、每列 `colspan`、可拖曳的欄位順序（寫入 URL）、即時欄位切換、`copyable()`、`stickyHeader()`／`stickyFooter()`／`maxHeight()`、以 container query 實作的 `stackOn()` 與 `visibleFrom()`、分組（`Group`）與群組小計、彙總（`Sum`／`Average`／`Min`／`Max`／`Count`／`Formula`，資料庫以聚合查詢計算）、關聯聚合欄位（`counts()`／`sum()`…）、類 Excel 公式欄位（白名單函式，無 eval）、欄位子類別（`ViewColumn`、`ImageColumn`、`TextInputColumn`、`SelectColumn`、`ToggleColumn`）、轉置輸出、`simplePagination()`／`cursorPagination()`（不計算總數）、`reorderable()` 拖曳列排序與 `Table::persistOrder()`、生命週期掛勾 `modifyQueryUsing()`／`afterResolve()`、`resolve()` 取得與渲染無關的結果、`copy()`。新增 `/table-demo` 示範頁與 wiki〈進階 › Table 資料表〉。`Table::columns()` 改為接受 `TableColumnNode`（Column 或 ColumnGroup）。
- **Table 擴充（Filament 風格）**：資料源 adapter 可直接接 Eloquent Model／Builder／Relation、Query Builder、Collection、array 與 Paginator；欄位新增 `searchable()`、受管 `sortable()`、`toggleable()`、`collapsible()` 與 `date`/`money`/`badge`/`boolean` 等格式；新增 `Filter`、`SelectFilter`、`TernaryFilter`。狀態全部走 GET query string，無 JavaScript 可用。傳入 Paginator 時會自動附上分頁導覽。詳見 [Table 文件](docs/Component/table.md)。
- RenderBlade、render token、Stateful 與 Stateless Linker 改用網站專屬路由前綴，舊固定端點已移除。Blade 將三個共用 URL 合併至單一 JSON meta。路由名稱、簽章網址來源及快取遷移步驟見[網站專屬端點](docs/site-endpoints.md)。

## 2026-08-31 — 彈出視窗與步驟卡片

第一次把「一個互動要不要打伺服器」拿出來當設計題目正面回答。

### 新增

- **modal 元件**：中心彈出、左側抽屜、右側抽屜。`@modal` / `@modalOpen` / `@modalClose` 三個 directive + `<x-ui.modal>` 外殼。開關是純客戶端狀態（`@modalOpen` 展開成 `data-state-set`），**打開視窗 0 個請求**。
  `modal.js` 只做屬性做不到的事：兩段式進出場動畫、Esc 與遮罩關閉（`static` 可擋）、焦點移入 / Tab 陷阱 / 關閉後歸還、以計數為準的背景捲動鎖、節點被換掉後的 `sweep()`。
- **比較型狀態綁定** `data-state-is` / `data-state-is-class`：六個運算子（`=` `!=` `>` `>=` `<` `<=`），分號可串多條規則。
  補掉 spec 的已知缺口 #4 —— 在此之前「第 2 步的面板要顯示」得靠伺服器多回一個 `atStep2` 布林，等於把純顯示換成一趟往返。
- **步驟卡片（精靈）**：`<x-ui.wizard-steps>` 頁首 + `data-state-is` 切面板。
- **工單開單精靈做了兩個版本**，畫面一模一樣，差別只有一顆按鈕：
  - 伺服器版 `data-linker-call="next"` —— 逐步驗證，進度與草稿在伺服器
  - 本地版 `data-state-set="step=2"` —— 送出前不連線，一次 `quickSubmit()`
- **決策書** [docs/Linker/decision-wizard-state.md](docs/Linker/decision-wizard-state.md)：什麼時候值得一趟往返。判準是「這一步要問的問題，前端答不答得出來」，不是「這是不是一個步驟」。
- **文件** [docs/Modal/README.md](docs/Modal/README.md)：modal 用法教學。
- 工單模組補完：`form` / `detail` / `results` / `page` partial（原本是空檔案）、`TicketLinker` 的 `filter` / `next` / `submit` / `restart` / `quickSubmit`。
- 測試：`TicketWizardTest`（步驟守衛、回頭改值覆蓋草稿、兩個版本的送出）、`TicketPageTest`（三種 variant 都渲染、越權讀取被擋）。

### 修正

- **`TicketPolicy` 全部回 `true`。** `/render-blade` 是公開路由、`mode=detail` 收前端送的 id，等於任何登入者都讀得到別人的工單。改成開單者或被指派的處理者。
- **`Ticket::scopeMatching()` 查 `subject` 欄位**，實際欄位是 `title` —— 任何關鍵字搜尋都會丟 `no such column`。
- `pages/ticket/view` 用 `$issue`，controller 沒有傳任何東西。
- `TicketFactory` 寫入不存在的 `type` 欄位，缺 `product` / `category` / `status`。
- `TicketViewComposer` 未登入分支寫成 `issueFilters`。

### 新增（安全）

- **來源網址白名單。** 元件可以宣告 `allowsRefererUrls()`，限制自己只能從哪幾頁被呼叫。斜線開頭比路徑（吃萬用字元），其餘比路由名稱（拿 Referer 的路徑反解，所以帶參數的明細頁不用寫死 id）。要整條自己決定就覆寫 `allowsRefererUrlHandler()`。
- **強度寫在文件裡，不含糊**：擋得住「別的網站把端點嵌進去用」（瀏覽器不讓頁面偽造 Referer 的 host），擋不住 curl。它是縮小暴露面，不是授權 —— 把關仍然是 `#[Computable]` / `#[Authorize]` / policy。
- 派發順序改成 **來源 → 暴露 → 授權 → 驗證 → 執行**。來源排最前面，否則 `unknown_method` 與 `referer` 的訊息差異就是一份方法名字典。
- `config/linker.php` 兩個開關：`strict.referer`（總開關，預設 `true`）與 `strict.require_referer`（連沒有 Referer 標頭都拒絕，預設 `false` —— `Referrer-Policy: no-referrer` 與企業代理都會讓標頭消失，開了會誤殺真實使用者）。
- **沒宣告白名單 = 不設限**，既有元件不會一升級就全掛；`linker:list` 那張表多一欄，沒宣告的標「不設限」。
- 四個正式元件都宣告了：`customer.*` / `ticket.*` / `issue.*` / `admin.issue.*`。用模組層級的萬用字元是因為 `render.page` 動作**不推 history**，伺服器換頁後網址列會停在舊頁，寫死單一頁名會把換頁後的呼叫全部擋掉。
- 被擋的呼叫寫 `Log::warning`（元件、Referer、白名單、IP）。這種規則失敗的症狀是「按了沒反應」，沒紀錄就查不出是白名單漏寫還是真的被擋。

### 新增（開發工具）

- **`LinkerServiceProvider`**：Linker 的兩張註冊表（元件別名、動作）從 `AppServiceProvider` 搬出來自己一個 provider。那兩張表就是這套機制的全部攻擊面 —— 對應到一個檔案，稽核時不用在幾百行裡面找。兩張都改成 array literal（`LinkerRegistry::registerMany()` / `LinkerAction::defineMany()`），是兩個看得完的區塊而不是十幾行方法呼叫。`@linker` 與 `@linkerBind` 也一起搬過去。
- **`php artisan make:linker Order`**：從 stub 建元件，並把別名寫進 provider。
- **`php artisan make:linker-action ui.spinner target:string on:bool?`**：**同時**寫 PHP 的參數規格與 `actions.js` 的實作骨架。「新增能力要動兩個檔案」這個摩擦力保留 —— 指令只是確保兩邊一次寫對，漏一邊的症狀是執行期才在 console 看到「沒有註冊的動作」。
- **`php artisan linker:list`**：把兩張表印出來，並檢查 PHP ↔ JS 一對一，對不上回非零離開碼（可掛 CI）。`--methods` 會列出每個元件的 `#[Computable]` 方法、收哪些參數、有沒有 `#[Authorize]`。
- `LinkerAction::define()` 現在**在註冊當下**檢查型別。之前打錯型別會安靜成功，然後每次呼叫都失敗在「參數 target 應該是 strig」—— 訊息裡有錯字，但沒人會想到問題出在註冊那一行。
- 兩支 `make:` 指令都不做自動掃描：那會讓「哪些東西被暴露」失去單一答案。寫入位置靠檔案裡的標記註解定位，標記不見就印出該貼的那一行，不猜位置。

### 效能

- **View composer 的綁定拿掉 `pages.*.index`。** composer 是「每個 view 渲染一次」，不是「每個請求一次」；五個模組都是 `pages.X.index` → `@include partials.X.list` → `@include partials.X.results`，三個名稱全綁上去就跑三次 `compose()`，而 `compose()` 裡有分頁查詢。index 自己不用那些資料、而且一定會 include list，綁它純粹是白跑。
  `partials.X.list` 與 `partials.X.results` 保留 —— render-blade 會直接渲染它們（`mode=list` / `mode=results`），那條路不經過 index。
- **`TicketViewComposer` 不再供應 `customers` 與 `ticketCategories`。** 兩個都是從問題單抄過來的死資料：`tickets` 沒有 `customer_id`，篩選列也沒有分類下拉。
- 合起來，工單列表頁碰 `tickets` 的查詢從 6 降到 4，另外少掉 3 個客戶查詢。
- `ViewComposerBindingTest` 兩頭擋住：綁回 index 會被抓到，拿掉 list / results 的綁定也會被抓到。

### 變更

- **`linker.js` 失敗時也跑 pipeline**（起始狀態為已失敗，只有 `catch` / `always` 執行）。
  在此之前 `LinkerResponse::catch()` 是**永遠跑不到的死程式碼**，而它是「驗證沒過，把畫面拉回出錯那一步」唯一的表達方式 —— 少了它，錯誤訊息會畫在 `hidden` 的面板裡，使用者只看到「按了沒反應」。全專案原本無人使用，行為不變。
- `Ticket` 加上 product / category / status 的 enum cast（與問題單共用同一組 enum）。
- `partials.ticket.form` 從 view composer 清單移除 —— 精靈的資料全來自 enum，綁上去只會讓每次重畫都多跑一次列表的分頁查詢。

---

## 2026-08-28 — Linker 全面套用

通信層從「客戶頁的實驗」變成整個應用的預設寫法。

### 新增

- **問題單模組**：使用者端與管理端兩條路由、兩個 controller、兩個 Linker 元件 —— 兩邊看得到的資料與可用動作不同，混在一起就會變成到處 `if`。狀態機（誰能把單改成什麼狀態）只有伺服器讀得到。
- 問題單的往返訊息，含內部備註（開單者看不到）。
- **分頁器接管換頁**：`components/pagination/render-blade` 取代 Laravel 內建那份。內建的 href 基準是「當前請求的網址」，片段重畫時當前請求是 `POST /render-blade`，連結會變成 `/render-blade?page=2` → 405。
- **`@linkerBind`**：一個元素掛多組觸發（打字時預查、離開欄位才送出）。事件名、方法名、型別、重複綁定在 Blade 渲染時就丟例外 —— 手寫 JSON 的話錯字的症狀是「按了沒反應」。
- linker 實例可以放獨立的 cache store（`LINKER_CACHE_STORE`），`php artisan cache:clear` 才不會把進行中的流程一起清掉。
- OpenTelemetry 追蹤與 OpenObserve RUM。
- Ticket 模組與 Filament 後台資源。
- HTML 壓縮與 render-blade 的回歸檢查腳本。

### 修正

- **linker 的命名空間改在綁定當下解析。** 回應回來時元素常常已經不在 DOM 上（佇列裡的第二個呼叫，前一個 pipeline 剛把它的容器換掉），對脫離的節點 `closest()` 一定找不到祖先，於是每次呼叫都噴「不在任何物件裡面」。授權本來就該在綁定時決定 —— 那時模板還是真相。
- `@renderBlade` 的 page 模式要推 history，否則畫面換了網址沒換：重整回到舊頁、上一頁失效、複製網址給別人看到的是另一個畫面。
- linker 觸發落在物件外導致 `state:write` 被拒絕（掛載點與物件是兩件事，兩個都要包到）。
- 指派收不到 `user`（JSON 形式的參數是死的，欄位要送自己的值得配 `data-linker-value`）、附件收不到 `files`（`name[]` 要收成陣列，否則五個附件只剩一個）。
- 刪除的二次確認接回 notify callout。
- 附件只有檔名，沒有預覽與下載網址。
- 建立模式的客戶下拉是空的（表單有兩個入口，只有一個傳 `customers`，而 `?? collect()` 靜靜吞掉）。

---

## 2026-08-27 — Linker 通信層

### 新增

- **`LinkerComponent`**：用 PHP 寫互動，前端不寫業務邏輯也不寫錯誤處理。
  - 只有標了 `#[Computable]` 的 public 方法存在於前端的世界
  - 沒有 `#[Validate]` 的方法**收不到任何參數**（忘記寫規則的後果是功能不動，不是未驗證的輸入進到業務邏輯）
  - 派發順序刻意是暴露 → 授權 → 驗證 → 執行：授權在驗證之前，「沒權限」不該因為參數格式錯而變成 422
- **具名動作表**：伺服器不送 JS，送的是「呼叫哪一支具名動作」。實作在 `resources/js/linker/actions.js`，參數規格在 `AppServiceProvider`，兩邊一對一。**沒有 eval**，CSP 不需要 `unsafe-eval`。
- **統一的失敗形狀**：六種 `kind`，前端只有一個 handler。這是整套設計省下最多程式碼的地方 —— 比 RPC 本身多。
- 客戶頁的建立 / 更新 / 刪除全部搬到 Linker，包含頭像（表單送的是 FileDrop 完成後的 file id，不是檔案本身）。

---

## 2026-08-19 — 客戶端狀態存放區

回答「整段換掉 `innerHTML`，使用者操作到一半的狀態怎麼辦」。

### 新增

- **`state.js`**：純記憶體 key-value，只活在這個分頁的這一次載入。
  刻意不碰 storage —— 理由不是實作省事，是語意：只要寫進 storage，重新整理就會留下來，而這裡要的正是「重整即丟」。丟棄寫明在 `pagehide` 與 bfcache 還原上，不是靠變數自己消失。
- **`renderObject.js`**：宣告式授權邊界。`@renderObject('name', ['render', 'state:read', 'state:write'])` —— 沒列的動作一律拒絕，名稱同時是狀態的命名空間，所以同一份模板放兩次不會互相蓋。
- **`stateBind.js`**：`data-state-bind` / `-text` / `-show` / `-class` / `-set` / `-toggle` / `-init`。
  插入片段後自動重新掃描並綁定，退訂靠「掃到 `isConnected === false` 就退」—— 不需要呼叫端配合，也就不會有人忘記。
- 計算機 demo（`/calculator-demo`）與 Notebook 小筆記模組，把設計撞出洞來。
- 入門指南與規格書：[docs/RenderBlade](docs/RenderBlade/README.md)。

### 修正

- 建立標籤時 `user_id` 被 mass assignment 丟掉。
- 篩選重載把整頁選單塞進片段、根節點自我巢狀、`@lang` 未逃逸。

---

## 2026-08-18 — renderBlade

### 新增

- **`renderBlade`**：向伺服器要一段 Blade 片段並放進畫面，四種放置方式（`components` / `isolated` / `toast` / `page`）。
  插入後做三件事，這是「載入後 JS 仍能運作」的關鍵：重建 `<script>` 節點（`innerHTML` 塞進去的 script 瀏覽器不會執行）、重新綁 `data-cg-event`、重新綁 `data-state-*`。
- 一次性 CSRF token 池（`/render-blade` 是公開路由，授權每個 controller 自己做）。
- **FileDrop**：分塊上傳元件。JSON 傳不了檔案，所以走自己的協定；上傳完成後的 file id 是純量，可以走一般通信層。
- `RenderAttributes` 屬性產生器。自己組屬性字串走 `e()` —— 不用 `ComponentAttributeBag`，它的 `__toString()` 是 JS 風格的反斜線逃脫，HTML parser 不認，遇到 `"` 就結束屬性。

---

## 2026-08-17 — 專案起點

Laravel 13 骨架、認證、選單、多語系。
