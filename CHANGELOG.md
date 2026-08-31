# 變更紀錄

格式參考 [Keep a Changelog](https://keepachangelog.com/zh-TW/1.1.0/)。

**還沒發過版，也沒有向後相容承諾** —— 這是實驗性框架，API 會動。以下用開發里程碑分段，日期是該段最後一個 commit 的日期。

---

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
