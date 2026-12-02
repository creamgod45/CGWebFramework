# Table：資料源、篩選、可切換與可摺疊欄位

> 完整的使用者文件（含分組、彙總、類 Excel 公式、欄位群組、欄位子類別、轉置、cursor 分頁、拖曳排序、RWD）在 wiki：[進階 › Table 資料表](../../wiki/advanced/table.md)。本文件保留設計決策與內部結構。

## 內部結構

```text
Table（設定、狀態、resolve）
├── TableState            query string ⇄ 狀態值物件
├── Source/TableSource    QuerySource / CollectionSource / PaginatorSource
├── ColumnSet             單次 resolve 的欄位索引，解析公式參照與循環偵測
├── Formula/Expression    類 Excel 公式：tokenizer → Pratt parser → AST 白名單求值
├── Summaries/*           Sum / Average / Min / Max / Count / Formula
├── Grouping/Group        分組
├── TableResult           resolve() 的結果，與渲染無關
└── TableLayout           TableResult → Blade 結構（表頭列、區段、彙總列、轉置、工具列）
```

設計原則：

- **無共享可變狀態**：Column、Filter、Group 宣告後在渲染中只被讀取；每次 `resolve()` 建立新的資料源（clone 查詢）與 `ColumnSet`。同一個 Column 實例放進多張表、同一張表渲染多次都安全。
- **資料與呈現分離**：`resolve()` 回傳 `TableResult`，匯出／API／測試不必經過 HTML。
- **伺服器是狀態的權威**：所有互動都有 GET URL；JavaScript 只做即時化，遇到跨欄版面（`data-table-layout="complex"`）就導向新 URL 由伺服器重算。
- **白名單**：排序、分組、篩選值、每頁筆數、公式函式都必須事先宣告。

設計參考 Filament Tables：宣告欄位與篩選器，Table 負責從 query string 讀狀態、交給資料源執行、再渲染。和 Filament 不同的是，這裡沒有 Livewire：每一種狀態都是真實的 GET URL，可加入書籤、可分享，**無 JavaScript 也能搜尋、篩選、排序、分頁與切換欄位**。

## 完整範例

```php
use App\Component\Table\Column;
use App\Component\Table\Filters\Filter;
use App\Component\Table\Filters\SelectFilter;
use App\Component\Table\Filters\TernaryFilter;
use App\Component\Table\Table;

$table = Table::make([
    Column::make('number', '單號')->searchable()->sortable(),
    Column::make('customer.name', '客戶')->searchable()->sortable(),   // Eloquent 關聯
    Column::make('status', '狀態')->badge(['paid' => 'success', 'pending' => 'warning']),
    Column::make('total', '金額')->money('TWD')->align('end')->sortable(),
    Column::make('created_at', '建立時間')->dateTime()->sortable()->toggleable(),
    Column::make('internal_code', '內部代碼')->toggleable(hiddenByDefault: true),
    Column::make('note', '備註')->collapsible()->placeholder('—'),       // 收進展開面板
    Column::make('shipping.address', '地址')->collapsible(),
])
    ->query(Order::query())                 // 或 ->model(Order::class)
    ->filters([
        SelectFilter::make('status', '狀態')->options(OrderStatus::class)->multiple(),
        SelectFilter::make('tier', '客戶等級')->field('customer.tier')->options(['gold' => '金卡', 'silver' => '銀卡']),
        TernaryFilter::make('shipped', '出貨')->field('shipped_at')->nullable(),
        Filter::make('recent', '最近 7 天')->query(fn ($q) => $q->where('created_at', '>=', now()->subWeek())),
    ])
    ->defaultSort('created_at', 'desc')
    ->paginate(25, [10, 25, 50])
    ->detail(fn (Order $order) => view('orders.timeline', compact('order')))
    ->queryStringIdentifier('orders');      // 同頁多張表時分開 query string
```

## 資料源

`records()` / `query()` / `model()` 都會經過 `TableSource::from()` 選出 adapter：

| 傳入 | Adapter | 搜尋／篩選／排序／分頁 |
|---|---|---|
| Eloquent `Builder`、`Relation`、Model class | `QuerySource` | 資料庫端 |
| `Illuminate\Database\Query\Builder` | `QuerySource` | 資料庫端 |
| array、`Collection`、`LazyCollection`、任何 iterable | `CollectionSource` | 記憶體 |
| `Paginator` / `LengthAwarePaginator` | `PaginatorSource` | 不處理（已由呼叫端完成），只呈現並自動附上分頁導覽 |
| Closure | 收到 `Table`，回傳上述任一種 | 依回傳值 |

- `QuerySource` 會 **clone** 傳入的 Builder，Table 加的條件不會回寫呼叫端。
- Eloquent 點號欄位（`customer.name`）自動辨識為關聯：搜尋與篩選走 `whereHas`，排序走 `withAggregate` 子查詢（不 join，不影響分頁計數），並自動 eager load 避免 N+1（`eagerLoadRelations(false)` 可關閉）。巢狀關聯排序請用 `sortUsing()`。
- Query Builder 沒有關聯概念，點號維持 `table.column`。
- 使用者選的排序放最前面，原查詢自帶的 `orderBy` 保留為次要排序。
- PostgreSQL 使用 `ilike`，其他驅動使用 `like`。
- Eloquent 紀錄預設以 `getKey()` 作為 row key；其他資料以集合 key。
- 已分頁的 Paginator 無法再正確搜尋；需要自訂查詢又想用 Table 狀態時：
  `->records(fn (Table $t) => Order::search($t->getState()->search)->paginate())`。

## Column

| 方法 | 作用 |
|---|---|
| `searchable(bool\|array)` | 加入全域搜尋；陣列可指定實際搜尋欄位（可含關聯） |
| `searchUsing(fn ($query, $search))` | 自訂搜尋（僅查詢資料源，請用 `orWhere`） |
| `sortable()` | 不帶 URL ＝由 Table 管理排序；帶 URL／`linkerSort()` 維持既有外部排序 |
| `sortAttribute()` / `sortUsing(fn ($query, $direction))` | 自訂排序欄位或查詢 |
| `toggleable(hiddenByDefault: false)` | 出現在「欄位」選單，使用者可切換 |
| `collapsible()` | 不佔主表欄寬，收進每列展開面板（`<dl>` 標籤：值） |
| `date()` / `dateTime()` / `numeric()` / `money()` / `limit()` / `prefix()` / `suffix()` | 內建格式 |
| `badge(array\|Closure)` / `boolean()` / `description()` | 呈現 |

`formatStateUsing()` 仍優先於內建格式。Enum 會自動使用 `label()`（若有）或 value。記憶體資料源的搜尋與排序使用解析後的 state（含 `stateUsing()`）。

## Filters

| 類別 | 啟用條件 | 預設比對 |
|---|---|---|
| `Filter` | 勾選 | `where(field, true)` |
| `SelectFilter` | 值必須在 `options()` 內（可傳 enum class），可 `multiple()` | `where` / `whereIn` |
| `TernaryFilter` | 全部／是／否；`nullable()` 改判斷是否為 null | `where(field, bool)` / `whereNull` |
| `DateFilter` / `DateTimeFilter` | 通過 `validate()` 的日期、區間、時間週期或多段時間 | `>= from`、`< until`（until 不含） |

- `field()` 指定比對欄位（預設為 name），同一份定義同時適用查詢與記憶體資料源。
- 客製：`query(fn ($query, $value))` 給查詢資料源、`filterRecordsUsing(fn ($record, $value): bool)` 給記憶體資料源；只寫其中一種卻用在另一種資料源時會丟出清楚錯誤。
- 每個篩選器包成獨立 `where` 群組，`orWhere` 不會洩漏。
- `default()` 只在使用者還沒送出過篩選表單時生效（表單帶 `filters[_]=1` 哨兵）。
- 啟用中的篩選以「目前篩選」標籤呈現，各自有移除連結；`indicator()` 可自訂文字。
- `filtersLayout('inline')` 直接排在工具列；預設收在 `<details>` 下拉。
- `validate($raw)` 回傳錯誤訊息時，Table 不套用該篩選，並把原始值與訊息交回 `renderControl()` 回填顯示；`TableResult::$filterErrors` 也拿得到。
- 日期篩選把每段時間正規化成 `Dates\DateSegment`（`[from, until)`），時間週期由 `Dates\RelativePeriod` 解析。日期字串只接受 `Y-m-d [H:i[:s]]`，不用 `Carbon::parse()`，避免自然語言與溢位日期被默默接受。

## 安全邊界

- 排序只接受宣告為 `sortable()` 的欄位，其他 `sort` 參數退回 `defaultSort()`。
- `SelectFilter` 只接受 options 內的值；`per_page` 只接受 `paginate()` 宣告的選項。
- 搜尋字串截斷到 200 字，所有值都以 binding 傳入查詢。
- cursor 分頁的游標只提供「值」，欄位名稱一律取自伺服器端的排序設定，值以 binding 傳入。缺少排序欄位、值為 null 或非純量、方向不是布林、超過 4096 字元的游標都視為第一頁，不會丟例外。
- 頁碼與游標從 `Table::request()` 指定的 request 讀取，與其他表格狀態一致。
- 欄位、篩選、識別碼名稱在宣告時就以白名單 regex 驗證。

## Query string

| 狀態 | 無 identifier | `queryStringIdentifier('orders')` |
|---|---|---|
| 搜尋 | `search` | `orders[search]` |
| 排序 | `sort`、`direction` | `orders[sort]`、`orders[direction]` |
| 篩選 | `filters[status]` | `orders[filters][status]` |
| 每頁 | `per_page` | `orders[per_page]` |
| 欄位 | `columns[]` | `orders[columns][]` |
| 分頁 | `page` | `orders_page` |

其他 query 參數（例如同頁另一張表）會在表單與連結中保留；變更搜尋、篩選、排序時頁碼會重置。測試或片段渲染可用 `state([...])` / `request($request)` 指定狀態。

## Linker 模式

`linkerNavigation($method, $extra)` 只在殼層輸出 `data-table-linker`、`data-table-linker-extra` 與 `data-table-url`，伺服器端沒有額外行為。`resources/js/table.js` 看到這些屬性後：

- 攔截表格內一般左鍵點擊的同源連結（`#anchor`、新分頁、`download`、`data-table-native` 例外）與 `form[data-table-state-form]` 的送出，改用 `callLinker(shell, $method, {...extra, query})`。
- 欄位切換與欄位順序原本寫入網址列（`history.replaceState`）或整頁導覽，改為更新 `data-table-url` 或送出 Linker。

這樣表格本身不需要知道 Stateless 或 Stateful：狀態放哪裡由 Linker 元件決定，重畫一律走 `render.fragment`。範例在 `App\Http\LinkerComponents\TableDemoStatelessLinker`／`TableDemoStatefulLinker`。

## 展開列

有 `collapsible()` 欄位或 `detail()` 時，每筆資料是一個 `<tbody>`，列首出現切換鈕。切換鈕是真實的 `#anchor`：無 JavaScript 時靠 CSS `:target` 展開一列；`resources/js/table.js`（已在 `bindComponents()` 內）接手後可同時展開多列並維護 `aria-expanded`。
