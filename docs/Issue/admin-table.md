# 管理端表格：bulk action 與 record action

管理型表格是這套設計最容易寫歪的地方 —— 它同時有三種狀態，而它們**不該住在同一層**。

---

## 1. 三種狀態，三個歸屬

```mermaid
flowchart TB
    subgraph 客戶端狀態["客戶端狀態（state.js）"]
        SEL["勾選了哪幾列<br/>issueAdminSelection:ids"]
        CNT["selectedCount / hasSelection"]
        FLD["篩選欄當下的值"]
    end

    subgraph 伺服器端狀態["伺服器端狀態（IssueAdminLinker）"]
        SORT["排序欄位與方向"]
        PAGE["目前頁碼"]
        FILT["生效中的篩選條件"]
    end

    subgraph HTML["renderBlade"]
        ROWS["#issue-admin-rows 資料列"]
    end

    SEL --> CNT --> BULK["批次動作列<br/>data-state-show"]
    FLD -->|"送出時當參數"| FILT
    FILT --> ROWS
    SORT --> ROWS
    PAGE --> ROWS

    style SEL fill:#4f46e5,color:#fff
    style SORT fill:#0f766e,color:#fff
```

| 狀態 | 住哪 | 為什麼 |
|---|---|---|
| **勾選** | 客戶端 | 選了什麼**不需要伺服器知道**。每勾一次打一趟伺服器既慢又浪費 token 池 |
| **排序 / 分頁 / 生效篩選** | 伺服器 | 它們決定查詢。放前端的話，每次重畫都要把它們原封不動送回來，而且會被竄改 |
| **資料列** | renderBlade | HTML 不經過 linker |

**分錯會怎樣**：勾選放伺服器 → 每次點 checkbox 都是一次請求；排序放前端 → 重新整理後回到預設，而且可以送任意欄位進 `orderBy`。

---

## 2. Record action（單列動作）

單列動作**不需要勾選**，所以完全是屬性，沒有 JS。

### 指派處理者

```blade
<select data-linker-call="assign"
        data-linker-on="change"
        data-linker-args='{"id": {{ $issue->id }}}'>
    <option value="">尚未指派</option>
    @foreach($handlers as $handler)
        <option value="{{ $handler->id }}" @selected($issue->handler_id === $handler->id)>{{ $handler->name }}</option>
    @endforeach
</select>
```

`data-linker-args` 給的是固定的 `id`，下拉自己的值由 linker 從欄位收。伺服器端：

```php
#[Computable]
#[Validate(['id' => 'required|integer', 'user' => 'nullable|integer'])]
public function assign(array $args): LinkerResponse
{
    // policy 在這裡，不在模板
    if (! Auth::user()->can('assign', $issue)) {
        return LinkerResponse::policy();
    }
    …
    return $this->table()->call('ui.toast', [...]);
}
```

### 單列狀態

```blade
@foreach($issue->status->allowedForHandler() as $target)
    <button data-linker-call="status"
            data-linker-args='{"id": {{ $issue->id }}, "status": "{{ $target->value }}"}'>
        {{ $target->label() }}
    </button>
@endforeach
```

畫出來的是**伺服器認為現在允許的**轉移。硬送別的狀態會被 `IssueService::transition()` 擋下 —— 模板只是把規則呈現出來。

**每個動作最後都回同一塊**：`IssueAdminLinker::table()` 產生一個重畫 `#issue-admin-rows` 的 `render.fragment`，差別只在附帶的 toast。

---

## 3. Bulk action（批次動作）

### 為什麼這裡需要一支 JS

屬性層有 `data-linker-args="form"`（收表單）與具名欄位，但**沒有「把客戶端狀態裡的陣列塞進參數」的寫法**。這是整個模組唯一的模組級 JS：

```js
export const IssueAdminBulkEvent = make('issueAdminBulk', function (element) {
    const list = ids();                     // 從 issueAdminSelection 撈
    if (list.length === 0) return null;

    const args = { ids: list };
    if (action === 'bulkStatus') args.status = scope.get('bulkStatus', '');

    return callLinker(element, action, args);
});
```

`callLinker()` 是 linker.js 給 bundle 內部用的程式式入口，一樣過 `permit()` —— 所以模板仍然是真相。

要把這支也消掉的話，需要一個新屬性（例如 `data-linker-args-from-state="ids"`）。目前不做：加原語要有第二個案例才划算，現在只有一個。

### 勾選怎麼運作

```blade
{{-- 表頭 --}}
<input type="checkbox" data-cg-event="issueAdminSelectAll" data-cg-on="change">

{{-- 每一列 --}}
<input type="checkbox" data-issue-select="{{ $issue->id }}"
       data-cg-event="issueAdminSelect" data-cg-on="change">

{{-- 批次動作列：選到東西才出現 --}}
<section class="issue-admin-bulk" data-state-show="hasSelection">
    已選取 <span data-state-text="selectedCount">0</span>
</section>
```

勾選寫進 `issueAdminSelection` 命名空間，計數寫進表格自己的命名空間（`issueAdmin`）給 `data-state-show` / `data-state-text` 用。

**分成兩個命名空間是刻意的**：批次動作完成後伺服器回

```php
->then('state.clear', ['scope' => 'issueAdminSelection']);
```

清掉勾選但**不動篩選條件**。合在一起就得寫「清除某幾個 key」的邏輯，那又是一個新原語。

### 伺服器端：逐張過 policy

```php
foreach (Issue::whereKey($args['ids'])->get() as $issue) {
    if (! $actor->can('transition', $issue)) { $skipped++; continue; }

    $service->transition($issue, $actor, $target, asHandler: true) ? $done++ : $skipped++;
}

return $this->table(['selected' => []])
    ->call('ui.toast', ['message' => __('issue.bulk_result', compact('done', 'skipped'))])
    ->then('state.clear', ['scope' => 'issueAdminSelection']);
```

三個要點：

1. **ids 完全不可信** —— 客戶端狀態可以被改，每一張單都要重新問 policy。
2. **擋下來算「跳過」不是整批失敗**。使用者選了 50 張、其中 3 張沒權限，正確結果是做 47 張並告訴他跳過 3 張，而不是整批 403。
3. **上限 200**（`#[Validate(['ids' => 'max:200'])]`）。同步處理再多會逾時，要更多就得改成佇列。

---

## 4. 排序與分頁

### 排序：欄位白名單

```php
protected const SORTABLE = ['code', 'status', 'product', 'updated_at', 'created_at'];

$by = in_array($args['by'], self::SORTABLE, true) ? $args['by'] : 'updated_at';
```

把 query string 直接塞進 `orderBy()` 除了注入風險，還有一個比較隱形的問題：**使用者可以拿沒有索引的欄位排序**，讓每次查詢都全表掃描。白名單同時擋掉兩者。

「同一個欄位再點一次換方向」的判斷也在伺服器 —— 所以重新整理之後排序還在。

### 分頁不能用 `<a href>`

```blade
<button data-linker-call="page" data-linker-args='{"page": {{ $issues->currentPage() + 1 }}}'>下一頁</button>
```

Paginator 預設產生的是連結，點下去是整頁導向 → `pagehide` → **客戶端狀態全部歸零**（勾選、篩選欄的值都在那裡）。這是 Notebook 模組記下來的教訓，這裡直接避開。

---

## 5. 重畫範圍

```
partials/admin/issue/table.blade.php   外殼：工具列 + 批次列 + 表頭 + 注入點
partials/admin/issue/rows.blade.php    只有資料列 + 分頁 ← 只重畫這塊
```

拆開的兩個理由：

1. **焦點**：搜尋框在外殼裡，重畫資料列時它不會被換掉，打字時游標不會跳。
2. **自我巢狀**：注入點如果就是掛載點本身，重畫會在自己裡面長出第二個自己。

重畫後勾選框都回到未勾選 —— 所以伺服器才要在批次動作後回 `state.clear`，兩邊才不會不同步（畫面沒勾但狀態裡還有 id）。

---

## 6. 管理入口不要自己跑進選單

`MenuViewComposer` 會把某個前綴底下**所有無參數的 GET 路由**自動變成子選單。管理端如果叫 `issue.admin`，每個使用者都會看到「管理」入口，點進去才被擋 —— 難看且洩漏功能存在。

所以路由名稱是 `admin.issue.index`，不在 `issue.*` 群組裡。

---

## 7. 這一頁驗了什麼

`tests/Feature/Regression/IssueRegressionTest.php` 的管理端段落：

| 檢查 | 意義 |
|---|---|
| 非管理員拿不到管理端資料 | policy 有生效 |
| config 白名單可以授予管理員 | 兩段式判定的第二段可用 |
| **收回權限後管理端立刻被擋** | 剛才的通過真的是靠 policy，不是別處漏放行 |
| 排序欄位有白名單 | 送 `password` 會落回 `updated_at` |
| 批次改狀態可用 | 主要路徑 |
| 批次動作完成後清掉勾選 | pipeline 含 `state.clear` |
| 表格模板的觸發都在邊界內 | 每個 `data-linker-call` 都在 `@linker` + `@renderObject` 裡 |

最有價值的是第三條：只驗「有權限時能做」會漏掉「沒權限時也能做」。
