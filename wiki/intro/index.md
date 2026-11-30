# 這是什麼

CG Web Framework 是蓋在 Laravel 上的實驗性框架，核心是兩個子系統：

- **renderBlade**：向伺服器要一段 Blade 片段，整段放進畫面。
- **Linker**：從 HTML 屬性呼叫 PHP 方法，拿回資料與「具名動作」。

兩者共用一個客戶端狀態存放區（**state**），所以「換掉一整塊 HTML」與「保住使用者操作到一半的狀態」不衝突。

這份 wiki 是使用教學：從「為什麼」開始，一路到能自己寫出一個完整模組。精確規格仍以 repo 裡的 `docs/` 為準。

## 兩個主張

### 一、伺服器驅動的互動不需要把狀態往返

Livewire 每次請求都帶著整份 snapshot 來回並簽章。Linker 的作法是**狀態留在伺服器，前端只拿一個不透明的 uuid**。

| | Livewire | Linker |
|---|---|---|
| 狀態放哪 | 隨每次請求往返（snapshot + HMAC） | 只在伺服器，前端拿 uuid |
| 暴露面 | 所有 public 方法與屬性 | 只有標了 `#[Computable]` 的方法 |
| 回傳什麼 | HTML diff | 資料 + 具名動作 |
| 伺服器叫瀏覽器做事 | `$this->js('任意 JS')`，等同 eval | 具名動作表，沒有 eval，CSP 不需要 `unsafe-eval` |

失敗形狀被定死成少數幾種（`validation` / `policy` / `expired` / `conflict` / `service` / `fatal`…），前端只有一個 handler。

### 二、DOM diff 是可以不要的

不做 morph、不做 diff —— 直接換掉一整段 `innerHTML`。敢這樣做，是因為「使用者操作到一半的狀態」一開始就不放在 DOM 裡。

```
使用者展開了第 3 列 → 按下「重新整理列表」→ 整塊 HTML 被換掉 → 展開狀態…還在
```

還在的原因不是 diff 保住了它，而是**它從來就不在 DOM 裡**。`open` 這個值住在記憶體的 key-value 裡，新節點一綁上去就讀回舊值。

## 子系統一覽

| 子系統 | 唯一職責 | 不做什麼 |
|---|---|---|
| **renderBlade** | HTML 運輸 | 不決定業務 |
| **state** | 客戶端記憶 + 宣告式上畫（`data-state-*`） | 不發請求 |
| **Linker** | 業務往返：呼叫進，`data` + 具名動作出 | 不回 HTML、不碰 DOM |
| FileDrop | 分塊上傳 | 不管業務 |
| modal | 彈出視窗 | 不抓資料 |
| Component | 宣告式 UI 組合 | 不重做通訊 |

三個核心模組**都不掛 `window`**。頁面唯一的入口是 HTML 屬性，而屬性要先過 `@renderObject` 的允許清單 —— 「哪一塊 DOM 被允許做什麼」寫在模板上，看一眼就知道。

## 三十秒看懂

伺服器：

```php
class CustomerLinker extends LinkerComponent
{
    public static string $alias = 'customer';

    #[Computable]                                        // 前端可以呼叫（沒標就不存在）
    #[Validate(['keyword' => 'nullable|string|max:64'])]  // 參數規則
    public function search(array $args): LinkerResponse
    {
        $this->set('keyword', $args['keyword'] ?? '');    // 狀態存伺服器

        return $this->ok(['matchCount' => $this->query()->count()])
            ->call('render.fragment', [                   // 叫瀏覽器做事（具名動作）
                'target' => '#customer-list-results',
                'name' => CustomerController::class,
                'params' => ['mode' => 'results'],
            ]);
    }
}
```

模板：

```blade
<div @linker('customer') @renderObject('customerPanel', ['render', 'state:read', 'state:write'])>
    <input type="search" data-linker-call="search" data-linker-on="input"
           data-linker-debounce="400" data-linker-args="keyword" data-state-bind="keyword">

    <p>符合 <span data-state-text="matchCount">0</span> 筆</p>

    <div id="customer-list-results">@include('partials.customer.results')</div>
</div>
```

沒有新路由、沒有 Controller、沒有 Resource、沒有前端程式碼。

設計上刻意不做的事，見[已知的取捨](./tradeoffs)。

下一步：[快速上手](/quick-start/)。
