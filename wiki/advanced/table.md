# Table 資料表

`Table` 是參考 Filament Tables 設計的資料表元件：你宣告欄位、篩選器與分組，Table 負責讀狀態、查資料、算彙總、輸出 HTML。和 Filament 最大的不同有兩點：

1. **沒有受限的初始化環境。** Table 是一般的 PHP 物件，可以在 Controller、Blade、renderBlade 片段、Job、測試裡建立與渲染，渲染幾次都可以，同一頁放幾張都不會互相影響。
2. **沒有 Livewire。** 搜尋、篩選、排序、分頁、分組、欄位顯示與順序全部寫在 GET query string 裡，可以加書籤、可以分享，**沒有 JavaScript 也能完整操作**。JavaScript 只負責讓展開、複製、拖曳更順手。

```mermaid
flowchart LR
    Q["query string<br/>(TableState)"] --> R["Table::resolve()"]
    S["資料源<br/>Eloquent / Query Builder /<br/>Collection / array / Paginator"] --> R
    R --> T["TableResult<br/>rows・paginator・summaries"]
    T --> L["TableLayout"] --> H["HTML"]
    T --> X["匯出 / API / 測試"]
```

## 快速開始

```php
use App\Component\Table\Column;
use App\Component\Table\Filters\SelectFilter;
use App\Component\Table\Summaries\Sum;
use App\Component\Table\Table;

$table = Table::make([
    Column::make('number', '單號')->searchable()->sortable()->copyable(),
    Column::make('customer.name', '客戶')->searchable()->sortable(),   // Eloquent 關聯
    Column::make('status', '狀態')->badge(['paid' => 'success', 'pending' => 'warning']),
    Column::make('total', '金額')->money('TWD')->align('end')->sortable()
        ->summarize(Sum::make()),
])
    ->query(Order::query())
    ->filters([
        SelectFilter::make('status', '狀態')->options(OrderStatus::class)->multiple(),
    ])
    ->defaultSort('created_at', 'desc')
    ->paginate(25, [10, 25, 50]);
```

Blade 中直接輸出：

```blade
{{ $table }}
```

## 生命週期與多表格

Table 沒有全域狀態，也不依附在 Page 或 Schema 上：

- 每次 `resolve()`／`toHtml()` 都會**建立新的資料源實例**（Builder 會先 clone）與新的欄位索引，所以同一個 Table 渲染兩次結果相同，同一組 `Column` 實例放進兩張表也不會互相污染。
- 同頁多張表用 `queryStringIdentifier()` 把參數分開：`orders[search]`、`orders_page`。每張表產生的連結與表單都會**保留其他表的參數**。
- `copy()` 取得深層副本，改副本不影響原表。

```php
$base = Table::make($columns)->query(Order::query());

$paid    = $base->copy()->queryStringIdentifier('paid')->modifyQueryUsing(fn ($q) => $q->where('status', 'paid'));
$pending = $base->copy()->queryStringIdentifier('pending')->modifyQueryUsing(fn ($q) => $q->where('status', 'pending'));
```

### 生命週期掛勾

| 方法 | 時機 | 收到 |
|---|---|---|
| `modifyQueryUsing(fn ($query, TableState $state, Table $table))` | 搜尋、篩選、排序之前 | 查詢資料源：Builder；記憶體資料源：Collection（回傳值會取代原資料） |
| `afterResolve(fn (TableResult $result, Table $table))` | 資料就緒之後 | 結果物件，可記錄、預載或稽核 |

### 不渲染、只取資料

```php
$result = $table->resolve();

$result->records();                 // 這一頁的紀錄
$result->paginator;                 // Paginator / CursorPaginator / null
$result->summaries['all']['total']; // 彙總值（含 value 與格式化後的 html）
$result->state($result->rows[0], 'subtotal'); // 某列某欄的原始值（含公式）
```

匯出 CSV、提供 API、寫測試時直接用 `TableResult`，不必解析 HTML。

## 資料源

| 傳入 | 處理方式 |
|---|---|
| `->model(Order::class)`、`->query(Order::query())`、Relation（`$user->orders()`） | 資料庫端搜尋、篩選、排序、分頁、彙總 |
| `->records(DB::table('orders'))` | 同上；點號欄位視為 `table.column` |
| array、`Collection`、`LazyCollection`、Generator | 記憶體中處理 |
| `Paginator`、`CursorPaginator` | 已分頁，只負責呈現並自動加上分頁導覽 |
| Closure | 收到 Table，回傳上面任一種 |

Eloquent 的點號欄位（`customer.name`）會自動辨識為關聯：

- 搜尋、篩選走 `whereHas`；
- 排序走 `withAggregate` 子查詢（不 join，不影響分頁計數）；
- 自動 eager load，避免 N+1（`eagerLoadRelations(false)` 可關閉）。

已分頁的 Paginator 無法再正確搜尋。若你要自己查詢又想用 Table 的狀態：

```php
Table::make($columns)->records(
    fn (Table $table) => Order::search($table->getState()->search)->paginate(),
);
```

## 欄位

### 常用設定

| 方法 | 作用 |
|---|---|
| `searchable()` / `searchable(['name', 'email'])` / `searchUsing(fn ($q, $s))` | 全域搜尋 |
| `sortable()` / `sortAttribute()` / `sortUsing(fn ($q, $dir))` | 由 Table 依 query string 排序（帶 URL 或 `linkerSort()` 時改為外部排序） |
| `toggleable(hiddenByDefault: false)` | 出現在「欄位」選單，可切換顯示 |
| `collapsible()` | 收進每列的展開面板，不佔主表欄寬 |
| `copyable()` | 旁邊加複製按鈕（JavaScript 啟用後才顯示） |
| `colspan(int\|fn ($record))` | 這一格往右合併幾欄 |
| `visibleFrom('md')` | 容器小於斷點時隱藏 |
| `date()` `dateTime()` `numeric()` `money()` `limit()` `prefix()` `suffix()` | 內建格式 |
| `badge()` `boolean()` `description()` `placeholder()` | 呈現 |
| `formatStateUsing()` / `stateUsing()` | 完全自訂（優先於內建格式） |

Enum 會自動使用 `label()`（若有）或 value。

### 欄位群組（跨欄標題）

```php
use App\Component\Table\ColumnGroup;

Table::make([
    Column::make('number', '單號'),
    ColumnGroup::make('金額', [
        Column::make('price', '單價'),
        Column::make('qty', '數量'),
        Column::make('subtotal', '小計')->formula('=price * qty'),
    ])->key('amount'),
]);
```

輸出兩列表頭：群組標題 `scope="colgroup"`，其他欄位 `rowspan="2"`。群組內的欄位被切換隱藏時，群組的 colspan 會自動調整；全部隱藏時整個群組消失。

### 欄位子類別：檢視、預覽、編輯

`Column` 可以繼承。框架內建：

| 類別 | 用途 |
|---|---|
| `Columns\TextColumn` | 檢視型，與 `Column` 相同 |
| `Columns\ViewColumn` | 檢視型，以自訂 Blade view 渲染每格：`->cellView('orders.cells.status')` |
| `Columns\ImageColumn` | 預覽型，縮圖；`circular()`、`size()`、`stackLimit()`、`preview()`（新分頁看原圖）、`urlUsing(fn ($path) => Storage::url($path))`。只接受相對網址與 http(s) |
| `Columns\TextInputColumn` | 編輯型，文字／數字／日期輸入 |
| `Columns\SelectColumn` | 編輯型，下拉（陣列、enum 或 Closure） |
| `Columns\ToggleColumn` | 編輯型，開關 |

編輯型欄位有兩種送出方式：

```php
// 1. 值改變時呼叫 Linker：參數 {row, column, value, ...extra}
TextInputColumn::make('qty', '數量')->type('number')->linkerUpdate('updateCell', ['table' => 'orders']);

// 2. 表單模式（預設）：input name 為 "qty[{rowKey}]"，把 Table 放進 Form 一起送出
ToggleColumn::make('is_active', '啟用');   // 取消勾選也會送出 0
```

自訂欄位只要覆寫 `formatCellState()`：

```php
use App\Component\Table\Column;
use Illuminate\Support\HtmlString;

class ProgressColumn extends Column
{
    protected function formatCellState(mixed $state, mixed $record, int|string $rowKey, int $rowIndex): mixed
    {
        $percent = max(0, min(100, (int) $state));

        return new HtmlString('<progress max="100" value="'.$percent.'">'.$percent.'%</progress>');
    }
}
```

placeholder、description、複製按鈕、公式、排序與搜尋都由基底處理，子類別只管「怎麼畫」。

## 類 Excel 公式

公式欄位以同一列的其他欄位（或紀錄上的任何屬性）計算。解析成 AST 後以白名單函式求值，**沒有 `eval`，也無法呼叫任意 PHP**。

```php
Column::make('subtotal', '小計')->formula('=price * qty')->numeric(),
Column::make('taxed', '含稅')->formula('=ROUND(subtotal * 1.05, 0)'),           // 公式可以參照公式
Column::make('final', '折扣後')->formula('=IF(qty >= 10, subtotal * 0.9, subtotal)'),
Column::make('label', '標籤')->formula('="#" & number & " (" & UPPER(status) & ")"'),
Column::make('rate', '折扣')->formula('=[customer.discount] * 100 & "%"'),       // [方括號] 包住任意 key
```

| 類別 | 內容 |
|---|---|
| 運算子 | `+ - * / ^ %`、`&`（串接）、`= <> != < > <= >=` |
| 邏輯 | `IF` `IFS` `AND` `OR` `NOT` `IFNULL` `COALESCE` `ISBLANK` |
| 數學 | `ROUND` `FLOOR` `CEILING` `ABS` `MOD` `POWER` `SQRT` |
| 彙總 | `SUM` `AVG`／`AVERAGE` `COUNT` `COUNTA` `MIN` `MAX` |
| 文字 | `CONCAT` `UPPER` `LOWER` `LEN` `TRIM` `LEFT` `RIGHT` |

錯誤以 Excel 的錯誤值顯示在該格：`#DIV/0!`、`#VALUE!`、`#NAME?`、`#CYCLE!`（循環參照）。語法錯誤在宣告時就會丟出例外。`IF` 會短路求值，`=IF(qty = 0, 0, total / qty)` 不會除以零。

公式欄位在**記憶體資料源**可以搜尋與排序；在**資料庫資料源**不行（資料庫不知道公式），請改用 `sortUsing()`／`searchable([...])` 指定實際欄位。

## 彙總與統計

```php
use App\Component\Table\Summaries\{Average, Count, Formula, Max, Min, Sum};

Column::make('total', '金額')->money('TWD')->summarize([
    Sum::make(),                 // 全部符合條件的紀錄
    Sum::make('本頁')->page(),   // 只算這一頁
    Average::make(),
]),
Column::make('number', '單號')->summarize(Count::make()),
Column::make('subtotal')->formula('=price * qty')->summarize([
    Sum::make()->page(),
    Formula::using('=ROUND(SUM(subtotal) * 1.05, 0)', '含稅'),
]),
```

- 彙總輸出在 `<tfoot>`，「本頁小計」與「總計」各一列；有分組時每組另有小計列。
- `all()`（預設）在資料庫資料源以**一次聚合查詢**計算，不載入紀錄；記憶體資料源直接計算。
- 公式欄位、`stateUsing()` 欄位、關聯欄位無法在資料庫聚合，請用 `page()` 或記憶體資料源。
- 彙總值沿用欄位的 `money()`、`numeric()` 等格式；`useColumnFormat(false)` 或 `formatStateUsing()` 可改。
- `Formula` 彙總裡的參照代表「整欄的值」，搭配 `SUM`、`AVG` 等函式使用。

### 關聯聚合欄位

```php
Column::make('orders_count', '訂單數')->counts('orders'),
Column::make('orders_sum_total', '訂單金額')->sum('orders', 'total')->money('TWD')->sortable(),
Column::make('reviews_avg_rating', '評分')->avg('reviews', 'rating'),
```

以 `withCount`／`withAggregate` 子查詢計算，結果放在欄位 key 上，可以排序。

## 分組

```php
use App\Component\Table\Grouping\Group;

$table->groupBy(Group::make('status', '狀態')->collapsible());

// 或讓使用者選擇
$table->groups([
    Group::make('status', '狀態'),
    Group::make('customer.name', '客戶'),
    Group::make('created_at', '日期')->keyUsing(fn ($order) => $order->created_at->toDateString()),
])->defaultGroup('status');
```

- 資料先依分組欄位排序，再套用使用者選的排序（成為組內排序）。
- 每組前面一列標題（含筆數），後面一列小計（只算該組在本頁的紀錄，`summaries(false)` 可關閉）。
- `collapsible(collapsed: true)` 可收合；收合需要 JavaScript，沒有 JavaScript 時一律展開。
- 使用者只能選擇宣告過的分組。

## 篩選、搜尋、排序

| 篩選器 | 啟用條件 | 預設比對 |
|---|---|---|
| `Filter` | 勾選 | `where(field, true)` |
| `SelectFilter` | 值必須在 `options()` 內，可 `multiple()`，options 可傳 enum class | `where` / `whereIn` |
| `TernaryFilter` | 全部／是／否；`nullable()` 改判斷是否為 null | `where(field, bool)` / `whereNull` |
| `DateFilter` | 日期或起～迄區間，通過驗證才套用 | `>= 起`、`< 迄的隔天` |
| `DateTimeFilter` | 同上，精確到分鐘（`withSeconds()` 到秒） | `>= 起`、`< 迄的下一分鐘` |

- `field('customer.tier')` 指定比對欄位，同一份定義同時適用資料庫與記憶體資料源。
- 自訂：`query(fn ($query, $value))` 給資料庫、`filterRecordsUsing(fn ($record, $value): bool)` 給記憶體。
- `default()` 只在使用者還沒送出篩選表單時生效。
- 啟用中的篩選顯示為可移除的標籤。
- 排序點擊循環：升冪 → 降冪 → 回到預設。

### 日期篩選

```php
use App\Component\Table\Filters\DateFilter;
use App\Component\Table\Filters\DateTimeFilter;

DateFilter::make('created_at', '建立日期')
    ->range('2026-11-12', '2026-12-12')                        // 只能選這段期間
    ->presets(['-7d' => '最近 7 天', '-1M' => '最近一個月'])   // 時間週期快速選項
    ->default('-7d');

DateTimeFilter::make('paid_at', '付款時間')
    ->range('-30d')                                            // 過去 30 天～現在，每次渲染重算
    ->multiple(3)                                              // 最多三段時間，任一段符合即可
    ->validateOrder(false);                                    // 起晚於迄時自動對調，不報錯
```

**可接受的值**：`default()`、`range()` 與 query string 都通用。

| 形式 | 範例 |
|---|---|
| Carbon／`DateTimeInterface` | `default(now()->subWeek(), now())` |
| `CarbonPeriod` | `range(CarbonPeriod::create('2026-11-01', '2026-11-30'))` |
| 日期字串 | `'2026-11-12'`、`'2026/11/12'`、`'2026-11-12 08:30'` |
| 區間字串 | `'2026-11-12~2026-12-12'`（任一端可留空） |
| 時間週期 | `'-7d'`、`'+5h'`、`'1M2w'` |
| 陣列 | `['from' => …, 'to' => …]`、`['period' => '-7d']` |
| 多段 | 上面任一種組成的 list：`['-7d', ['2026-01-01', '2026-01-31']]` |

**時間週期語法**：`[+|-]數量單位`，可以串接多組（`1M2w`）。

- `-`：過去～現在，例如 `-3d` 是過去 3 天到現在。沒有正負號時視同 `-`。
- `+`：現在～未來，例如 `+5h` 是現在到 5 小時後。
- 單位：`s` 秒、`m` 分、`H` 時、`D` 天、`W` 週、`M` 月、`S` 季、`Y` 年。`s`／`S`、`m`／`M` 大小寫意義不同；時、天、週、年大小寫都可以。全形字（`Ｍ`、`３ｄ`）會自動轉成半形。

**驗證規則**：任一條不通過，這個篩選就不套用，錯誤訊息顯示在控制項下方，輸入值原樣回填，篩選下拉選單也會自動展開。

- 日期必須存在：`2026-02-31`、`next monday` 都會被拒絕。不接受自然語言，避免同一個字串在不同時間被解讀成不同日期。
- 起始不能晚於結束：同一天可以。`validateOrder(false)` 關閉後改為自動對調兩端。
- 必須落在 `range()` 之內：有多段範圍時，整段時間要落在其中一段裡，不能跨過中間的空檔。只填一端時，另一端會收到可選範圍的邊界，所以不會查到範圍外的資料。輸入框也會加上 `min`／`max`；依當下時間會超出範圍的 `presets()` 選項會停用並標示「超出可選範圍」。
- 段數不能超過 `multiple()` 的上限，沒設定時只能一段。

**比對方式**：結束點一律換算成「不含」的下一個單位，所以「到 12/12」包含 12/12 整天。

- `DateFilter` 只比對日期部分，送進查詢的是 `2026-11-12` 這類字串，`date` 與 `datetime` 欄位都適用，也用得到索引。
- `DateTimeFilter` 比對完整時間。只寫日期時代表整天：當起點是 00:00，當終點則包含到當天 23:59:59。
- 時間一律以 `config('app.timezone')` 解讀。

其他選項：`between(false)` 改成只選單一日期；`fromLabel()`／`toLabel()` 改起迄的無障礙標籤。

## 分頁

```php
$table->paginate(25, [10, 25, 50]);   // 預設筆數與使用者可選的選項
$table->perPageOptions([20, 50, 100]);

$table->paginationMode('length');     // 預設：LIMIT/OFFSET + COUNT 總數
$table->simplePagination();           // LIMIT/OFFSET，不 COUNT（多取一筆判斷下一頁）
$table->cursorPagination();           // 游標：不 COUNT 也不 OFFSET，適合大資料表
```

`simple` 與 `cursor` 都**不會執行 COUNT 查詢**，大資料表不必為了總數掃整張表。`cursor` 會自動補上主鍵當最後的排序鍵確保游標穩定；它無法搭配關聯排序或關聯聚合排序（游標不能用 select alias 做 WHERE），也無法搭配拖曳列排序。只有你明確加上 `Count::make()` 彙總時才會計算總數。

## 欄位切換、排序與響應式

```php
$table
    ->reorderableColumns()   // 拖曳表頭或用欄位選單的 ↑↓ 調整順序
    ->stickyHeader()         // 固定表頭
    ->stickyFooter()         // 固定彙總列
    ->maxHeight('lg')        // sm / md / lg / xl / screen，表格在自己的容器內捲動
    ->stackOn('md');         // 容器小於 md 時每筆資料變成「標籤：值」卡片
```

- 欄位顯示（`columns[]`）與順序（`order[]`）都寫進 URL，重新整理不會遺失。
- 有 JavaScript 時欄位切換與排序**不必重新載入**；版面含跨欄（`ColumnGroup`、`colspan`、轉置）時會改為導向新 URL，由伺服器重新輸出，避免前端算錯 colspan。
- `ColumnGroup` 內的欄位只能在群組內拖曳。
- 響應式使用 **container query**：表格放在窄側欄也會正確堆疊或隱藏欄位，不看整個視窗寬度。

## 轉置

```php
Table::make([
    Column::make('price', '月費')->money('TWD')->summarize(Average::make()),
    Column::make('seats', '席位'),
    Column::make('sso', 'SSO')->boolean(),
])
    ->records($plans)
    ->transpose()
    ->recordTitle('name');   // 每一欄的標題：欄位 key 或 fn ($record) => ...
```

欄位變成列（`th scope="row"`）、紀錄變成欄，適合方案或規格比較。彙總會以額外的欄出現在最右邊。轉置不支援 `groups()`、`detail()` 與 `reorderable()`。

## 展開列

```php
Column::make('note', '備註')->collapsible(),
Column::make('address', '收件地址')->collapsible(),

$table->detail(fn (Order $order) => view('orders.timeline', compact('order')));
```

切換鈕是真實的 `#anchor`：沒有 JavaScript 時靠 CSS `:target` 展開一列；有 JavaScript 時可以同時展開多列並維護 `aria-expanded`。

## 拖曳列排序

```php
$table->reorderable('position', 'reorderRows', ['table' => 'tasks']);
```

放開時呼叫 Linker 方法，參數為 `{order: [rowKey...], offset, column, ...extra}`。伺服器端：

```php
use App\Component\Table\Table;
use App\Support\Linker\LinkerResponse;

#[Computable]
#[Validate([
    'order' => 'required|array|max:500',
    'order.*' => 'integer',
    'offset' => 'integer|min:0',
])]
public function reorderRows(array $args): LinkerResponse
{
    Table::persistOrder(
        Task::where('project_id', $this->projectId),   // 只會更新這個範圍內的紀錄
        $args['order'],
        'position',
        (int) ($args['offset'] ?? 0),
    );

    return $this->ok([]);
}
```

編輯型欄位的 `linkerUpdate('updateCell')` 也是同樣的寫法，參數為 `{row, column, value, ...extra}`；請務必在方法內驗證 `column` 是否在允許清單中。

- `persistOrder()` 只更新**查詢範圍內**、且在 `$order` 中的紀錄，被竄改的 key 不會影響範圍外的資料。
- 啟用後預設依該欄升冪排序；使用者改以其他欄位排序或啟用分組時，拖曳會暫停。
- 鍵盤：聚焦拖曳把手後按 ↑↓。
- 表格需要放在該 Linker 的掛載點內；拖曳需要 JavaScript。

## 用 Linker 動態載入與操作表格

預設每個操作都是整頁 GET 導覽。表格改放進 Linker 掛載點、搭配 `@renderAuto` 時，可以做到「頁面先送骨架、表格載入後才取回；排序、篩選、換頁、切換欄位都只重畫表格」。`/table-demo` 頁尾有 Stateless 與 Stateful 兩個完整範例（需要登入）。

**1. 表格**：`linkerNavigation()` 讓表格內的連結與工具列表單改呼叫 Linker，參數是目標狀態的 query string。

```php
public function renderCallSafely(array $params = [], string $method = 'components'): View
{
    parse_str((string) ($params['query'] ?? ''), $input);   // 不可信，Table 只接受宣告過的值

    $table = $this->ordersTable()
        ->queryStringIdentifier('orders')
        ->linkerNavigation('navigate')                         // 呼叫外層掛載點的 navigate()
        ->request(Request::create(route('orders.index'), 'GET', $input));

    return view('orders.table', compact('table'));
}
```

**2. 頁面**：掛載點與 `@renderObject` 放在不會被重畫的外層，表格塞在裡面的容器。

```blade
<section @linker('orders') @renderObject('orders', ['render', 'state:read', 'state:write'])>
    <div id="orders-table" @renderAuto(\App\Http\Controllers\OrderController::class, 'components', [])>
        {!! \App\Component\Skeleton\Skeleton::make('載入訂單')->lines(8)->toHtml() !!}
    </div>
</section>
```

**3. Linker**：收到 `query` 後回 `render.fragment` 重畫容器。

```php
#[Computable]
#[Validate(['query' => 'nullable|string|max:2000'])]
public function navigate(array $args): LinkerResponse
{
    return $this->ok()->call('render.fragment', [
        'target' => '#orders-table',
        'name' => OrderController::class,
        'params' => ['query' => (string) ($args['query'] ?? '')],
    ]);
}
```

兩種模式的差別只在 Linker 這一層：

| | Stateless | Stateful |
|---|---|---|
| 表格狀態在哪 | 每次呼叫都由前端送上完整 query | 存在伺服器的 Linker instance |
| 伺服器能做的事 | 照著送來的狀態重畫 | 不帶參數就能依記住的狀態重畫，也能保存歷史做「上一步」 |
| 重新整理頁面 | 回到預設狀態 | 建立新的 instance，回到預設狀態 |

其他行為：

- 連結的 `href` 仍是完整網址，用新分頁開啟或沒有 JavaScript 時照常整頁運作。
- 目前狀態記在表格的 `data-table-url`，不寫進網址列；同頁多張表各自獨立。
- `linkerNavigation()` 的第二個參數是固定併進呼叫參數的值，例如 `['mode' => 'archive']`，不能包含 `query`。
- 分頁連結以 `request()` 指定的網址為基準，在 render-blade 或 Linker 重畫時也不會指向端點本身。

## Query string 參考

| 狀態 | 無 identifier | `queryStringIdentifier('orders')` |
|---|---|---|
| 搜尋 | `search` | `orders[search]` |
| 排序 | `sort`、`direction` | `orders[sort]`、`orders[direction]` |
| 篩選 | `filters[status]` | `orders[filters][status]` |
| 每頁 | `per_page` | `orders[per_page]` |
| 欄位顯示 | `columns[]` | `orders[columns][]` |
| 欄位順序 | `order[]` | `orders[order][]` |
| 分組 | `group`（`-` 表示不分組） | `orders[group]` |
| 分頁 | `page`（cursor：`cursor`） | `orders_page`（`orders_cursor`） |

測試或片段渲染時可以用 `state([...])`／`request($request)` 直接指定狀態。

## 安全邊界

- 排序只接受宣告為 `sortable()` 的欄位；分組只接受宣告過的 `Group`；`SelectFilter` 只接受 options 內的值；每頁筆數只接受宣告的選項。其他值一律忽略。
- 搜尋字串截斷到 200 字，所有值以 binding 傳入查詢。
- 欄位、篩選、分組、識別碼名稱在宣告時就以白名單驗證。
- cell 內容預設 escape；只有 `Htmlable`（元件、`HtmlString`）才當作可信 HTML。
- 公式只能使用白名單函式，無法執行任意程式。
- `ImageColumn` 會略過 `javascript:`、`data:` 等網址。

## 沒有 JavaScript 時

| 功能 | 無 JavaScript | 有 JavaScript |
|---|---|---|
| 搜尋、篩選、排序、分頁、分組、每頁筆數 | GET 表單與連結 | 相同 |
| 欄位顯示 | 送出欄位選單 | 即時切換 |
| 欄位順序 | 改 URL 的 `order[]` | 拖曳或 ↑↓ |
| 展開列 | `:target` 一次一列 | 多列同時展開 |
| 群組收合、複製、拖曳列 | 不提供（按鈕不顯示） | 可用 |

完整示範見 `/table-demo`（`CG_COMPONENT_SHOWCASE=true` 時開啟）。
