# 物件與允許清單

`@renderObject` 宣告「這一塊 DOM 被允許做什麼」，名稱同時是狀態的命名空間。

## 語法

```blade
@renderObject('customerPanel', ['render', 'state:read', 'state:write'])
```

輸出：

```html
data-render-blade-object="customerPanel" data-render-allow="render state:read state:write"
```

| 動作 | 允許什麼 |
|---|---|
| `render` | `data-cg-event="renderBlade"`、`data-render-auto` |
| `state:read` | `data-state-text` / `-show` / `-class` / `-is` / `-is-class` |
| `state:write` | `data-state-bind` / `-set` / `-toggle` / `-init` |

名稱為空或動作打錯字，PHP 端就會丟 `InvalidArgumentException` —— 錯字在開發期就擋掉。

## 判定規則

```mermaid
flowchart TD
    A["permit(element, action)"] --> B["往上找最近的<br/>[data-render-blade-object]"]
    B -->|找到| H{"action 在<br/>data-render-allow 裡？"}
    B -->|碰到 ShadowRoot| D["跳到 host 繼續找"] --> B
    B -->|到 document 都沒有| F["拒絕 + console.warn"]
    H -->|否| I["拒絕 + console.warn<br/>印出實際清單"]
    H -->|是| J["通過，回傳命名空間"]

    style F fill:#b91c1c,color:#fff
    style I fill:#b91c1c,color:#fff
    style J fill:#15803d,color:#fff
```

- **最近的祖先說了算，不繼承。** 內層物件沒寫 `state:write`，外層有也一樣拒絕。
- **跨 shadow root。** `isolated` 模式的片段在 shadow DOM 裡，碰到邊界會跳到 host 繼續找。
- **拒絕不丟例外。** 一律 `console.warn` + 該動作不執行，漏一個屬性不會讓整頁掛掉。

## 它不是資安機制

使用者當然可以自己在 DevTools 加屬性。`@renderObject` 的價值是：

1. **模板就是真相** —— 看 Blade 就知道這塊能做什麼，不用追 JS。
2. **擋掉手滑** —— 唯讀區塊不給 `state:write`，誤綁會在 console 看到。

真正的把關永遠在伺服器。

## 最小權限

```blade
{{-- 唯讀的摘要卡片：只要 state:read --}}
<aside @renderObject('summary', ['state:read'])>
    <span data-state-text="@cartCount">0</span>
</aside>

{{-- 篩選面板：要寫入，也要觸發重畫 --}}
<section @renderObject('filters', ['render', 'state:read', 'state:write'])>
    ...
</section>
```

## 同一份模板放兩次

```blade
<section @renderObject('calcA', ['render', 'state:read', 'state:write'])>@include('partials.calculator')</section>
<section @renderObject('calcB', ['render', 'state:read', 'state:write'])>@include('partials.calculator')</section>
```

模板裡的 key 一個字都不用改，`calcA:display` 與 `calcB:display` 是兩個獨立的值。
