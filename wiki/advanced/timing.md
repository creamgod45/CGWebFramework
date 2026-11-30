# 時序執行方式

一次點擊從觸發到畫面更新，中間每一步誰先誰後。弄清楚這個，「為什麼畫面閃了一下」「為什麼第二次呼叫被拒」這類問題就有答案。

## 全貌

```mermaid
sequenceDiagram
    autonumber
    actor U as 使用者
    participant E as 觸發元素
    participant Q as 掛載點佇列
    participant S as 伺服器（Linker）
    participant ST as 客戶端 state
    participant P as Pipeline
    participant RB as renderBlade

    U->>E: click / input
    E->>E: debounce、最低間隔、確認框
    E->>Q: enqueue（同一個 @linker 依序）
    Q->>E: busy（disabled）
    Q->>S: POST { uuid, rev, method, args }
    S->>S: 鎖實例 → 檢查 → 執行 → 寫回 → rev+1 → 放鎖
    S-->>Q: { ok, data, pipeline }
    alt ok
        Q->>ST: 1. data 寫進 state（綁定同步重畫）
        Q->>P: 2. 依序 await 每一步 then / always
        P->>RB: render.fragment
        RB-->>P: 插入 → script → CGEvent → bindState → auto
    else 失敗
        Q->>E: 1. 統一錯誤處理（欄位錯誤 / toast）
        Q->>P: 2. 只跑 catch / always
    end
    Q->>E: 還原 busy
    Q->>Q: 下一個排隊的呼叫
```

## 1. 觸發前：debounce、間隔、確認

| 順序 | 機制 | 效果 |
|---|---|---|
| ① | `data-linker-debounce` | 等使用者停手 |
| ② | 互動最低間隔（預設 0.8 秒） | 太快的第二下：按鈕丟棄、欄位保留最後一次稍後補送 |
| ③ | `data-linker-confirm` | 使用者確認才繼續 |
| ④ | form 的可取消 `submit` 事件 | FileDrop 等 guard 可以擋下 |

## 2. 排隊：同一個掛載點一次一個

前端對每個 `@linker` 掛載點維護一條 **Promise 佇列**。同一個掛載點上的呼叫**依序**送出、依序套用回應：

- 不會出現「第二個請求先回來、把第一個的結果蓋掉」。
- Stateful 模式下 rev 才對得上。
- 不同掛載點之間互不等待，可以並行。

```
#orders 掛載點：  search ──▶ search ──▶ delete       （依序）
#chart  掛載點：  load ──▶ load                      （與上面並行）
```

## 3. 伺服器：鎖與 rev（Stateful）

```mermaid
flowchart LR
    A[收到呼叫] --> B{取得實例鎖<br/>等最多 3 秒}
    B -->|逾時| X1[service：忙碌中]
    B --> C{rev 相符？}
    C -->|否| X2[conflict]
    C --> D[read → dispatch → write]
    D --> E[rev + 1，放鎖]
```

- 鎖住的範圍是同一個實例的 read → dispatch → write。
- 帶舊 rev 的請求（例如兩個分頁共用同一份 HTML）回 `conflict`。
- `dd()` 不推進 rev、不存狀態。

**Stateless** 沒有實例鎖，同一個 URL 的呼叫可以並行；寫入的正確性由 DB transaction、unique constraint、idempotency 保證。

## 4. 回應：先寫 state，再跑 pipeline

成功時順序固定：

1. `data` 的每個 key 寫進客戶端 state → 訂閱它的 `data-state-*` **同步**重畫。
2. 依序執行 pipeline。

反過來的話，`dom.scrollTo` 會捲到還沒更新的畫面。

命名空間是在**綁定當下**就決定的，不是回應回來才查 —— 因為前一個 pipeline 的 `render.fragment` 可能已經把觸發元素換掉了。

## 5. Pipeline：依序、等待、失敗跳 catch

```php
return $this->ok()
    ->call('ui.confirm', ['message' => '同時寄通知信？'])   // ① 等使用者回答
    ->then('render.fragment', [...])                         // ② 等片段插入完成
    ->then('dom.scrollTo', ['target' => '#list'])            // ③
    ->catch('ui.toast', ['level' => 'error', 'message' => '畫面更新失敗'])
    ->always('form.focus', ['target' => '#keyword']);
```

| 規則 | 說明 |
|---|---|
| 依序 `await` | 每一步完成（含 Promise）才跑下一步 |
| 起始狀態 | 呼叫成功 = 未失敗；呼叫失敗 = 已失敗 |
| `then` | 未失敗才跑 |
| `catch` | 已失敗才跑 |
| `always` | 都跑 |
| 某一步丟例外或動作未註冊 | 狀態變成已失敗，後面的 `then` 全部略過 |
| 上限 | 20 步 |

`ui.confirm` 回 `Promise<boolean>`，pipeline 會等它；它只是等待使用者回應，**不會**因為使用者按取消就把狀態變成失敗。需要「取消就停」的流程，請把確認放在觸發端（`data-linker-confirm`），或拆成兩次呼叫。

### 呼叫失敗時

```php
return LinkerResponse::validation($errors)
    ->catch('state.set', ['scope' => 'wizard', 'key' => 'step', 'value' => 2]);
```

1. 統一錯誤處理先跑（欄位錯誤畫上去）。
2. `data` **不會**寫進 state。
3. pipeline 從「已失敗」開始，只跑 `catch` / `always`。

## 6. renderBlade 插入之後

`render.fragment` 是 pipeline 裡最常見的非同步步驟。它完成的定義是：

```
換掉 innerHTML
  → 執行片段裡的 inline <script>
  → CGEvent.bind()
  → bindState()        （data-state-init → 其餘綁定讀回 state）
  → renderBladeAuto()  （片段裡的 @renderAuto 再發請求）
  → 派 cg:rendered     （新的 data-linker-call、圖表、種子在這時綁定）
```

所以 pipeline 的下一步（例如 `dom.scrollTo`）看到的是**已經綁好**的新內容。

片段指紋命中（`unchanged`）時不換 HTML、也不重跑 script 與綁定 —— inline script 不是冪等的；`cg:rendered` 照發，`detail.unchanged` 為 `true`。要強制重跑就帶 `fresh: true`。

## 7. 巢狀呼叫

動作可以透過 `context.callLinker()` 在**同一個掛載點**再呼叫一支方法。因為已經持有佇列，它會直接執行，不會排到隊尾而死鎖。跨掛載點的巢狀呼叫會被拒絕。

## 常見時序問題

| 症狀 | 原因 | 解法 |
|---|---|---|
| 第二次呼叫回 `conflict` | 兩份頁面共用同一個實例，或 `@linker` 在被重畫的片段裡 | 掛載點放外層 |
| 捲動到舊位置 | 自己寫的動作沒回 Promise，pipeline 沒等它 | 動作回 Promise |
| 欄位錯誤閃一下又消失 | 同元素兩組觸發的回應互蓋 | 已由「後來的取消先前的」處理；確認沒有自己另外送請求 |
| 存檔後表單又出現舊值 | 先 `fresh` 重畫，state 還有舊值 | 先 `state.clear` 再 `render.fragment(fresh)` |
| 連點送出兩次 | — | 框架已有最低間隔與 busy；寫入仍應冪等 |
