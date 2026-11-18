# Linker

用 PHP 寫互動。前端不寫業務邏輯，也不寫錯誤處理。

- [architecture.md](architecture.md) — 架構書：分工、wire format、生命週期、安全模型
- [customer-refactor.md](customer-refactor.md) — 客戶頁重構前後對照
- [decision-wizard-state.md](decision-wizard-state.md) — 決策書：精靈的狀態放哪裡、什麼時候值得一趟往返（先讀這份再決定要不要把某一步接上 linker）
- 靜態稽核：`php artisan linker:list`
- 明確健康檢查：`php artisan linker:list --health`（網路 cache 另需 `--allow-network-cache`）

這份文件從「為什麼要有它」開始寫，當你完全沒看過。

---

## 1. 問題

一個「儲存客戶」的按鈕，傳統寫法要動幾個地方？

```
路由 → Controller → FormRequest → JsonResource
  ↓
前端：組請求、送出、判斷 HTTP 狀態、422 拆 errors 畫到欄位、
      403 顯示沒權限、409 提示重整、500 顯示錯誤卡、成功後重載列表
```

後面那七件事**每個模組都要重寫一次**，而且每個人寫得都不太一樣。真正的業務只有「存一筆客戶」，其餘都是通訊層的重複勞動。

Linker 把這一層收掉：**PHP 寫業務，前端只有一個統一的收信人。**

---

## 2. 一分鐘看懂

伺服器：

```php
class CustomerLinker extends LinkerComponent
{
    public static string $alias = 'customer';

    #[Computable]                                            // ← 前端可以呼叫
    #[Validate(['keyword' => 'nullable|string|max:64'])]      // ← 參數規則
    public function search(array $args): LinkerResponse
    {
        $this->set('keyword', $args['keyword'] ?? '');        // ← 狀態存伺服器

        return $this->ok(['matchCount' => $this->query()->count()])
            ->call('render.fragment', [                       // ← 叫瀏覽器做事
                'target' => '#customer-list-results',
                'name' => CustomerController::class,
                'params' => ['mode' => 'results', 'keyword' => $args['keyword']],
            ]);
    }
}
```

模板：

```blade
<div class="customer-page" @linker('customer')>
    <input type="search"
           data-linker-call="search"
           data-linker-on="input"
           data-linker-debounce="400"
           data-linker-args="keyword">

    <p>符合 <span data-state-text="matchCount">0</span> 筆</p>

    <div id="customer-list-results">@include('partials.customer.results')</div>
</div>
```

**模組端的 JavaScript：零行。**

---

## 3. 三個角色

```mermaid
flowchart LR
    subgraph 瀏覽器
        DOM["模板屬性<br/>data-linker-*"]
        LJ["linker.js<br/>只送請求、收結果"]
        ACT["actions.js<br/>具名動作表"]
        ST[("state.js<br/>客戶端記憶")]
        RB["renderBlade.js<br/>HTML 運輸"]
    end

    subgraph 伺服器
        EP["Stateful /{prefix}/linker<br/>Stateless /{prefix}/linker/stateless/{alias}/call"]
        LC["LinkerComponent<br/>#[Computable] 方法"]
        IS[("Cache<br/>只給 Stateful")]
    end

    DOM -->|"呼叫哪支方法 + 參數"| LJ
    LJ -->|JSON| EP --> LC
    LC <-.->|Stateful only| IS
    LC -->|"data + pipeline"| LJ
    LJ -->|data| ST
    ST -->|"data-state-* 自己上畫"| DOM
    LJ -->|pipeline| ACT
    ACT -->|"render.fragment"| RB
    RB -->|HTML| DOM

    style IS fill:#0f766e,color:#fff
    style ST fill:#4f46e5,color:#fff
```

| 系統 | 唯一職責 | 不做什麼 |
|---|---|---|
| **linker** | 業務往返：呼叫進、`data` + `pipeline` 出 | 不回 HTML、不碰 DOM |
| **renderBlade** | HTML 運輸 | 不決定業務 |
| **state** | 客戶端記憶 + 宣告式上畫 | 不發請求 |

三者不重疊。linker 想換一塊 HTML，是回一個 `render.fragment` 動作請 renderBlade 去做。

---

## 4. 為什麼不是 Livewire

| | Livewire | Linker |
|---|---|---|
| 狀態 | 隨每次請求往返（snapshot + HMAC 簽章） | **只在伺服器**，前端拿 uuid |
| 暴露面 | 所有 public 方法與屬性 | **只有標了 `#[Computable]` 的方法** |
| 回傳 | HTML diff | 資料 + 具名動作 |
| 伺服器叫瀏覽器做事 | `$this->js('任意 JS')`（走 Alpine evaluator，等同 eval） | 具名動作表，**沒有 eval** |

第一列描述 Stateful。它不往返狀態，前端無法改伺服器 state；步驟 guard 因此跳不過去。Stateless 則不建立 state，掛載點持有 temporary signed URL。

Stateful 代價是伺服器要存狀態；水平擴充時要共用 Redis。

實例建議放獨立的 store（`LINKER_CACHE_STORE=linker`），否則 `php artisan cache:clear`
會把正在進行的表單 / 精靈流程一起清掉 —— 見 [architecture.md](architecture.md#51-stateful)。

### 4.1 選 Stateful 或 Stateless

兩種模式都能查詢、建立、更新、刪除資料庫資料；差別只有 Linker transport 是否保存元件 state。

| | Stateful（預設） | Stateless |
|---|---|---|
| 適合 | 精靈、草稿、跨呼叫流程 guard | 後端運算、查詢、單次命令 |
| 掛載資料 | alias + UUID + rev | alias + temporary signed URL |
| Cache | 必須，且要原子鎖 | 不建立 Linker instance |
| 並行 | 同 instance 鎖住 read → dispatch → write；舊 rev 回 conflict | 同 URL 可並行；由 DB transaction、row/unique constraint、idempotency 保證寫入 |
| 重整 | 建立全新 instance，未落 DB 的 state 消失 | 產生全新 URL；沒有 state 可恢復 |

預設不用宣告。Stateless 明確覆寫：

```php
use App\Support\Linker\LinkerMode;

public static function mode(): LinkerMode
{
    return LinkerMode::Stateless;
}
```

模板兩種都維持 `<div @linker('alias')>`。Stateless 不接受 mount params；範圍改放進可驗證的呼叫參數。signed URL 只證明 capability 完整性與期限，**不是授權**；登入、CSRF、簽章 user/alias/mode、Referer、`#[Computable]`、`#[Authorize]`、`#[Validate]` 仍逐層檢查。

---

## 5. 五分鐘上手

### 步驟零：讓指令幫你開頭

```bash
php artisan make:linker Ticket
```

建出 `app/Http/LinkerComponents/TicketLinker.php`，並把 `'ticket' => …::class` 寫進 `LinkerServiceProvider`。想先看它會做什麼就加 `--dry-run`。

底下三步是它幫你做掉的事，知道長什麼樣才改得動。

### 步驟一：寫元件

`app/Http/LinkerComponents/TicketLinker.php`

```php
class TicketLinker extends LinkerComponent
{
    public static string $alias = 'ticket';

    public function mount(array $params = []): void
    {
        $this->set('step', 1);          // 伺服器端狀態，前端看不到也改不到
    }

    #[Computable]
    #[Validate(['subject' => 'required|string|max:120'])]
    public function saveStep1(array $args): LinkerResponse
    {
        $this->set('subject', $args['subject']);
        $this->set('step', 2);

        return $this->ok(['step' => 2])
            ->call('dom.scrollTo', ['target' => '#step-2']);
    }
}
```

### 步驟二：註冊別名

`LinkerServiceProvider::registerComponents()`

```php
LinkerRegistry::registerMany([
    'ticket' => TicketLinker::class,
    // make:linker          ← 產生器把新的一行插在這裡上面
]);
```

前端送的是**別名**不是類別名 —— 它連你的命名空間長什麼樣都不知道。

**不做自動掃描是刻意的。** 這張表就是「前端能呼叫哪些元件」的完整答案；改成掃目錄的話，把一個檔案放進去就等於開一扇門，而那件事不會出現在任何 diff 的顯眼處。

### 步驟三：模板

```blade
<div @linker('ticket')>
    <form>
        <input name="subject">
        <button type="button" data-linker-call="saveStep1" data-linker-args="form">下一步</button>
    </form>

    <div id="step-2" data-state-show="step">…</div>
</div>
```

完成。沒有新路由、沒有 Controller、沒有 Resource、沒有前端程式碼。

---

## 6. 屬性一覽

| 屬性 | 作用 |
|---|---|
| `@linker('alias')` | 掛載點。Stateful 輸出 instance/rev；Stateless 輸出 mode/signed URL |
| `data-linker-call="method"` | 呼叫哪一支 `#[Computable]` 方法 |
| `data-linker-args='{"id":3}'` | 參數：JSON 字面值 |
| `data-linker-args="form"` | 參數：最近的 `<form>` 全部欄位（**檔案位元組除外**）。`name[]` 會收成陣列 |
| `data-linker-args="keyword,tab"` | 參數：具名，先找同名欄位再找客戶端狀態 |
| `data-linker-value="user"` | 把**這個元素自己的值**併進參數的這個 key。JSON 形式的參數是死的，欄位要送自己的值就得配這一個 |
| `data-linker-extra='{"id":12}'` | 固定值，最後併上去。給「幾個欄位 + 一個伺服器已知的 id」用；不會被同名欄位蓋掉 |
| `data-linker-on="input"` | 觸發事件。預設按鈕 `click`、表單元素 `change`。逗號分隔可以掛多個時機（同一支方法） |
| `data-linker-debounce="400"` | 節流，毫秒 |
| `data-linker-confirm="確定？"` | 送出前二次確認，走 notify 的 callout |
| `data-linker-confirm-danger` | 破壞性：danger 樣式 + 要按兩次（notify 的 abort 動作） |
| `data-linker-confirm-title="刪除"` | callout 標題 |
| `data-linker-confirm-label="刪除"` | 確認鈕的文字 |
| `data-linker-confirm-target="#host"` | callout 插在哪個容器；省略就走右下角堆疊 |

### 6.1 一個元素掛多組觸發

「打字時預查、離開欄位才真的送出」這種需求，兩個時機要走**不同的方法**，
純量屬性放不下。用 `@linkerBind`：

```blade
<input name="keyword" @linkerBind([
    ['on' => 'input', 'call' => 'preview', 'debounce' => 300, 'args' => 'keyword'],
    ['on' => 'blur',  'call' => 'commit',  'args' => 'form'],
])>
```

同一個 directive 也能直接放在 Blade 元件，不需要替元件新增 linker prop：

```blade
<x-forms.input-text name="keyword" @linkerBind([
    ['on' => 'input', 'call' => 'preview', 'debounce' => 300, 'args' => 'keyword'],
    ['on' => 'blur',  'call' => 'commit',  'args' => 'form'],
]) />
```

元件要像一般 Blade 元件一樣把 `{{ $attributes }}` 輸出到實際 HTML 元素。
若元件刻意丟棄外部屬性，`class`、`data-*` 與 `@linkerBind` 都不會被轉送。

每一組都可以有自己的 `args` / `value` / `extra` / `debounce` / `confirm` / `prevent`。
單組觸發**繼續用純量屬性**就好，不需要為它包一層陣列。

走 PHP 產生器而不是讓人手寫 JSON，理由與動作表相同：**打錯字要在開發期就擋掉**。
事件名、方法名、`debounce` 型別、認不得的 key、重複的「同事件同方法」在 Blade
渲染時就丟例外；手寫 JSON 的話，錯字的症狀是「按了沒反應」。

三條規則讓多組綁定不會互相打架：

| 規則 | 行為 | 為什麼 |
|---|---|---|
| **後來的取消先前的** | 同一個元素上的新觸發，清掉這個元素還在等的 debounce | `blur` 的 commit 進來時，還沒送出的 preview 就該作廢 —— 送出去只多一次往返，而且回應順序可能讓舊的欄位錯誤蓋掉新的 |
| **timer 是 per-binding** | 掛在元素上，不是全域表 | 舊版的 key 是「方法名 + 欄位 name」，兩顆都沒有 `name`、又呼叫同一支方法的按鈕會互相取消 |
| **`prevent` 只預設給 `click` 與 `submit`** | 其餘事件不擋預設行為，可用 `'prevent' => false` 覆寫 | 綁在 form 的 `submit` 上不擋，會變成 linker 送一次、瀏覽器原生再送一次 |

欄位錯誤不需要額外開關：`paintFieldErrors` 每次呼叫都先清掉舊的 `[data-linker-error]`，
所以是「最後回來的贏」，配上第一條規則就不會兩組互相蓋。

**純前端的預處理不要走 linker。** 格式化、算字數、顯示預覽是 `data-state-*` 的工作；
第二組綁定留給真的需要伺服器的預查（查重、算金額、算運費）。
不守這條的話，linker 會變成 keyup handler —— 每個鍵一個請求。

---

## 7. 錯誤處理：寫一次，全站生效

伺服器回的失敗一律是這個形狀：

```json
{ "ok": false, "kind": "validation", "message": "…", "errors": { "email": ["已被使用"] } }
```

伺服器回的 `kind` 只有七種：`validation` / `policy` / `expired` / `conflict` / `service` / `fatal` / `debug`（`dd()` 中斷，見第 10 節）。

另外有一種**只在前端產生**的 `network`：請求根本沒拿到回應（斷網），或閘道回 502/503/504 而且不是 linker 的 JSON（伺服器不在）。伺服器不會回這個 kind。

前端的處理**寫在 linker.js 裡，只有一份**：`validation` 把 errors 畫到對應欄位、`policy` 與 `service` 出 toast、`expired` 提示重整、`network` 出固定文字的 toast、`fatal` 出固定文字的 toast 並走既有的錯誤回報。模組端一行都不用寫。

這是這套設計省下最多程式碼的地方 —— 比 RPC 本身多。

### 7.1 斷線與伺服器不在

| 情況 | kind / reason | 使用者看到 | 錯誤回報（report / cg:error） |
|---|---|---|---|
| fetch 失敗（斷網、DNS、連線被拒、AbortError） | `network` / `offline` | toast `linker.network` + 全站離線提示 | 不送（不是 bug）；debug 模式 console.warn 一行 |
| 502 / 503 / 504 且不是 linker JSON | `network` / `unavailable` | toast `linker.unavailable` | 不送 |
| 500 或其他無法解析的回應 | `fatal` | toast `linker.fatal` | 送；細節只在 `APP_DEBUG=true` 的 console 展開 |

**五條規則**（[`transport.js`](../../resources/js/linker/transport.js)、[`connectivity.js`](../../resources/js/linker/connectivity.js)，測試在 `tests/js/linker-transport.test.js`、`linker-connectivity.test.js`、`linker-runtime.test.js`）：

1. **訊息是固定文字。** toast 從語系檔 `lang/*/linker.php` 拿（`network` / `unavailable` / `fatal`），不用 `payload.message` —— 失敗時伺服器的例外訊息、SQL、路徑不會出現在畫面上。
2. **輸入留在畫面上，不寫持久儲存。** 失敗不跑 `then`，所以 `form.reset` 不會發生；欄位的值本來就在 DOM 裡。不寫 localStorage / IndexedDB：草稿留在磁碟上，共用電腦的下一個人看得到、登出後也還在。
3. **寫入不自動重送。** 斷線那次可能其實已經寫進去、只是回應斷在半路，重送會變兩筆；刪除前的確認也只代表「當下」的同意。只有**明確標記**的讀取會在恢復連線時重抓：

   ```blade
   <button data-linker-call="show" data-linker-refresh-on-reconnect>重新整理</button>
   ```

   參數只吃 JSON 物件（`data-linker-args='{"page":2}'`），帶 `data-linker-confirm` 的元素就算標了也不跑。
4. **不為了重送去換 token 或簽章。** 419 照舊回 `expired` 請使用者重整；stateless 的簽章網址（含 `user=`）原封不動 —— 伺服器比對登入者的那道防線不能被前端繞開。
5. **全站提示的文字在模板裡。** [`partials/offline-banner.blade.php`](../../resources/views/partials/offline-banner.blade.php) 已經掛在 `base-ui-layout`；JS 只切它的 `hidden` 與 `<html data-cg-offline>`，不寫入文字。其他 layout 要用就 `@include('partials.offline-banner')`，並把 `linker` 加進 `partials.translations` 的群組。

**離線判斷**：`navigator.onLine` 只代表「網卡有連著」，所以兩個訊號都看 —— 瀏覽器的 `online` / `offline` 事件，以及 linker 呼叫的結果（fetch 失敗 = 離線；拿到**任何** HTTP 回應，包含 422、502 = 連得到）。

已知限制：瀏覽器自認在線、但 fetch 一直失敗（例如上游斷了）時，提示會亮到下一次有回應的呼叫或瀏覽器發出 `online` 為止 —— 沒有背景輪詢。使用者按一下「重新整理」就會重新判斷。

```mermaid
flowchart TD
    A[使用者觸發 linker 呼叫] --> B{fetch}
    B -- reject TypeError / AbortError --> C[kind=network reason=offline]
    B -- 502/503/504 非 linker JSON --> D[kind=network reason=unavailable]
    B -- 其他回應 --> E[照舊分類]
    C --> F[固定文字 toast，不重送，不回報]
    C --> G[connectivity: 離線 → 亮提示]
    D --> F
    D --> H[connectivity: 連得到]
    E --> H
    H -- 之前是離線 --> I[刷新 data-linker-refresh-on-reconnect 的讀取]
```

---

## 8. 動作表：伺服器能叫瀏覽器做什麼

伺服器不送 JS，送的是「呼叫哪一支具名動作」：

```php
->call('ui.toast', ['level' => 'success', 'message' => '已儲存'])
->then('state.clear', ['scope' => 'customerForm'])
->then('render.fragment', ['target' => '#list', 'name' => …, 'params' => …]);
```

目前動作以 `php artisan linker:list` 的輸出為準（包含 `dom.*`、`form.*`、`state.*`、`render.*`、`ui.*`）。

`ui.confirm` 回的是 `Promise<boolean>`，pipeline 會等它 —— 它接的是既有的 `notify.callout()`，所以樣式、二次按下、容器定位都跟改成 linker 之前一樣。

**這份清單就是「伺服器最多能叫瀏覽器做什麼」的完整答案。** 實作在 [`resources/js/linker/actions.js`](../../resources/js/linker/actions.js)，參數規格在 `LinkerServiceProvider::registerActions()`，兩邊一對一。

新增能力要動兩個檔案 —— 這個摩擦力是刻意的：能力清單要小到一個人看得完。指令不是來繞過它的，是來確保兩邊**一次寫對**：

```bash
php artisan make:linker-action ui.spinner target:string on:bool?
```

型別在**註冊當下**就檢查（`string` `int` `number` `bool` `array` `mixed`，後面加 `?` 代表可省略）。少了這一關，打錯的型別會安靜註冊成功，然後每次呼叫都失敗在「參數 target 應該是 strig」—— 訊息裡有錯字，但沒人會想到問題出在註冊那一行。

### 8.0 dom.repeat：只送資料，結構用頁面上的參考列

列表每一列都長一樣時，不必每次用 `render.fragment` 把整段 HTML 傳回來。頁面上先放一份**參考結構**，伺服器只回資料，瀏覽器複製參考結構、填好 `%欄位%` 後貼回去：

```blade
<div @linker('budget')>                                   {{-- 掛勾點都要在掛載點裡面 --}}
    共 <span data-linker-ref-meta="budget:total">0</span> 筆
    <tbody>
        <tr class="hidden" data-linker-ref-dom="budget">   {{-- 參考結構：不顯示、不綁事件 --}}
            <td>%year%</td>
            <td title="%lang:budget.row%">%mouth%</td>
            <td><button data-linker-call="delete" data-linker-args='{"id": %id%}'>刪除</button></td>
        </tr>
        <tr data-linker-ref-empty="budget"><td>沒有資料</td></tr>   {{-- 選用：0 筆時顯示 --}}
    </tbody>
</div>
```

```php
return $this->ok()->call('dom.repeat', [
    'ref' => 'budget',
    'items' => ['data' => $paginator->items(), 'total' => $paginator->total()],  // 陣列或 paginator 形狀都可以
    'mode' => 'replace',   // 預設；append / prepend 接在後面或前面
]);
```

| 標記 | 作用 |
|---|---|
| `data-linker-ref-dom="名稱"` | 參考結構。複製本會拿掉這個屬性、`hidden` 屬性與 `hidden` class，改標 `data-linker-ref-clone` |
| `data-linker-ref-empty="名稱"` | 0 筆時顯示、有資料時隱藏 |
| `data-linker-ref-meta="名稱:欄位"` | 填 items 的頂層欄位（`total`、`current_page`…） |
| `%欄位%`、`%a.b%` | 該列的值 |
| `%lang:群組.key%` | `window.trans` 裡的翻譯，`:欄位` 換成該列的值（同 `__('key', $row)`）。群組要先在 layout 的 `partials.translations` 匯出；查不到回 key |

**頁面一載入就有資料**：把第一頁嵌進頁面，前端在綁定事件之前用同一份參考結構填好，不用再多一次 `show` 往返：

```php
// Controller
return view('pages.budget.index', ['budgetSeed' => BudgetLinker::page(auth()->id())]);
```

```blade
@linkerRefSeed('budget', $budgetSeed ?? null)   {{-- 放在 @linker 掛載點裡面 --}}
```

輸出的是 `<script type="application/json" data-linker-ref-seed="budget">`，瀏覽器不會執行它；`< > & ' "` 都轉成 `<` 這類跳脫，資料裡就算有 `</script>` 也關不掉這個標籤。同一份種子只會套用一次，片段重新掃描時不會重複貼上。`BudgetLinker::page()` 同時給 `dom.repeat` 與種子用，所以兩邊的資料形狀一定一樣。

**種子的載入流程**

```mermaid
sequenceDiagram
    autonumber
    participant B as 瀏覽器
    participant C as Controller
    participant L as BudgetLinker::page()
    participant V as Blade
    participant J as linker.js / refDom.js

    B->>C: GET /budget/index
    C->>L: page(auth()->id())
    L-->>C: {data, current_page, last_page, per_page, total}
    C->>V: view(…, ['budgetSeed' => …])
    V-->>B: 參考列（hidden）＋ 空狀態列（有資料就先 hidden）＋ JSON 種子
    B->>J: DOMContentLoaded
    J->>J: applySeeds(document) → repeat()
    J->>J: bindLinker(document)
```

```mermaid
flowchart TD
    A[DOMContentLoaded 或 cg:rendered] --> B["applySeeds(root)"]
    B --> D{"&lt;script type=application/json&gt;？"}
    D -->|否| X1[略過]
    D -->|是| E{已標 data-linker-ref-seeded？}
    E -->|是| X2[略過：同一份只套一次]
    E -->|否| F[標記後 JSON.parse]
    F -->|失敗| X3[console.warn，略過]
    F -->|成功| H["host = 最近的 [data-linker]"]
    H --> I["repeat({ref, items}, host)"]
    I --> J["bindLinker(root)：綁定新列的按鈕"]
```

三條路徑共用同一個 `repeat()`：第一次載入的種子、`renderBlade` 片段裡的種子（`cg:rendered`）、以及 `create` / `show` 回傳的 `dom.repeat`。前兩條是先執行 `applySeeds` 再 `bindLinker`；`dom.repeat` 則在貼上後對每一列派 `cg:rendered`。

注意事項：

- 空狀態列要在伺服器端依 `$seed['total'] > 0` 先加 `hidden`，不然 JS 執行前會閃一下「沒有資料」
- 種子要放在 `@linker` 掛載點裡面；`repeat()` 只在掛載點內找參考結構
- 這個做法依賴 JS：沒有 JS 時只會看到空狀態列

`replace` 會清掉同一層裡除了參考結構與空狀態以外的所有東西，包含伺服器第一次渲染的列。貼上之後會派 `cg:rendered`，按鈕上的 `data-linker-call` 會自動綁好。

**XSS**：整個流程不經過 HTML 解析器，資料只透過 `textContent` / `setAttribute` 寫入，所以資料裡的 `<script>` 只是文字。佔位符能放在哪裡用**白名單**決定，沒列出來的位置一律不填：

| 位置 | 允許 | 檢查 |
|---|---|---|
| 文字 | `td` `th` `span` `div` `p` `a` `button` `label` `li` `option` `h1`–`h6`… 的直接文字 | 原樣當文字。其他標籤（`script`、`style`、`textarea`、`svg`…）裡的佔位符清成空字串 |
| `title` `alt` `placeholder` `value` `label` `abbr` `datetime` `aria-label` `aria-description` `aria-valuetext` | 純文字 | — |
| `colspan` `rowspan` `min` `max` `step` `aria-value{now,min,max}` | 數字 | 不是數字就移除 |
| `class` | class 名稱 | 每個字只能是英數與 `- _ : / . [ ]` |
| `href`（只限 `<a>` `<area>`）、`src`（只限 `<img>` `<source>` `<audio>` `<video>` `<track>`） | 網址 | 只放行 http(s)、mailto、tel、相對網址；嵌在中間的值做 `encodeURIComponent` |
| `data-linker-args` | JSON | 值用 JSON 編碼；結果不是合法 JSON 就移除 |

其他屬性（`id`、`name`、`style`、`on*`、`data-linker-call`、`data-linker-bind`、`formaction`…）只要有佔位符，整個屬性就會被移除，console 會印警告。沒有佔位符的屬性是模板作者寫的，原樣保留。

要多開屬性，在參考結構上宣告，它們一律當純文字處理：

```blade
<tr data-linker-ref-dom="budget" data-linker-ref-allow="data-status aria-busy">
```

只接受 `data-*` / `aria-*`；`data-linker-*`、`data-render-*`、`data-cg-*`、`data-state-*`、`data-param-*` 這類會被框架當成指令的，永遠不能開 —— 不然資料就能決定按鈕要呼叫哪個方法。

### 8.1 成功跑哪些、失敗跑哪些

每一步都帶一個 `on`：

| 寫法 | `on` | 什麼時候跑 |
|---|---|---|
| `->call()` / `->then()` | `then` | 呼叫成功，而且前面的步驟沒有失敗 |
| `->catch()` | `catch` | 呼叫失敗，或前面某一步丟例外 |
| `->always()` | `always` | 都跑 |

**整通呼叫失敗時 pipeline 一樣會跑**，只是起始狀態就是「已失敗」，所以只剩
`catch` 與 `always`。這條是給「一次送出的多步驟表單」用的：驗證沒過的時候，
統一的失敗處理會把訊息畫到欄位旁，但那個欄位可能在一個 `hidden` 的步驟面板裡 ——
伺服器要能同時說「順便把畫面跳回第 2 步」：

```php
return LinkerResponse::validation($errors)
    ->catch('state.set', ['scope' => 'ticketQuickWizard', 'key' => 'step', 'value' => 2]);
```

失敗時 `data` **不會**寫進客戶端狀態，只有 pipeline 會跑。

### 8.2 指令

三支，都不做自動掃描 —— 兩張表還是手上那兩張，指令只負責寫對。

| 指令 | 做什麼 |
|---|---|
| `make:linker Order` | 建元件 + 把別名寫進 `LinkerServiceProvider` |
| `make:linker-action ui.spinner target:string` | **同時**寫 PHP 的參數規格與 `actions.js` 的實作骨架 |
| `linker:list` | 列出元件 mode 與兩張表，檢查 PHP ↔ JS 一對一；不建立元件、不碰 cache/network |
| `linker:list --health` | 檢查 lifetime、Stateless route、以及本機 array/file store 的 read/write/lock；用隔離 key，結束即清理，不 flush |

`linker:list --methods` 會連每個元件的 `#[Computable]` 方法、收哪些參數、實際生效的存取規則（`@auth` / `@verified` / `@ability`，類別 + 方法合併後）一起列出來。一般 list 不實例化元件，因此動態 Referer 規則標成「執行期自訂」。

Redis 等網路 store 健康檢查不會自動執行。由操作者明確執行：

```bash
php artisan linker:list --health --allow-network-cache
```

要額外驗證 Stateless token 產生，可提供既有使用者 id；指令不查詢、不建立使用者，也不輸出 signed URL。Registry 沒有 Stateless 元件時會明確 SKIP：

```bash
php artisan linker:list --health --health-user=42
```

兩支 `make:` 都吃 `--dry-run`，先看它會寫什麼。

寫入位置靠檔案裡的標記註解定位：

```php
LinkerRegistry::registerMany([
    'customer' => CustomerLinker::class,
    // make:linker          ← 新的一行插在這裡上面
]);
```

**標記被刪掉的話指令不會猜位置**，它會把該貼的那一行印出來讓你自己貼。檔案被改過的時候，寧可多一步手動，也不要寫到錯的地方。

`linker:list` 值得掛進 CI：漏掉 JS 那一邊的症狀是「pipeline 跑到那一步才失敗」，那時已經離開發很遠了。

### 8.3 限制元件只能從哪幾頁被呼叫

```php
class TicketLinker extends LinkerComponent
{
    public function allowsRefererUrls(): array
    {
        return ['ticket.index', 'ticket.view'];   // 或 ['/ticket/*']
    }
}
```

斜線開頭比路徑（吃萬用字元），其餘比路由名稱。回空陣列（預設）= 不設限。

**這不是授權機制。** 瀏覽器不讓頁面偽造 Referer，所以它擋得住「別的網站嵌你的端點」；但 curl 想寫什麼就寫什麼。當成**縮小暴露面**用，把關還是 `#[Computable]` / `#[Authorize]` / policy。

要完全自己決定就覆寫 `allowsRefererUrlHandler(?string $referer): bool`。

總開關與細節見 [architecture.md 6.2.1](architecture.md#621-來源網址白名單)。`linker:list` 不執行元件方法：覆寫規則標「執行期自訂」，未覆寫標「不設限」。

---

### 8.4 存取控制：登入、信箱驗證、權限

三個屬性，**都可以標在類別上，也可以標在單一方法上**：

| 屬性 | 檢查 | 失敗訊息（kind=policy） |
|---|---|---|
| `#[RequiresAuth]` | `Auth::check()` | `linker.unauthenticated`（請先登入） |
| `#[RequiresVerified]` | 已登入且 `hasVerifiedEmail()`；User 沒實作 `MustVerifyEmail` 視為通過 | 沒登入同上；未驗證 `linker.unverified` |
| `#[Authorize('ability', Model::class?, arg: 'id')]` | Gate / policy，可重複標 | 無訊息的 policy |

```php
#[RequiresAuth]                          // 整個元件：每一支都要登入
#[Authorize('manage-inventory')]         // 整個元件：每一支都要過這個 Gate
class WarehouseLinker extends LinkerComponent
{
    #[Computable]
    #[RequiresVerified]                  // 這一支再加：信箱要驗證
    #[Authorize('adjust', WarehouseStock::class, arg: 'stock')]
    public function adjust(array $args): LinkerResponse { … }
}
```

規則：

- **只能疊加、不能放寬。** 類別的規則對每一支方法都生效，方法只能再加條件；沒有任何屬性能取消類別的限制。新增一支方法忘了標，結果是跟其他方法一樣嚴格，不是變成漏洞。
- **父類別的規則會繼承。** 標在共用基底類別上，子類別一律套用（PHP 的 `getAttributes()` 本身不會往上找，這裡有補）。
- **固定順序：登入 → 信箱 → 權限**，與宣告位置、寫在第幾行無關。沒登入的人拿到的是「請先登入」，不是一個看不出原因的 policy 失敗。
- **排在參數驗證之前。** 沒權限的人看不到 `#[Validate]` 的欄位規則。
- Stateful 與 Stateless 走同一個 `dispatch()`，兩種模式一樣受檢查；`#[Computable(cache: true)]` 也是先過檢查才讀快取。

**為什麼路由已經有 `auth` 還要標。** Linker 的兩條端點由各模式的元件共用。頁面路由上的 middleware（例如 `can:…`）只作用在頁面請求，Linker 呼叫的業務權限要在元件方法上宣告。路徑前綴與 URL 來源見[網站專屬端點](../site-endpoints.md)。

## 9. 什麼**不**該走 linker

| 情況 | 用什麼 | 為什麼 |
|---|---|---|
| 檔案**位元組** | FileDrop | JSON 傳不了檔案；分塊上傳有自己的協定。上傳完成後的 **file id 是純量，可以走 linker** |
| 要回一大塊 HTML | renderBlade | linker 不做 HTML |
| 純前端的顯示切換 | `data-state-toggle` | 不需要問伺服器 |
| 需要 SEO 或無 JS 可用 | 一般路由 + 表單 POST | linker 是漸進增強，不是唯一路徑 |

客戶頁的建立 / 更新 / 刪除都走 linker，包含頭像 —— 因為表單送的是 FileDrop 完成後的 `avatar_file` id，不是檔案本身。詳見 [customer-refactor.md](customer-refactor.md)。

**漸進增強**：送出鈕保留 `type="submit"`，`<form action>` 也留著。沒有 JS 時走原本的路由，有 JS 時 linker 接手。所以 `CustomerController::create()` / `update()` 沒有刪。

---

## 10. 除錯

```js
// 貼進 console：看每一次呼叫的往返
document.addEventListener('cg:state', e => console.log('state', e.detail.key, '→', e.detail.value));
```

| 症狀 | 先看 |
|---|---|
| 按了沒反應 | console 有沒有「不在任何 @linker 掛載點裡面」 |
| 一直回 `expired` | idle 或 absolute cap 已到、CSRF/session 已過期、或 Stateful 換過使用者；重新整理取得新 instance/URL |
| 一直回 `conflict` | Stateful 有呼叫帶舊 rev；伺服器鎖保證同 rev 只有一個能成功 |
| 回 `policy` 但應該有權限 | 方法忘了標 `#[Computable]`，或 `#[Authorize]` 的 `arg` 名字不對 |
| 動作沒執行 | 名字沒註冊 —— console 會說 |
| `state:write 被拒絕` | 觸發元素不在允許 `state:write` 的 `@renderObject` 裡面。**掛載點（`@linker`）與物件（`@renderObject`）是兩件事，兩個都要包到** |
| `data-linker-args="form"` 按了沒送出 | form 上有 `onsubmit="return false"` 或其他會 `preventDefault()` 的 submit handler。送出前會先對 form 派一次可取消的 `submit` 事件讓 FileDrop 這類 guard 擋下，被取消就**靜默不送** |

### dump() / dd()

Linker 方法裡可以直接 dump，內容會跟著 JSON 回來，在頁面右下角顯示成 Laravel 的除錯框（含來源檔案:行號），console 也會印一份純文字：

```php
#[Computable]
public function create(array $args): LinkerResponse
{
    $this->dump($args);                     // 可以接著鏈
    $this->dump(total: $total);             // 具名參數變成標籤
    dump($something);                       // 全域 dump() 也會被收走，不會弄壞 JSON

    $this->dd($args);                       // 中斷這次呼叫，回 kind=debug
}
```

- `dd()` 不是 ok：Stateful 不存狀態、不推進 rev，跟「到此為止」的語意一致。
- 全域 `dd()` 會 `exit`，由 shutdown 補回同樣的 JSON，並放掉 Stateful 實例鎖（否則之後每次都是「忙碌中」）。能用 `$this->dd()` 就用它 —— 它走正常收尾路徑。
- 每次回應最多 50 筆，超過的只計數。
- 只在 `APP_DEBUG=true` 送出內容。正式環境照樣攔截（不讓 HTML 弄壞 JSON），內容丟掉，只記一筆 warning。
- 除錯框放在 sandbox iframe 裡（沒有 `allow-same-origin`），Symfony 的腳本與樣式碰不到頁面；欄位形狀不對就整筆略過，不會丟例外。
- 實作：`App\Support\Linker\LinkerDumps`（伺服器）、`resources/js/linker/dumps.js`（前端）、`CaptureLinkerDumps` middleware（只掛在兩條 Linker 路由）。
