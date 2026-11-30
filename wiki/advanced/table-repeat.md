# Table：隱藏模板與重複結構

列表每一列都長一樣時，不必每次用 `render.fragment` 把整段 HTML 傳回來。做法是：

1. 頁面上放一列**隱藏的參考模板**（`data-linker-ref-dom`）。
2. Linker 方法回傳內建指令 **`dom.repeat`**，只帶資料。
3. 瀏覽器複製模板、把 `%欄位%` 填好、貼回 table。

```mermaid
flowchart LR
    T["隱藏模板列<br/>&lt;tr data-linker-ref-dom&gt;"] --> C["複製 × N"]
    D["dom.repeat<br/>{ ref, items }"] --> C
    C --> F["填 %欄位%<br/>（textContent / setAttribute）"]
    F --> P["貼回 tbody"]
    P --> B["派 cg:rendered → 綁定新列的 data-linker-call"]
```

## 完整範例：預算列表

### 模板

```blade
<div @linker('budget')>                                    {{-- 所有掛勾點都要在掛載點裡 --}}
    <p>共 <span data-linker-ref-meta="budget:total">0</span> 筆，
       第 <span data-linker-ref-meta="budget:current_page">1</span> 頁</p>

    <table>
        <thead>
            <tr><th>年度</th><th>月份</th><th>金額</th><th></th></tr>
        </thead>
        <tbody>
            {{-- 1. 隱藏模板：不顯示、不綁事件 --}}
            <tr class="hidden" data-linker-ref-dom="budget">
                <td>%year%</td>
                <td title="%lang:budget.row%">%month%</td>
                <td class="amount">%amount%</td>
                <td>
                    <button data-linker-call="delete"
                            data-linker-args='{"id": %id%}'
                            data-linker-confirm="刪除這一筆？"
                            data-linker-confirm-danger>刪除</button>
                </td>
            </tr>

            {{-- 2. 空狀態（選用）。有資料就在伺服器端先加 hidden，避免閃爍 --}}
            <tr data-linker-ref-empty="budget" @class(['hidden' => ($budgetSeed['total'] ?? 0) > 0])>
                <td colspan="4">沒有資料</td>
            </tr>
        </tbody>
    </table>

    <button data-linker-call="show" data-linker-args='{"page": 2}'>下一頁</button>

    {{-- 3. 首屏資料：嵌在頁面裡，不用再多一次往返 --}}
    @linkerRefSeed('budget', $budgetSeed ?? null)
</div>
```

### 元件

```php
class BudgetLinker extends LinkerComponent
{
    public static string $alias = 'budget';

    /** 種子與 dom.repeat 共用，兩邊的資料形狀一定一樣 */
    public static function page(int $userId, int $page = 1): array
    {
        return Budget::query()
            ->where('user_id', $userId)
            ->orderByDesc('year')
            ->paginate(20, ['id', 'year', 'month', 'amount'], 'page', $page)
            ->toArray();
    }

    #[Computable]
    #[Validate(['page' => 'nullable|integer|min:1'])]
    public function show(array $args): LinkerResponse
    {
        return $this->ok()->call('dom.repeat', [
            'ref' => 'budget',
            'items' => self::page(auth()->id(), $args['page'] ?? 1),
            'mode' => 'replace',
        ]);
    }

    #[Computable]
    #[Validate(['id' => 'required|integer'])]
    #[Authorize('delete', Budget::class, arg: 'id')]
    public function delete(array $args): LinkerResponse
    {
        Budget::query()->findOrFail($args['id'])->delete();

        return $this->show([]);
    }
}
```

### Controller

```php
public function index(): View
{
    return view('pages.budget.index', [
        'budgetSeed' => BudgetLinker::page(auth()->id()),
    ]);
}
```

## dom.repeat 參數

| 參數 | 型別 | 說明 |
|---|---|---|
| `items` | array | 陣列，或 paginator 形狀（`data` + `total` + `current_page`…） |
| `ref` | string? | 模板名稱，對應 `data-linker-ref-dom` |
| `mode` | string? | `replace`（預設）/ `append` / `prepend` |

- `replace` 會清掉同一層裡除了模板與空狀態以外的所有東西，**包含伺服器第一次渲染的列**。
- `append` 適合「載入更多」、無限捲動。

```php
// 載入更多
return $this->ok()->call('dom.repeat', ['ref' => 'budget', 'items' => $next, 'mode' => 'append']);
```

## 標記一覽

| 標記 | 作用 |
|---|---|
| `data-linker-ref-dom="名稱"` | 模板。複製本會拿掉這個屬性、`hidden` 屬性與 `hidden` class，改標 `data-linker-ref-clone` |
| `data-linker-ref-empty="名稱"` | 0 筆時顯示、有資料時隱藏 |
| `data-linker-ref-meta="名稱:欄位"` | 填 items 頂層欄位（`total`、`current_page`、`last_page`…） |
| `data-linker-ref-allow="data-x aria-y"` | 額外允許填值的純文字屬性 |
| `%欄位%`、`%a.b%` | 該列的值（可巢狀） |
| `%lang:群組.key%` | `window.trans` 的翻譯，`:欄位` 換成該列的值 |
| `@linkerRefSeed('名稱', $data)` | 首屏資料（JSON script，只套用一次） |

## 佔位符能放哪

整個流程不經過 HTML 解析器。位置由白名單決定：

| 位置 | 檢查 |
|---|---|
| `td` `th` `span` `div` `p` `a` `button` `label` `li` `option` `h1`–`h6`… 的文字 | 當文字；`script` `style` `textarea` `svg` 裡的清空 |
| `title` `alt` `placeholder` `value` `label` `datetime` `aria-label`… | 純文字 |
| `colspan` `rowspan` `min` `max` `step` `aria-value*` | 不是數字就移除 |
| `class` | 每個字只能是英數與 `- _ : / . [ ]` |
| `href`（`<a>` `<area>`）、`src`（`<img>` `<source>` `<audio>` `<video>` `<track>`） | 只放行 http(s)、mailto、tel、相對網址 |
| `data-linker-args` | 值用 JSON 編碼，結果不是合法 JSON 就移除 |

其他屬性（`id`、`name`、`style`、`on*`、`data-linker-call`…）只要有佔位符，**整個屬性會被移除**並在 console 警告。

## 選 dom.repeat 還是 render.fragment

| | `dom.repeat` | `render.fragment` |
|---|---|---|
| 傳輸 | 只有 JSON 資料 | 整段 HTML |
| 列的結構 | 每列一樣 | 可以每列不同、可含條件區塊 |
| Blade 邏輯（`@can`、`@if`） | 不能在列內用 | 可以 |
| 無 JS | 只看得到空狀態 | 首屏照常 |
| 適合 | 大表格、分頁、載入更多、即時更新 | 結構複雜的卡片、詳細頁 |

## 常見錯誤

- **模板沒在 `@linker` 裡** → `repeat()` 只在掛載點內找模板。
- **空狀態閃一下** → 伺服器端依 `total` 先加 `hidden`。
- **按鈕在複製列上沒反應** → `data-linker-call` 寫在模板上就好，貼上後會派 `cg:rendered` 自動綁定；不要寫在 `data-linker-ref-allow` 裡。
- **想用 `%id%` 當元素 id** → `id` 不在白名單，會被整個移除。改用 `data-*` 並加進 `data-linker-ref-allow`。
