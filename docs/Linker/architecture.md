# Linker 架構書

精確定義。概念與教學看 [README.md](README.md)。

本文描述**目前程式碼的實際行為**。尚未實作的列在最後一節。

---

## 1. 設計決策

| 決策 | 選了什麼 | 放棄了什麼 |
|---|---|---|
| 狀態位置 | **伺服器**（Cache，TTL 30 分鐘） | 前端持有 → 不用簽章、不怕竄改；但要共用 Redis 才能水平擴充 |
| 呼叫模型 | **RPC 業務呼叫** | 屬性同步 → 呼叫面 = 標了 `#[Computable]` 的方法數 |
| 綁定方向 | **單向：伺服器 → DOM** | 雙向 → 沒有迴圈、沒有焦點爭奪、沒有游標跳動 |
| 伺服器驅動瀏覽器 | **具名動作表** | eval → CSP 不需要 `unsafe-eval`；能力可列舉 |
| 回傳內容 | **資料 + 動作**，不回 HTML | HTML diff → 與 renderBlade 職責不重疊 |
| 元件定址 | **別名表** | 類別名 → 前端不知道命名空間結構 |

---

## 2. 元件與檔案

| 元件 | 檔案 |
|---|---|
| 端點 | [`LinkerController`](../../app/Http/Controllers/LinkerController.php)、[`LinkerRequest`](../../app/Http/Requests/LinkerRequest.php) |
| 基底 | [`LinkerComponent`](../../app/Http/LinkerComponents/LinkerComponent.php) |
| 回應 | [`LinkerResponse`](../../app/Support/Linker/LinkerResponse.php) |
| 別名表 | [`LinkerRegistry`](../../app/Support/Linker/LinkerRegistry.php) |
| 動作表 | [`LinkerAction`](../../app/Support/Linker/LinkerAction.php) |
| 實例狀態 | [`InstanceStore`](../../app/Support/Linker/InstanceStore.php) |
| 掛載屬性 | [`LinkerAttributes`](../../app/Support/Linker/LinkerAttributes.php) + `@linker` / `@linkerBind` directive |
| 屬性標記 | `#[Computable]` / `#[Validate]` / `#[Authorize]` |
| 前端 | [`linker.js`](../../resources/js/linker.js)、[`linker/actions.js`](../../resources/js/linker/actions.js) |

前端兩支都**不掛 `window`**，也不含業務邏輯。

---

## 3. Wire format

### 3.1 請求

`POST /linker/call`，`Content-Type: application/json`，帶 `X-CSRF-TOKEN`。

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

**「方法不存在」與「沒權限」故意回同一個 kind** —— 否則前端可以拿它當方法列舉器。

---

## 4. 請求流程

```mermaid
sequenceDiagram
    autonumber
    actor U as 使用者
    participant L as linker.js
    participant Q as 實例佇列
    participant C as LinkerController
    participant S as InstanceStore
    participant K as LinkerComponent
    participant ST as 客戶端狀態
    participant A as 動作表

    U->>L: 點按鈕 / 打字（debounce）
    L->>L: 收集 args（JSON / form / 具名）
    L->>Q: 排隊（同一實例序列化）
    Q->>C: POST /linker/call { component, instance, rev, method, args }
    C->>C: 別名在白名單？
    C->>S: 讀實例
    S-->>C: { alias, state, rev }
    C->>C: rev 相符？
    C->>K: dispatch(method, args)
    K->>K: 1 暴露（#[Computable]）
    K->>K: 2 授權（#[Authorize]）
    K->>K: 3 驗證（#[Validate]）
    K->>K: 4 執行業務
    K-->>C: LinkerResponse
    C->>S: 成功才 rev++ 並存回
    C-->>L: { ok, data, pipeline, rev }
    L->>ST: 寫 data
    ST-->>U: data-state-* 自動上畫
    L->>A: 依序執行 pipeline
    A-->>U: 捲動 / 聚焦 / toast / 重畫片段
```

**順序是刻意的**：

- 授權在驗證之前 —— 沒權限不該因為參數格式錯而變成 422，那會洩漏「參數對了就有東西」。
- 先寫 `data` 再跑 `pipeline` —— 反過來的話 `dom.scrollTo` 會看到還沒更新的畫面。
- 失敗時先跑統一的失敗處理（畫欄位錯誤 / toast），再跑 `catch` 步驟 —— 反過來的話「跳回第 2 步」會發生在錯誤訊息畫上去之前，那一瞬間的畫面是舊的。
- 只有成功才推進 `rev` —— 失敗的呼叫不該讓其他分頁的 rev 失效。

---

## 5. 實例生命週期

```mermaid
stateDiagram-v2
    [*] --> 已掛載: @linker() 渲染時建立 uuid
    已掛載 --> 已掛載: 呼叫成功 → rev++，續期 TTL
    已掛載 --> 衝突: rev 不合（另一個分頁先改了）
    衝突 --> 已掛載: 前端重整取得新 rev
    已掛載 --> [*]: TTL 30 分鐘到期
    已掛載 --> [*]: 換人登入（key 含 user id）
    已掛載 --> [*]: 手動 forget（流程結束）
```

| 性質 | 值 |
|---|---|
| 儲存 | `Cache`（不是 Session —— Session 有鎖，並行呼叫會被序列化） |
| store | `config('linker.store')`，留空就用預設 store |
| key | `linker:{userId}:{uuid}` |
| TTL | `config('linker.ttl')`，預設 30 分鐘，每次成功呼叫續期 |
| 每個掛載一份 | 兩個分頁、同頁兩個相同元件，狀態互不相干 |
| 回收 | 只靠 TTL。放棄的流程沒有人會來收 |

### 為什麼要獨立 store

`php artisan cache:clear` 會清掉整個 store。實例跟應用快取放在一起的話，
**每次部署都會把正在填表單 / 走精靈的人踢回起點**（下一次呼叫拿到 `expired`）。

所以 `config/cache.php` 有一組 `linker` store，指向 `config/database.php`
的 `linker` redis 連線（獨立的 database index，預設 3）。要啟用：

```dotenv
LINKER_CACHE_STORE=linker
REDIS_LINKER_DB=3
LINKER_TTL_MINUTES=30
```

沒設就落回預設 store —— 單機開發不需要多這一層。

**水平擴充**：伺服器有狀態，多台機器必須指向同一個 Redis。用 file 或
database 驅動也能動，但那時「同一個實例的下一個請求打到別台」就會 expired。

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
| 前端竄改狀態 | 做不到：狀態不往返，前端只有 uuid |
| 呼叫沒授權的方法 | 沒有 `#[Computable]` 就不存在；`#[Authorize]` 再過 policy |
| 未驗證的輸入 | 沒有 `#[Validate]` 的方法**收不到任何參數**（未宣告即拒絕） |
| 跨使用者讀狀態 | 實例 key 含 user id |
| 重放 / 雙送 | `rev` 樂觀鎖 + 前端 per-instance 佇列 |
| XSS | 動作實作只走 `textContent` / `classList` / 屬性 API，禁止 `innerHTML`；錯誤訊息也走 `textContent` |
| 伺服器操作元件以外的節點 | 選擇器限制在掛載點子樹內（`actions.js` 的 `within()`） |
| 快取洩漏 | `#[Computable(cache: true)]` 的 key 一定含 user id + 參數 |
| 洪水呼叫 | 路由 `throttle:120,1` |
| 例外訊息外洩 | 正式環境只回一句話，細節進 log |
| 別的網站嵌你的端點 | 元件可以宣告來源白名單（見 6.2.1）。**只擋得住瀏覽器，擋不住腳本** |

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

## 8. 尚未實作

| # | 缺口 | 影響 |
|---|---|---|
| 1 | 沒有 `#[Step]` 狀態機 | 步驟順序目前靠元件自己在方法裡檢查 |
| 2 | 沒有分塊 / 串流 | 大量資料只能自己分頁再多呼叫幾次 |
| 3 | `expired` 之後不會自動重新掛載 | 目前只出提示，使用者要自己重整 |
| 4 | 沒有伺服器推播 | 單向請求-回應，沒有 SSE/WebSocket |
| 5 | 動作表的 PHP 與 JS 兩份要人工同步 | 打錯名字 PHP 端會擋，但漏註冊 JS 端要等執行才知道 |
| 6 | 沒有 `#[Cached]` 的標籤失效機制 | `Computable(cache: true)` 只有 TTL |

第 5 條可以用一支 check script 補：比對 `LinkerAction::all()` 與 `actions.js` 註冊的名字。
