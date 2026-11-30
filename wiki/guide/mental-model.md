# 心智模型

讀完這頁，你應該能回答：「這個值該放哪裡？這件事該叫誰做？」

## 三個角色，不重疊

```mermaid
flowchart LR
    subgraph 瀏覽器
        DOM["模板屬性<br/>data-linker-* / data-state-*"]
        LJ["linker.js<br/>送請求、收結果"]
        ACT["actions.js<br/>具名動作表"]
        ST[("state.js<br/>客戶端記憶")]
        RB["renderBlade.js<br/>HTML 運輸"]
    end

    subgraph 伺服器
        LC["LinkerComponent<br/>#[Computable] 方法"]
        CT["Controller<br/>renderCallSafely()"]
    end

    DOM -->|呼叫哪支方法 + 參數| LJ
    LJ -->|JSON| LC
    LC -->|data + pipeline| LJ
    LJ -->|data| ST
    ST -->|data-state-* 自己上畫| DOM
    LJ -->|pipeline| ACT
    ACT -->|render.fragment| RB
    RB -->|明挑的 params| CT
    CT -->|HTML 片段| RB
    RB -->|插入後重新掃描| DOM

    style ST fill:#4f46e5,color:#fff
```

| 系統 | 唯一職責 | 不做什麼 |
|---|---|---|
| **Linker** | 業務往返：呼叫進、`data` + `pipeline` 出 | 不回 HTML、不碰 DOM |
| **renderBlade** | HTML 運輸 | 不決定業務 |
| **state** | 客戶端記憶 + 宣告式上畫 | 不發請求 |

Linker 想換一塊 HTML，是回一個 `render.fragment` 動作請 renderBlade 去做 —— 它自己不產 HTML。

## 四句話

1. **狀態不住在 DOM 裡。** DOM 只是顯示器，換掉顯示器不影響內容。
2. **名稱就是命名空間。** 兩個 `@renderObject` 叫不同名字，狀態就完全隔離；同一份模板可以放兩次。
3. **宣告式只負責顯示與記錄。** 「算東西」寫成 CGEvent，或讓伺服器回值。
4. **狀態不出瀏覽器。** 要讓伺服器知道，自己挑值放進 `params`，伺服器再驗一次。

## 兩種「狀態」，別搞混

| | 客戶端 state | Linker 伺服器狀態（Stateful） |
|---|---|---|
| 住在哪 | 分頁的 JS 記憶體 | 伺服器 Cache，前端只有 uuid |
| 誰能改 | 使用者（DevTools 也行） | 只有 PHP |
| 適合放 | 分頁、展開、篩選、未存檔輸入 | 精靈走到第幾步、跨呼叫的業務暫存 |
| 不可以放 | 權限、金額、任何要被信任的東西 | 要撐過重新整理的資料（請寫 DB） |
| 撐過重新整理？ | 不會 | 不會 |

判斷法：**「使用者自己用 DevTools 把這個值改掉，最壞會怎樣？」** 答案是「畫面怪怪的」就放客戶端；答案是「他拿到不該有的東西」就放伺服器或 DB。

## 該叫誰？

| 我想要… | 用 |
|---|---|
| 切分頁、展開收合、顯示/隱藏 | `data-state-*`（不需要伺服器） |
| 重畫一塊列表 / 詳細頁 | renderBlade（`data-cg-event="renderBlade"` 或 Linker 回 `render.fragment`） |
| 存資料、驗證、查重、算金額 | Linker 的 `#[Computable]` 方法 |
| 同樣結構的列表，只換資料 | Linker 回 `dom.repeat` |
| 上傳檔案位元組 | FileDrop（完成後的 file id 再走 Linker） |
| SEO、無 JS 可用 | 一般路由 + 表單 POST |

## 屬性是唯一入口

整個框架不在 `window` 上掛任何東西。頁面要做事，只能寫 HTML 屬性：

- `@renderObject('名稱', [允許清單])` —— 這塊 DOM 被允許做什麼（`render` / `state:read` / `state:write`）
- `@linker('alias')` —— 這塊 DOM 屬於哪個 Linker 元件

**這兩個是兩件事，兩個都要包到。** 掛了 `@linker` 但用了 `data-state-bind`，還是要 `@renderObject` 給 `state:write`。

接下來可以先讀 [renderBlade](/render-blade/)，或直接跳到 [Linker](/linker/)。
