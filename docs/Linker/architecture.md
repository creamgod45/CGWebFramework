# Linker 架構書

精確定義。概念與教學看 [README.md](README.md)。

本文描述**目前程式碼的實際行為**。尚未實作的列在最後一節。

---

## 1. 設計決策

| 決策 | 選了什麼 | 放棄了什麼 |
|---|---|---|
| Transport mode | 元件用 `static mode()` 宣告 Stateful 或 Stateless；預設 Stateful | 由頁面或呼叫端臨時選模式 |
| 狀態位置 | Stateful 放 Cache；Stateless 不保存 Linker state | 把元件 state 往返瀏覽器 |
| 呼叫模型 | **RPC 業務呼叫** | 屬性同步 → 呼叫面 = 標了 `#[Computable]` 的方法數 |
| 綁定方向 | **單向：伺服器 → DOM** | 雙向 → 沒有迴圈、沒有焦點爭奪、沒有游標跳動 |
| 伺服器驅動瀏覽器 | **具名動作表** | eval → CSP 不需要 `unsafe-eval`；能力可列舉 |
| 回傳內容 | **資料 + 動作**，不回 HTML | HTML diff → 與 renderBlade 職責不重疊 |
| 元件定址 | **別名表** | 類別名 → 前端不知道命名空間結構 |

---

## 2. 元件與檔案

| 元件 | 檔案 |
|---|---|
| Stateful 端點 | [`LinkerController`](../../app/Http/Controllers/LinkerController.php)、[`LinkerRequest`](../../app/Http/Requests/LinkerRequest.php) |
| Stateless 端點 | [`StatelessLinkerController`](../../app/Http/Controllers/StatelessLinkerController.php)、[`StatelessLinkerRequest`](../../app/Http/Requests/StatelessLinkerRequest.php) |
| 基底 | [`LinkerComponent`](../../app/Http/LinkerComponents/LinkerComponent.php) |
| 回應 | [`LinkerResponse`](../../app/Support/Linker/LinkerResponse.php) |
| 別名表 | [`LinkerRegistry`](../../app/Support/Linker/LinkerRegistry.php) |
| 動作表 | [`LinkerAction`](../../app/Support/Linker/LinkerAction.php) |
| 實例狀態 | [`InstanceStore`](../../app/Support/Linker/InstanceStore.php) |
| Stateless capability | [`StatelessLinkerToken`](../../app/Support/Linker/StatelessLinkerToken.php) |
| 掛載屬性 | [`LinkerAttributes`](../../app/Support/Linker/LinkerAttributes.php) + `@linker` / `@linkerBind` directive |
| 屬性標記 | `#[Computable]` / `#[Validate]` / `#[Authorize]` |
| 前端 | [`linker.js`](../../resources/js/linker.js)、[`linker/actions.js`](../../resources/js/linker/actions.js) |

前端兩支都**不掛 `window`**，也不含業務邏輯。

---

## 3. Wire format

### 3.1 請求

兩個端點都用 `POST`、JSON、`X-CSRF-TOKEN`、同來源 session credentials。

下列 `{prefix}` 代表該網站的確切前綴。路由名稱與頁面設定格式見[網站專屬端點](../site-endpoints.md)。

Stateful 使用 `POST /{prefix}/linker`（`linker.call`）。網址由共用 JSON meta 提供。

```json
{
  "component": "customer",
  "instance": "9f2c8b1e-…",
  "rev": 3,
  "method": "search",
  "args": { "keyword": "王" }
}
```

| 欄位 | 規則 |
|---|---|
| `component` | 別名，`^[a-z][a-zA-Z0-9]*$`，必須在 `LinkerRegistry` |
| `instance` | uuid，必須在 `InstanceStore` 且屬於這個使用者、這個別名 |
| `rev` | 樂觀鎖版本號，要跟伺服器目前的值一致 |
| `method` | `^[a-zA-Z][a-zA-Z0-9]*$`，必須是 public 且標了 `#[Computable]` |
| `args` | 陣列，內容由方法的 `#[Validate]` 決定。**沒有 `#[Validate]` 的方法收不到任何參數** |

Stateless 使用 `POST /{prefix}/linker/stateless/{alias}/call?user=…&absolute_expires_at=…&expires=…&signature=…`（`linker.stateless.call`）。簽章網址取自掛載點的 `data-linker-url`。

```json
{
  "method": "calculate",
  "args": {
    "amount": 12,
    "request_id": "305841a8-472f-4ad8-bb62-84b91e39f337"
  }
}
```

Stateless 不送 `component`、`instance`、`rev`。alias 只取自已簽章的 route；`args.request_id` 是可選業務冪等鍵，由各方法自己的 `#[Validate]` 定義，transport 不替它驗證或保存結果。

### 3.2 成功

```json
{
  "ok": true,
  "data": { "matchCount": 12, "hasKeyword": true },
  "pipeline": [
    { "fn": "render.fragment", "args": { "target": "#list", "name": "App\\…", "params": {} }, "on": "then" }
  ],
  "instance": "9f2c8b1e-…",
  "rev": 4
}
```

Stateful 成功回新 `rev`。Stateless 成功或已授權的 validation failure 可回新 `url`，前端會換掉掛載點舊 URL；它不回 instance/rev。

`data` 的每個 key 會寫進**該元素所屬 render-blade 物件**的狀態命名空間，由既有的 `data-state-*` 上畫。

### 3.3 失敗

```json
{
  "ok": false,
  "kind": "validation",
  "message": "有欄位需要修正。",
  "errors": { "email": ["這個電子信箱已經被使用"] },
  "data": {},
  "pipeline": [
    { "fn": "state.set", "args": { "scope": "ticketQuickWizard", "key": "step", "value": 2 }, "on": "catch" }
  ],
  "instance": "9f2c8b1e-…",
  "rev": 3
}
```

失敗**也會跑 pipeline**，但起始狀態是「已失敗」，所以只有 `on: "catch"` 與
`on: "always"` 的步驟會執行，`then` 全部略過。

沒有這一條的話 `LinkerResponse::catch()` 是永遠跑不到的死程式碼，而它正是
「驗證沒過，把使用者送回出問題的那一步」唯一的表達方式 —— 單次送出的精靈
（本地版）少了它，錯誤訊息會畫在 `hidden` 的面板裡，使用者只看得到
「按了沒反應」。

`data` 在失敗時**不寫入**狀態：失敗回應的 `data` 依定義是空的，而且
「失敗還改狀態」會讓畫面與伺服器不一致。

| `kind` | HTTP | 意思 | 前端行為 |
|---|---|---|---|
| `validation` | 200 | 欄位沒過 | 畫到對應欄位旁 |
| `policy` | 200 / 404 | 沒權限、方法不存在、元件別名不存在 | toast（錯誤） |
| `expired` | 409 | 實例過期 / 換人登入 | toast（警告），提示重整 |
| `conflict` | 409 | `rev` 不合 | toast（警告） |
| `service` | 200 | 業務規則擋下 | toast（錯誤） |
| `fatal` | 200 | 例外 | 走 `debug.js` 的錯誤卡；正式環境不外洩訊息 |

Transport 另外正規化：CSRF `419` → `expired`、throttle `429` → `service`、`401/403` → `policy`、非 JSON 或 `5xx` → `fatal`。網路錯誤只回報一次並產生 `fatal`；**不自動重試**。

**「方法不存在」與「沒權限」故意回同一個 kind** —— 否則前端可以拿它當方法列舉器。

---

## 4. 請求流程與併發

```mermaid
sequenceDiagram
    actor U as 使用者
    participant Q as linker.js host queue
    participant T as Transport
    participant S as Stateful store/lock
    participant K as LinkerComponent
    participant D as Database

    U->>Q: 呼叫 method(args)
    Q->>T: 依 host mode 選端點
    alt Stateful
        T->>S: lock(user, instance)
        S->>S: read + alias/rev check
        S->>K: hydrate + dispatch
        K->>D: 業務讀寫
        K-->>S: LinkerResponse
        S->>S: success 才 rev++ + persist
        S-->>T: response + rev
    else Stateless
        T->>T: auth + CSRF + signature + user/alias/mode
        T->>K: new component + dispatch
        K->>D: 業務讀寫
        K-->>T: LinkerResponse
        T-->>Q: response + renewed URL
    end
    Q->>Q: data 先寫入，再依序跑 pipeline
```

每個實際掛載 DOM host 有一條 `WeakMap` queue；不同 host 可並行，同 host 保持回應順序。一般事件與匯出的 `callLinker()` 都排隊。pipeline action 若要再次呼叫目前 host，只能用 context 的 `context.callLinker()`；它在已持有 queue 時 inline 執行，避免自己等自己造成 deadlock，也拒絕跨 host nested call。

Client queue 只管單一頁面順序，不是伺服器鎖。網路失敗、`429`、`5xx` 都不重試，避免非冪等寫入重複執行。

共同 dispatch 順序：Referer → `#[Computable]` → `#[Authorize]` → `#[Validate]` → 業務方法。回應先套用 cursor（Stateful rev / Stateless URL），成功再寫 `data`，最後依序跑 pipeline；失敗先做統一處理，再跑 `catch` / `always`。

---

## 5. 生命週期與儲存

### 5.1 Stateful

掛載建立 `linker:{userId}:{uuid}` record：`alias`、`state`、`rev`、`created_at`、`renewed_at`、`expires_at`、`absolute_expires_at`。

| 設定 | 預設 | 規則 |
|---|---:|---|
| `LINKER_STATEFUL_IDLE_MINUTES` | 30 分 | 每次真正續約後的新 idle deadline |
| `LINKER_STATEFUL_RENEW_INTERVAL_SECONDS` | 90 秒 | 未達門檻只更新業務 state/rev，不重寫期限 |
| `LINKER_STATEFUL_MAX_LIFETIME_MINUTES` | 480 分 | 從首次建立算，不可滑動 |
| `LINKER_STATEFUL_LOCK_SECONDS` | 60 秒 | 獨立 dispatch lease；必須大於單次 request/action timeout |
| `LINKER_STATEFUL_LOCK_WAIT_SECONDS` | 3 秒 | 等不到鎖回 `service`，不執行業務 |

成功呼叫續約並推進 rev；已授權但 validation 失敗只續約，不改 state/rev。policy、未知方法、衝突不續約。任何期限到達都回 `expired`。重新整理會掛載新 UUID，未落 DB 的 state 不恢復。

舊 record 沒有時間欄位時，首次讀取會補齊並寫回。`LINKER_TTL_MINUTES` 只作 `LINKER_STATEFUL_IDLE_MINUTES` 未設定時的遷移 fallback。滾動部署期間所有節點必須使用相同 idle/max/renew/lock 設定；新程式會尊重舊 record 尚存的較長合法期限。

完整 read → expiry/alias/rev check → hydrate → dispatch → persist 都在同一把 per-user/per-instance 原子鎖內。lock lease 使用獨立 `LINKER_STATEFUL_LOCK_SECONDS`，不跟 idle/absolute session lifetime 綁定；worker crash 後最多殘留一個有限 dispatch lease。lease 必須大於 PHP、proxy、app server 允許 action 執行的最長時間。超過 lease 的慢 action 無法只靠 transport lock 保證 exactly-once，寫入仍須使用 transaction、unique constraint 或 idempotency key。

沒有鎖時，兩個相同 rev 可能同時通過檢查並覆寫；有鎖後一個成功，另一個看到新 rev 後回 conflict。Cache store 必須實作 Laravel `LockProvider`。

`file` store 適合單機與本機測試；多節點看不到彼此檔案與鎖。Redis 適合多節點，所有節點必須共用同一 data/lock backend。建議專用 `LINKER_CACHE_STORE=linker`，避免一般 `cache:clear` 清掉流程。

### 5.2 Stateless

掛載只輸出 alias、`data-linker-mode="stateless"`、temporary signed URL；不建立 UUID、rev 或 cache record。URL 有 sliding idle expiry 與簽章內 immutable absolute cap：

| 設定 | 預設 |
|---|---:|
| `LINKER_STATELESS_IDLE_MINUTES` | 30 分 |
| `LINKER_STATELESS_MAX_LIFETIME_MINUTES` | 480 分 |

成功或已授權 validation failure 會回新 URL，idle 從當下延長但不超過原 absolute cap。過期 URL 回 `expired`；重新整理產生新 URL。signed URL 是 capability 完整性與期限證明，不是登入、CSRF 或業務授權替代品。

Stateless 一樣可讀寫 DB。相同 signed URL 可並行，Linker 不提供 server-side rev，也不自動重試。寫入必須依業務風險使用 transaction、row lock、unique constraint；需要重放保護時傳 `args.request_id`，並以資料庫唯一鍵保存冪等結果。沒有 transport 層全域冪等。

### 5.3 部署端點相容性

所有節點須使用同一把 `APP_KEY`、相同的路由與元件 registry。從舊固定路徑升級時，請同步部署 Blade、前端資產與路由快取，讓已開啟的頁面重新整理以取得新端點及簽章網址。快取與遷移順序見[網站專屬端點](../site-endpoints.md#部署與遷移)。

---

## 6. 安全模型

### 6.1 攻擊面

只有兩張表：

| 表 | 決定什麼 | 位置 |
|---|---|---|
| 別名表 | 前端能碰哪些元件 | `LinkerServiceProvider::registerComponents()` |
| 動作表 | 伺服器最多能叫瀏覽器做什麼 | `LinkerServiceProvider::registerActions()` + `resources/js/linker/actions.js` |

兩張表自己一個 provider，就是為了讓「攻擊面」對應到**一個檔案**，而不是散在 `AppServiceProvider` 幾百行中間。兩張都是手寫的 array literal —— **刻意不做自動掃描**：改成掃目錄的話，把一個檔案放進去就等於開一扇門，而那件事不會出現在 diff 的顯眼處。

加上方法層級的 `#[Computable]`。想稽核「前端能叫伺服器做什麼」就是 `grep Computable`；想稽核「伺服器能叫瀏覽器做什麼」就是看動作表。**兩個問題都有確定答案** —— 走 eval 的話第二個問題沒有答案。

兩個問題也可以直接問：

```bash
php artisan linker:list --methods
```

它同時檢查動作表與 `actions.js` 有沒有一對一，對不上回非零離開碼。

### 6.2 各層的保證

| 風險 | 處理 |
|---|---|
| 前端竄改元件狀態 | Stateful state 不往返；Stateless 根本沒有 Linker state |
| 呼叫沒授權的方法 | 沒有 `#[Computable]` 就不存在；`#[Authorize]` 再過 policy |
| 未驗證的輸入 | 沒有 `#[Validate]` 的方法**收不到任何參數**（未宣告即拒絕） |
| 跨使用者 | Stateful key 含 user id；Stateless 簽章 user 必須等於登入者 |
| Mode confusion / alias 竄改 | 兩條 endpoint 分開；route alias 在簽章內且 registry mode 必須相符 |
| Stateful 重放 / 雙送 | per-instance 原子鎖 + `rev`；client host queue 只作第一層排序 |
| Stateless 重放 / 雙送 | signed URL 可重用；資料庫 constraint / transaction / `args.request_id` 負責 |
| XSS | 動作實作只走 `textContent` / `classList` / 屬性 API，禁止 `innerHTML`；錯誤訊息也走 `textContent` |
| 伺服器操作元件以外的節點 | 選擇器限制在掛載點子樹內（`actions.js` 的 `within()`） |
| 快取洩漏 | `#[Computable(cache: true)]` 的 key 一定含 user id + 參數 |
| 洪水呼叫 | 路由 `throttle:120,1` |
| 例外訊息外洩 | 正式環境只回一句話，細節進 log |
| 別的網站嵌你的端點 | 元件可以宣告來源白名單（見 6.2.1）。**只擋得住瀏覽器，擋不住腳本** |

Stateless signed URL 驗的是 capability 範圍與期限，不是授權。完整檢查仍是：authenticated session → CSRF → URL signature/expiry → signed user → signed route alias → registry/mode → Referer → `#[Computable]` → `#[Authorize]` → `#[Validate]` → 業務 transaction。

### 6.2.1 來源網址白名單

元件可以宣告「我只准從這幾頁被呼叫」：

```php
public function allowsRefererUrls(): array
{
    return ['ticket.index', 'ticket.view'];   // 或 ['/ticket/*']
}
```

斜線開頭比**路徑**（吃萬用字元），其餘比**路由名稱**（拿 Referer 的路徑反解，所以帶參數的明細頁不用把 id 寫進白名單）。

派發順序是 **來源 → 暴露 → 授權 → 驗證 → 執行**。來源排最前面：來源不對的呼叫連「這支方法存不存在」都不該知道，否則訊息差異就是一份方法名字典。

**先講清楚它的強度，不要當成授權用：**

| | |
|---|---|
| 擋得住 | 別的網站把端點嵌進去用 —— 瀏覽器不讓頁面偽造 Referer 的 host |
| 擋不住 | curl / Postman / 任何腳本，想寫什麼 Referer 就寫什麼 |

所以它是**縮小暴露面**的東西（這支元件只服務這幾頁），真正的把關仍然是 `#[Computable]`、`#[Authorize]` 與 policy。CSRF 本來就由標準 token 擋。

兩個開關在 `config/linker.php`：

| key | 預設 | 意思 |
|---|---|---|
| `strict.referer` | `true` | 總開關。關掉之後所有白名單都不檢查 |
| `strict.require_referer` | `false` | 連「沒有 Referer 標頭」都拒絕 |

`require_referer` 預設關是刻意的：`Referrer-Policy: no-referrer`、企業代理、瀏覽器隱私設定都會讓標頭消失，開了會誤殺真實使用者。

**沒有宣告白名單 = 不設限。** 這是為了讓既有元件不會一升級就全掛；哪些元件還沒宣告，`php artisan linker:list` 那張表的最後一欄會標成「不設限」。

被擋下來的呼叫一律寫 `Log::warning`（元件、Referer、白名單、IP）—— 這種規則失敗的症狀是「按了沒反應」，沒有紀錄就沒人查得出來是白名單漏寫還是真的被擋。

### 6.3 為什麼不用 eval

Livewire 的 `$this->js()` 走 Alpine 的 evaluator（`new AsyncFunction`）。作用域鏈是**往外找**的：`$wire` 是加進去的，`window` / `document` / `fetch` 一個都沒少。所以那不是沙箱，安全性靠的是「字串來自你的原始碼」。

一旦有使用者資料被拼進去，就是頁面內任意程式碼執行 —— 能讀 CSRF token、以使用者身分送任何 POST、改寫整頁。而且 CSP 必須開 `unsafe-eval`。

具名動作表把能力上限變成一份可讀的清單，代價只是「要新增動作時多改一個檔案」。

---

## 7. 與 renderBlade / state 的邊界

| | 進來的東西 | 出去的東西 |
|---|---|---|
| linker | 方法名 + 參數 | 資料 + 動作 |
| renderBlade | controller + params | HTML 片段 |
| state | `set()` | 訂閱通知 → DOM |

規則：

1. **linker 不碰 DOM。** 要改畫面就回 `data`（走 state）或 `render.fragment`（走 renderBlade）。
2. **linker 寫狀態一樣要過 `permit()`**，而且是在**綁定當下**就決定 —— 元素得在允許 `state:write` 的 `@renderObject` 裡面。

   不能等回應回來才問：那時元素常常已經被前一個 `render.fragment` 換掉，`closest()` 在脫離 DOM 的節點上一定找不到祖先，於是每次呼叫都會誤報「不在任何物件裡面」。授權本來就屬於模板，不屬於回應時機。
3. **注入點不能是掛載點本身。** 跟 render-blade 那條規則相同：往自己身上重畫會長出第二個自己。
4. 綁定順序：`CGEvent.bind()` → `bindState()` → `bindLinker()`（由 `cg:rendered` 事件觸發）。

---

## 8. 測試與健康檢查安全

預設測試不得產生外部流量：

- `phpunit.xml` 強制 `OTEL_SDK_DISABLED=true`、三種 exporter=`none`、`RUM_ENABLED=false`。
- Feature Pest 在 `tests/Pest.php` 使用 `Http::preventStrayRequests()`；未 fake 的 Laravel HTTP 呼叫直接失敗。
- JS transport tests 使用 fake `fetch`，不連 endpoint。
- file/array cache contract 與 race tests 預設執行。
- Redis integration tests 預設 skip。只有操作者明確設定 `LINKER_REDIS_INTEGRATION_TESTS=true` 才連線；不要在一般 CI、pre-commit 或自動 agent workflow 開啟。
- OpenObserve、RUM、真 HTTP、Redis、壓力與大量流量驗證都由使用者在已知環境手動執行，不納入自動測試。

`php artisan linker:list` 只做靜態稽核，不建立元件、不解析 cache store。`--health` 才使用隔離隨機 key 檢查 read/write/atomic lock，並只釋放自己取得的鎖，絕不 force-release 或 flush。array/file 可直接檢查；Redis 等可能連網的 store 還要明確加 `--allow-network-cache`，指令會先印出 store/driver。`--health-user` 只對已註冊 Stateless alias 產生簽章；沒有時明確 SKIP。

Linker 的回歸檢查在 `tests/Feature/Regression/LinkerRegressionTest.php`（原 `scripts/linker-check.php`），跑在測試資料庫與 array cache，屬於一般測試套件。

---

## 9. 尚未實作

| # | 缺口 | 影響 |
|---|---|---|
| 1 | 沒有 `#[Step]` 狀態機 | 步驟順序目前靠元件自己在方法裡檢查 |
| 2 | 沒有分塊 / 串流 | 大量資料只能自己分頁再多呼叫幾次 |
| 3 | `expired` 之後不會自動重新掛載 | 目前只出提示，使用者要自己重整 |
| 4 | 沒有伺服器推播 | 單向請求-回應，沒有 SSE/WebSocket |
| 5 | 動作表的 PHP 與 JS 兩份要人工同步 | 打錯名字 PHP 端會擋，但漏註冊 JS 端要等執行才知道 |
| 6 | 沒有 `#[Cached]` 的標籤失效機制 | `Computable(cache: true)` 只有 TTL |

第 5 條可以用一支 check script 補：比對 `LinkerAction::all()` 與 `actions.js` 註冊的名字。
