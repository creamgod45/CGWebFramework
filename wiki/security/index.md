# 信任邊界

安全實踐的第一步是分清楚：**哪些東西你能信，哪些不能。** 這套框架把邊界畫在很明確的位置。

```mermaid
flowchart LR
    subgraph 不可信["不可信（使用者可任意改）"]
        DOM["HTML 屬性<br/>data-linker-* / data-state-*<br/>@renderObject 允許清單"]
        ST[("客戶端 state")]
        ARGS["Linker args<br/>renderBlade params"]
        REF["Referer"]
    end

    subgraph 可信["可信（只有 PHP 能改）"]
        REG["LinkerRegistry 別名表"]
        COMP["#[Computable] 方法清單"]
        ATTR["#[RequiresAuth] #[Authorize] #[Validate]"]
        INST[("Stateful 實例 state")]
        ACT["動作表"]
        WL["CanRenderCallSafely 白名單"]
    end

    DOM --> ARGS
    ST --> ARGS
    ARGS -->|"每一層都重驗"| ATTR
    ATTR --> COMP
    COMP <--> INST

    style 不可信 fill:#fee2e2,stroke:#b91c1c
    style 可信 fill:#dcfce7,stroke:#15803d
```

## 四條原則

### 1. 前端送來的一律是使用者輸入

`data-linker-args`、`data-linker-extra`、`data-param-*`、表單欄位、客戶端 state —— 使用者都能在 DevTools 改。伺服器端：

- Linker 方法沒有 `#[Validate]` 就收不到任何參數（未宣告即拒絕）。
- renderBlade 的 `params.*` 只保證是純量、長度 ≤ 2048，業務規則要在 `renderCallSafely()` 自己驗。
- `extra` 裡的 id 一樣要過 `#[Authorize]` 或 policy。

### 2. 能被呼叫的東西是一份清單，不是一個目錄

| 清單 | 位置 | 為什麼是手動 |
|---|---|---|
| Linker 元件 | `LinkerServiceProvider::registerComponents()` | 放一個檔案進目錄不該等於開一扇門 |
| 可呼叫的方法 | 標了 `#[Computable]` 的方法 | `grep '#\[Computable'` 就是攻擊面 |
| 瀏覽器動作 | `registerActions()` + `actions.js` | 伺服器最多能叫瀏覽器做的事 |
| renderBlade Controller | 用了 `CanRenderCallSafely` 的 Controller | trait 即白名單 |

### 3. 業務狀態不出伺服器

Stateful 模式下，`$this->set('step', 2)` 存在伺服器 Cache，前端只有 uuid 與 rev。前端看得到的 `step` 只是 `ok(['step' => 2])` 回傳的**顯示值**，改它不會影響伺服器判斷。

客戶端 state 只放「被改掉最多畫面怪怪的」東西。判斷法：

> 使用者自己用 DevTools 把這個值改掉，最壞會怎樣？

### 4. 伺服器不送程式碼

- Linker 回的是具名動作，不是 JS 字串，沒有 eval 路徑，CSP 不需要 `unsafe-eval`。
- 圖表 `hook()` 只能引用前端已註冊的名稱，不能傳程式碼。
- 錯誤訊息是固定文字（語系檔），伺服器例外、SQL、路徑不會出現在畫面上。

## 「開發期邊界」與「資安機制」的區別

| 東西 | 是資安機制嗎 | 它的價值 |
|---|---|---|
| `@renderObject` 允許清單 | ❌ | 模板即真相、擋手滑 |
| `allowsRefererUrls()` | ❌（縮小暴露面） | 擋別的網站嵌你的端點 |
| Stateless signed URL | ❌（完整性 + 期限） | 證明 capability 沒被竄改、沒過期 |
| `#[RequiresAuth]` / `#[Authorize]` / policy | ✅ | 真正的把關 |
| `#[Validate]` | ✅ | 參數形狀 |
| CSRF | ✅ | 跨站請求 |

接下來：[伺服器端把關](./server) → [前端與 XSS](./client) → [部署與營運](./deployment) → [審查檢查表](./checklist)。
