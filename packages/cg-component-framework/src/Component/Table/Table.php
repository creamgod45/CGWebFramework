<?php

namespace Cg\ComponentFramework\Component\Table;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Pagination\Pagination;
use Cg\ComponentFramework\Component\Support\NodeCollection;
use Cg\ComponentFramework\Component\Support\SafeUrl;
use Cg\ComponentFramework\Component\Table\Contracts\TableColumnNode;
use Cg\ComponentFramework\Component\Table\Filters\BaseFilter;
use Cg\ComponentFramework\Component\Table\Grouping\Group;
use Cg\ComponentFramework\Component\Table\Source\CollectionSource;
use Cg\ComponentFramework\Component\Table\Source\QuerySource;
use Cg\ComponentFramework\Component\Table\Source\TableSource;
use Cg\ComponentFramework\Component\Table\Summaries\SummaryContext;
use Cg\ComponentFramework\Support\Linker\LinkerAttributes;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use InvalidArgumentException;

/**
 * 資料表。
 *
 * 只給 records(array) 時是純呈現表格；加上 searchable／sortable 欄位、filters()、
 * paginate()、groups()、summarize() 後，Table 會從 query string 讀狀態並交給資料源執行：
 *
 *   Table::make([...])->query(Order::query())      // Eloquent，資料庫端處理
 *   Table::make([...])->records(DB::table('orders')) // Query Builder
 *   Table::make([...])->records($collection)         // 記憶體處理
 *   Table::make([...])->records($paginator)          // 已分頁，只負責呈現
 *
 * 生命週期：Table 是一般的值物件，沒有初始化環境、沒有全域狀態。可以在任何地方建立、
 * 設定、resolve()、渲染任意次；每次 resolve() 都建立新的資料源與 ColumnSet，
 * 所以同頁多張表、同一張表渲染兩次、共用同一組 Column 都不會互相影響。
 * 用 queryStringIdentifier() 把每張表的 query string 分開，用 copy() 取得獨立副本。
 */
class Table extends Component
{
    public const FILTER_LAYOUTS = ['dropdown', 'inline'];

    public const MAX_HEIGHTS = ['sm', 'md', 'lg', 'xl', 'screen'];

    protected string $view = 'cg-component::Table.TableView';

    protected NodeCollection $columns;

    protected mixed $records = [];

    protected string|Closure|null $rowKey = null;

    protected string|Htmlable|Closure|null $caption = null;

    protected string $accessibleLabel = '資料表';

    protected string|Htmlable|Closure $emptyState = '沒有資料';

    protected bool $striped = false;

    protected bool $hoverable = true;

    protected bool $compact = false;

    protected Pagination|Closure|null $pagination = null;

    protected NodeCollection $filters;

    protected string $filtersLayout = 'dropdown';

    protected ?string $defaultSortColumn = null;

    protected string $defaultSortDirection = 'asc';

    protected ?int $perPage = null;

    /** @var list<int> */
    protected array $perPageOptions = [];

    protected string $paginationMode = 'length';

    protected ?string $queryStringIdentifier = null;

    protected TableState|Closure|null $state = null;

    protected ?Closure $detail = null;

    protected string $detailLabel = '詳細資料';

    protected string $searchPlaceholder = '搜尋';

    protected bool $eagerLoadRelations = true;

    protected ?Request $request = null;

    /** @var list<Group> */
    protected array $groups = [];

    protected ?string $defaultGroup = null;

    protected bool $stickyHeader = false;

    protected bool $stickyFooter = false;

    protected ?string $maxHeight = null;

    protected ?string $stackOn = null;

    protected bool $transposed = false;

    protected string|Closure|null $recordTitle = null;

    protected bool $reorderableColumns = false;

    /** @var array{method: string, extra: array<string, mixed>}|null */
    protected ?array $linkerNavigation = null;

    /** @var array{column: string, method: string, extra: array<string, mixed>}|null */
    protected ?array $recordReorder = null;

    /** @var list<Closure> */
    protected array $queryModifiers = [];

    /** @var list<Closure> */
    protected array $resolvedCallbacks = [];

    /** @var array{page: string, all: string} */
    protected array $summaryLabels = ['page' => '本頁小計', 'all' => '總計'];

    final protected function __construct(iterable $columns = [])
    {
        $this->columns = new NodeCollection($this, TableColumnNode::class, $columns);
        $this->filters = new NodeCollection($this, BaseFilter::class);
    }

    public static function make(iterable $columns = []): static
    {
        return new static($columns);
    }

    /** 深層複製：欄位、篩選器都是新的實例，修改副本不會影響原本的表格。 */
    public function copy(): static
    {
        return clone $this;
    }

    public function __clone()
    {
        $this->columns = new NodeCollection($this, TableColumnNode::class, array_map(
            static fn (TableColumnNode $node): TableColumnNode => clone $node,
            $this->columns->all(),
        ));
        $this->filters = new NodeCollection($this, BaseFilter::class, array_map(
            static fn (BaseFilter $filter): BaseFilter => clone $filter,
            $this->filters->all(),
        ));
        $this->groups = array_map(static fn (Group $group): Group => clone $group, $this->groups);
    }

    // ── 欄位與資料 ─────────────────────────────────────────────────────────

    /** @param iterable<TableColumnNode|Closure> $columns Column 或 ColumnGroup */
    public function columns(iterable $columns): static
    {
        $this->columns = new NodeCollection($this, TableColumnNode::class, $columns);

        return $this;
    }

    public function pushColumn(TableColumnNode $column): static
    {
        $this->columns->add($column);

        return $this;
    }

    /**
     * 資料來源：array、Collection、LazyCollection、任何 iterable、Paginator、CursorPaginator、
     * Eloquent／Query Builder、Relation，或回傳上述任一者的 Closure（收到 Table）。
     */
    public function records(mixed $records): static
    {
        if (! $records instanceof Closure) {
            TableSource::from($records);
        }

        $this->records = $records;

        return $this;
    }

    /** records() 的語意化別名：交給資料庫搜尋、篩選、排序與分頁。 */
    public function query(EloquentBuilder|Relation|QueryBuilder|Closure $query): static
    {
        return $this->records($query);
    }

    /** @param  class-string<Model>  $model */
    public function model(string $model): static
    {
        if (! is_subclass_of($model, Model::class)) {
            throw new InvalidArgumentException("Table model 必須是 Eloquent Model class [{$model}]。");
        }

        return $this->records($model::query());
    }

    public function rowKey(string|Closure|null $key): static
    {
        $this->rowKey = $key;

        return $this;
    }

    // ── 生命週期掛勾 ───────────────────────────────────────────────────────

    /**
     * 在搜尋、篩選、排序之前修改查詢。查詢資料源收到 Builder，記憶體資料源收到 Collection
     * （回傳新的 iterable 會取代原資料）。可呼叫多次，依序執行。
     *
     * @param  Closure(mixed $query, TableState $state, static $table): mixed  $callback
     */
    public function modifyQueryUsing(Closure $callback): static
    {
        $this->queryModifiers[] = $callback;

        return $this;
    }

    /** @param  Closure(TableResult $result, static $table): void  $callback  resolve() 完成後執行，例如記錄或預載資料 */
    public function afterResolve(Closure $callback): static
    {
        $this->resolvedCallbacks[] = $callback;

        return $this;
    }

    // ── 呈現 ───────────────────────────────────────────────────────────────

    public function caption(string|Htmlable|Closure|null $caption): static
    {
        $this->caption = $caption;

        return $this;
    }

    public function label(string $label): static
    {
        if (trim($label) === '') {
            throw new InvalidArgumentException('Table accessible label 不可為空。');
        }

        $this->accessibleLabel = $label;

        return $this;
    }

    public function emptyState(string|Htmlable|Closure $content): static
    {
        $this->emptyState = $content;

        return $this;
    }

    public function striped(bool $condition = true): static
    {
        $this->striped = $condition;

        return $this;
    }

    public function hoverable(bool $condition = true): static
    {
        $this->hoverable = $condition;

        return $this;
    }

    public function compact(bool $condition = true): static
    {
        $this->compact = $condition;

        return $this;
    }

    /** 捲動時固定表頭。搭配 maxHeight() 讓表格在自己的容器內捲動。 */
    public function stickyHeader(bool $condition = true): static
    {
        $this->stickyHeader = $condition;

        return $this;
    }

    /** 捲動時固定 tfoot（彙總列）。 */
    public function stickyFooter(bool $condition = true): static
    {
        $this->stickyFooter = $condition;

        return $this;
    }

    public function maxHeight(?string $height): static
    {
        if ($height !== null && ! in_array($height, self::MAX_HEIGHTS, true)) {
            throw new InvalidArgumentException('Table maxHeight 只接受 '.implode('、', self::MAX_HEIGHTS).' 或 null。');
        }

        $this->maxHeight = $height;

        return $this;
    }

    /**
     * 容器寬度小於斷點時，每筆資料改成「標籤：值」的卡片堆疊。
     * 使用 container query，表格放在窄側欄也會正確堆疊，不需要 JavaScript。
     */
    public function stackOn(?string $breakpoint = 'md'): static
    {
        if ($breakpoint !== null && ! in_array($breakpoint, Column::BREAKPOINTS, true)) {
            throw new InvalidArgumentException('Table stackOn 只接受 sm、md、lg、xl 或 null。');
        }

        $this->stackOn = $breakpoint;

        return $this;
    }

    /**
     * 轉置輸出方向：欄位變成列、紀錄變成欄（適合規格比較表）。
     * 不支援 groups()、detail()、reorderable()；collapsible 欄位會當成一般列輸出。
     */
    public function transpose(bool $condition = true): static
    {
        $this->transposed = $condition;

        return $this;
    }

    /** @param string|Closure(mixed $record): string|null $title 轉置時每一欄的標題；字串為欄位 key */
    public function recordTitle(string|Closure|null $title): static
    {
        $this->recordTitle = $title;

        return $this;
    }

    /**
     * 每列可展開的自訂內容；收合欄位（Column::collapsible()）會排在它前面。
     *
     * @param  (Closure(mixed $record, static $table): (string|Htmlable|null))|null  $content
     */
    public function detail(?Closure $content, string $label = '詳細資料'): static
    {
        $this->detail = $content;
        $this->detailLabel = $label;

        return $this;
    }

    /** @param array{page?: string, all?: string} $labels */
    public function summaryLabels(array $labels): static
    {
        $this->summaryLabels = array_merge($this->summaryLabels, array_intersect_key($labels, $this->summaryLabels));

        return $this;
    }

    // ── 查詢狀態 ───────────────────────────────────────────────────────────

    /** @param  iterable<BaseFilter|Closure>  $filters */
    public function filters(iterable $filters): static
    {
        $this->filters = new NodeCollection($this, BaseFilter::class, $filters);

        return $this;
    }

    public function filtersLayout(string $layout): static
    {
        if (! in_array($layout, self::FILTER_LAYOUTS, true)) {
            throw new InvalidArgumentException('Table filtersLayout 只接受 dropdown 或 inline。');
        }

        $this->filtersLayout = $layout;

        return $this;
    }

    public function searchPlaceholder(string $placeholder): static
    {
        $this->searchPlaceholder = $placeholder;

        return $this;
    }

    public function defaultSort(string $column, string $direction = 'asc'): static
    {
        if (! in_array($direction, Column::SORT_DIRECTIONS, true)) {
            throw new InvalidArgumentException('Table defaultSort direction 只接受 asc 或 desc。');
        }

        $this->defaultSortColumn = $column;
        $this->defaultSortDirection = $direction;

        return $this;
    }

    /** @param array<array-key, mixed> $groups 可供選擇的 Group；不會自動套用，需 defaultGroup() 或使用者選擇 */
    public function groups(array $groups): static
    {
        foreach ($groups as $group) {
            if (! $group instanceof Group) {
                throw new InvalidArgumentException('Table groups 只接受 Group。');
            }
        }

        $this->groups = array_values($groups);

        return $this;
    }

    /** 直接依某欄分組；等同 groups([$group])->defaultGroup(...)。 */
    public function groupBy(Group|string $group): static
    {
        $group = is_string($group) ? Group::make($group) : $group;
        $this->groups = [$group, ...array_filter($this->groups, static fn (Group $g): bool => $g->getName() !== $group->getName())];
        $this->defaultGroup = $group->getName();

        return $this;
    }

    public function defaultGroup(?string $group): static
    {
        $this->defaultGroup = $group;

        return $this;
    }

    /**
     * 啟用分頁並定義每頁筆數。
     *
     * @param  array<array-key, mixed>  $options  使用者可選的每頁筆數（整數）；空陣列＝不提供選擇
     */
    public function paginate(int $perPage = 15, array $options = []): static
    {
        $this->perPage = $this->assertPerPage($perPage);
        $this->perPageOptions($options);

        return $this;
    }

    /** @param array<array-key, mixed> $options */
    public function perPageOptions(array $options): static
    {
        $options = array_values(array_unique(array_map($this->assertPerPage(...), $options)));

        if ($options !== [] && $this->perPage !== null && ! in_array($this->perPage, $options, true)) {
            throw new InvalidArgumentException('Table paginate 預設筆數必須包含在 options 中。');
        }

        $this->perPageOptions = $options;

        return $this;
    }

    /** length（COUNT 總數）、simple（LIMIT/OFFSET 不計數）、cursor（游標，不計數也不 OFFSET）。 */
    public function paginationMode(string $mode): static
    {
        if (! in_array($mode, TableSource::PAGINATION_MODES, true)) {
            throw new InvalidArgumentException('Table paginationMode 只接受 length、simple 或 cursor。');
        }

        $this->paginationMode = $mode;

        return $this;
    }

    /** 傳統 LIMIT/OFFSET，但不執行 COUNT 查詢。 */
    public function simplePagination(bool $condition = true): static
    {
        return $this->paginationMode($condition ? 'simple' : 'length');
    }

    /** 游標分頁：以排序欄位的值定位，大資料表不需要 OFFSET 掃描也不計算總數。 */
    public function cursorPagination(bool $condition = true): static
    {
        return $this->paginationMode($condition ? 'cursor' : 'length');
    }

    /** 同頁有多個 Table 時，用它把 query string 分開：orders[search]、orders_page。 */
    public function queryStringIdentifier(?string $identifier): static
    {
        if ($identifier !== null && ! preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $identifier)) {
            throw new InvalidArgumentException("Table queryStringIdentifier 不合法 [{$identifier}]。");
        }

        $this->queryStringIdentifier = $identifier;

        return $this;
    }

    /**
     * 直接指定狀態而不讀 request（測試、renderBlade 片段或伺服器端重新導向時使用）。
     *
     * @param  TableState|array<string, mixed>|Closure|null  $state
     */
    public function state(TableState|array|Closure|null $state): static
    {
        $this->state = is_array($state) ? TableState::fromArray($state) : $state;

        return $this;
    }

    public function request(?Request $request): static
    {
        $this->request = $request;

        return $this;
    }

    /** Eloquent 資料源預設會 eager load 點號欄位用到的關聯。 */
    public function eagerLoadRelations(bool $condition = true): static
    {
        $this->eagerLoadRelations = $condition;

        return $this;
    }

    // ── 互動 ───────────────────────────────────────────────────────────────

    /** 讓使用者拖曳表頭調整欄位順序（ColumnGroup 內只能在群組內移動）；順序寫進 URL。 */
    public function reorderableColumns(bool $condition = true): static
    {
        $this->reorderableColumns = $condition;

        return $this;
    }

    /**
     * 搜尋、篩選、排序、分頁、欄位切換與欄位順序改走 Linker，不再整頁導覽。
     *
     * 表格內的連結與工具列表單被點擊或送出時，前端把「目標狀態」的 query string
     * 以 ['query' => '…'] + $extra 送給外層 @linker 掛載點的 $method；方法通常回
     * render.fragment 重畫表格所在的容器。表格本身必須放在 @linker 掛載點裡面。
     *
     * 連結的 href 仍是完整網址：沒有 JavaScript、或用新分頁開啟時照常整頁運作。
     * 伺服器重畫時用 request(Request::create($url, 'GET', $query)) 還原狀態即可。
     *
     * @param  array<string, mixed>  $extra  固定併進呼叫參數的值（例如模式、資源 id）
     */
    public function linkerNavigation(?string $method = 'navigate', array $extra = []): static
    {
        if ($method !== null && ! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $method)) {
            throw new InvalidArgumentException("Table linkerNavigation() 的方法名稱不合法 [{$method}]。");
        }

        if (array_key_exists('query', $extra)) {
            throw new InvalidArgumentException('Table linkerNavigation() 的 extra 不能包含 query：它由前端填入目標狀態。');
        }

        $this->linkerNavigation = $method === null ? null : ['method' => $method, 'extra' => $extra];

        return $this;
    }

    /**
     * 讓使用者拖曳列重新排序，放開時呼叫 Linker 方法，參數：
     * {order: [rowKey, ...], offset: 本頁第一筆的位置, column: 排序欄位, ...extra}。
     * 伺服器端可直接用 Table::persistOrder() 寫回。表格需放在該 Linker 的掛載點內。
     *
     * 啟用後預設依 $column 升冪排序；使用者改以其他欄位排序時會暫停拖曳。
     */
    public function reorderable(string $column, string $linkerMethod, array $extra = []): static
    {
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column)) {
            throw new InvalidArgumentException("Table reorderable column 不合法 [{$column}]。");
        }

        LinkerAttributes::bindingValue([['call' => $linkerMethod, 'extra' => $extra]]);
        $this->recordReorder = ['column' => $column, 'method' => $linkerMethod, 'extra' => $extra];
        $this->defaultSortColumn ??= $column;

        return $this;
    }

    /**
     * 把拖曳後的順序寫回資料庫。只會更新 $query 範圍內、且在 $keys 中的紀錄，
     * 竄改的 key 不會影響其他資料。
     *
     * @param  array<array-key, mixed>  $keys  拖曳後的 row key 順序（來自使用者，會先過濾型別）
     */
    public static function persistOrder(EloquentBuilder|Relation|QueryBuilder $query, array $keys, string $column = 'sort', int $offset = 0, ?string $keyName = null): int
    {
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column)) {
            throw new InvalidArgumentException("persistOrder column 不合法 [{$column}]。");
        }

        $keyName ??= $query instanceof QueryBuilder ? 'id' : $query->getModel()->getKeyName();
        $keys = array_values(array_filter($keys, static fn (mixed $key): bool => is_int($key) || (is_string($key) && $key !== '')));
        $updated = 0;

        $query->getConnection()->transaction(function () use ($query, $keys, $column, $offset, $keyName, &$updated): void {
            foreach ($keys as $position => $key) {
                $base = clone ($query instanceof QueryBuilder ? $query : $query->toBase());
                $updated += $base->where($keyName, $key)->update([$column => $offset + $position + 1]);
            }
        });

        return $updated;
    }

    // ── 狀態與 URL ─────────────────────────────────────────────────────────

    public function getState(): TableState
    {
        $state = $this->evaluate($this->state);

        if ($state instanceof TableState) {
            return $state;
        }

        return TableState::fromRequest($this->currentRequest(), $this->queryStringIdentifier);
    }

    public function getPageName(): string
    {
        $base = $this->paginationMode === 'cursor' ? 'cursor' : 'page';

        return $this->queryStringIdentifier === null ? $base : $this->queryStringIdentifier.'_'.$base;
    }

    /** 表格參數的 input name：paramName('filters', 'status') → filters[status] 或 orders[filters][status]。 */
    public function paramName(string ...$segments): string
    {
        $name = $this->queryStringIdentifier ?? array_shift($segments);

        foreach ($segments as $segment) {
            $name .= '['.$segment.']';
        }

        return $name;
    }

    /** 以指定狀態產生目前頁面的 URL；保留其他 query 參數（例如同頁另一張表）。 */
    public function urlFor(TableState $state, bool $keepPage = false): string
    {
        $query = array_merge($this->foreignQuery($keepPage ? [] : [$this->getPageName()]), $this->wrapTableQuery($state->toQuery()));
        $url = $this->currentRequest()->url();
        $url = $query === [] ? $url : $url.'?'.Arr::query($query);

        if (! SafeUrl::http($url)) {
            throw new InvalidArgumentException('Table 產生了不安全的 URL。');
        }

        return $url;
    }

    /**
     * 外部提供的 Pagination；Table 自行分頁時可傳 Closure 客製：
     * fn (Paginator $paginator, Table $table) => Pagination::make($paginator)->renderPagesWith(...)
     */
    public function pagination(Pagination|Closure|null $pagination): static
    {
        $this->pagination = $pagination;

        return $this;
    }

    // ── 解析 ───────────────────────────────────────────────────────────────

    /**
     * 執行查詢並回傳與渲染無關的結果。每次呼叫都會重新查詢。
     */
    public function resolve(): TableResult
    {
        $state = $this->getState();

        /** @var list<TableColumnNode> $nodes */
        $nodes = array_values(array_filter($this->columns->all(), static fn (TableColumnNode $node): bool => $node->isVisible()));
        $allColumns = array_merge(...array_map(static fn (TableColumnNode $node): array => $node->leafColumns(), $nodes ?: []));
        $allColumns = $allColumns ?: [];
        $columnSet = new ColumnSet($allColumns);
        $shown = $this->shownToggleableColumns($allColumns, $state);
        $tree = $this->orderTree($nodes, $state, $shown);
        $active = array_merge([], ...array_map(fn (TableColumnNode $node): array => $this->activeLeaves($node, $shown, $state), $tree));
        $tableColumns = $this->transposed ? $active : array_values(array_filter($active, static fn (Column $column): bool => ! $column->isCollapsible()));
        $detailColumns = $this->transposed ? [] : array_values(array_filter($active, static fn (Column $column): bool => $column->isCollapsible()));

        if ($tableColumns === []) {
            throw new InvalidArgumentException('Table 至少需要一個可見的 Column。');
        }

        $source = TableSource::from($this->evaluate($this->records));
        $filters = array_values(array_filter($this->filters->all(), static fn (BaseFilter $filter): bool => $filter->isVisible()));
        $filterValues = [];
        $filterInputs = [];
        $filterErrors = [];
        $group = $this->resolveGroup($state);

        if ($this->transposed && ($group !== null || $this->detail !== null || $this->recordReorder !== null)) {
            throw new InvalidArgumentException('轉置表格不支援 groups()、detail() 與 reorderable()。');
        }

        foreach ($this->queryModifiers as $modifier) {
            $source->modify(fn (mixed $query): mixed => $modifier($query, $state, $this));
        }

        if ($source instanceof QuerySource) {
            $source->applyRelationAggregates($allColumns);
        }

        $filtersSubmitted = $state->filters !== [];

        foreach ($filters as $filter) {
            $raw = $filtersSubmitted ? $state->filter($filter->name()) : $filter->getDefault();
            $errors = $filter->validate($raw);
            $value = $errors === [] ? $filter->parse($raw) : null;
            $filterInputs[$filter->name()] = $raw;
            $filterValues[$filter->name()] = $value;

            if ($errors !== []) {
                $filterErrors[$filter->name()] = $errors;
            }

            if ($value !== null) {
                $filter->apply($source, $value);
            }
        }

        $searchColumns = array_values(array_filter($allColumns, static fn (Column $column): bool => $column->isSearchable()));

        if ($state->search !== null && $searchColumns !== []) {
            $source->search($searchColumns, $state->search, $columnSet);
        }

        [$sortColumn, $sortDirection] = $this->resolveSort($allColumns, $state);

        if ($sortColumn !== null) {
            $column = $columnSet->get($sortColumn);
            $source->sort($column !== null && $column->isManagedSortable() ? $column : $sortColumn, $sortDirection, $columnSet);
        }

        // 分組排序最後套用：資料源會把它放到最前面，使用者排序成為組內排序。
        if ($group !== null && $group->getOrderDirection() !== null) {
            $source->sort($group->getAttribute(), $group->getOrderDirection(), $columnSet);
        }

        if ($source instanceof QuerySource && $this->eagerLoadRelations) {
            $source->eagerLoad(array_map(static fn (Column $column): string => (string) $column->key(), $allColumns));
        }

        $perPage = $this->resolvePerPage($state);
        $allRows = null;

        if ($source instanceof CollectionSource && $this->hasSummaries($tableColumns, 'all')) {
            $allRows = $this->rowsFrom($source->get(), null);
        }

        $paginator = $source->paginator()
            ?? ($perPage === null ? null : $source->paginate($perPage, $this->getPageName(), $this->paginationMode, $this->currentRequest()->query($this->getPageName())));

        if ($paginator !== null && $source->isManaged()) {
            // 分頁連結以表格自己的 request 為基準：片段重畫（render-blade、Linker）時，
            // 當前的 HTTP 請求是 POST 端點，不能拿它的網址當分頁連結。
            if (method_exists($paginator, 'withPath')) {
                $paginator->withPath($this->currentRequest()->url());
            }

            $paginator->appends($this->paginationQuery($state));
        }

        $rows = $this->rowsFrom($paginator ?? $source->get(), $group);
        $groups = [];

        foreach ($rows as $row) {
            if ($row['group'] === null) {
                continue;
            }

            $groups[$row['group']] ??= ['title' => $group->getTitle($row['group'], $row['record']), 'count' => 0];
            $groups[$row['group']]['count']++;
        }

        $summaries = [];

        foreach (['page', 'all'] as $scope) {
            $scopeRows = $scope === 'all' ? ($allRows ?? ($paginator === null ? $rows : null)) : $rows;
            $query = $scope === 'all' && $source instanceof QuerySource ? $source : null;
            $summaries[$scope] = $this->computeSummaries($tableColumns, $columnSet, $scope, $scopeRows ?? $rows, $query, $source->isManaged() || $scope === 'page');
        }

        $groupSummaries = [];

        if ($group !== null && $group->hasSummaries()) {
            foreach (array_keys($groups) as $key) {
                $groupRows = array_values(array_filter($rows, static fn (array $row): bool => $row['group'] === (string) $key));
                $groupSummaries[$key] = $this->computeSummaries($tableColumns, $columnSet, null, $groupRows, null, true);
            }
        }

        $result = new TableResult(
            state: $state,
            tree: $tree,
            allColumns: $allColumns,
            tableColumns: $tableColumns,
            detailColumns: $detailColumns,
            shownToggleable: $shown,
            columnSet: $columnSet,
            filters: $filters,
            filterValues: $filterValues,
            searchable: $searchColumns !== [],
            rows: $rows,
            paginator: $paginator,
            perPage: $perPage,
            sortColumn: $sortColumn,
            sortDirection: $sortDirection,
            group: $group,
            groups: $groups,
            summaries: $summaries,
            groupSummaries: $groupSummaries,
            managed: $source->isManaged(),
            filterInputs: $filterInputs,
            filterErrors: $filterErrors,
        );

        foreach ($this->resolvedCallbacks as $callback) {
            $callback($result, $this);
        }

        return $result;
    }

    /** @return list<mixed> 目前狀態下這一頁的紀錄 */
    public function getRecords(): array
    {
        return $this->resolve()->records();
    }

    // ── 給 TableLayout 的唯讀設定 ─────────────────────────────────────────

    /** @internal */
    public function config(string $name): mixed
    {
        return match ($name) {
            'caption' => $this->evaluate($this->caption),
            'emptyState' => $this->evaluate($this->emptyState),
            'pagination' => $this->pagination,
            default => property_exists($this, $name) && ! in_array($name, ['records', 'columns', 'filters', 'state', 'request'], true)
                ? $this->{$name}
                : throw new InvalidArgumentException("Table 沒有設定 [{$name}]。"),
        };
    }

    /** @internal */
    public function currentRequest(): Request
    {
        return $this->request ?? app('request');
    }

    /** @internal */
    public function tableId(): string
    {
        $seed = $this->queryStringIdentifier ?? $this->nodeKey ?? 'instance-'.spl_object_id($this);

        return 'cg-table-'.substr(hash('xxh128', $seed), 0, 10);
    }

    /**
     * 目前 request 中不屬於這張表的 query 參數。
     *
     * @internal
     *
     * @param  list<string>  $without
     * @return array<string, mixed>
     */
    public function foreignQuery(array $without = []): array
    {
        $own = $this->queryStringIdentifier === null
            ? ['search', 'sort', 'direction', 'filters', 'per_page', 'columns', 'order', 'group']
            : [$this->queryStringIdentifier];

        return Arr::except($this->currentRequest()->query(), array_merge($own, $without));
    }

    /**
     * @internal
     *
     * @param  array<string, mixed>  $tableQuery
     * @return array<string, mixed>
     */
    public function wrapTableQuery(array $tableQuery): array
    {
        if ($tableQuery === []) {
            return [];
        }

        return $this->queryStringIdentifier === null ? $tableQuery : [$this->queryStringIdentifier => $tableQuery];
    }

    protected function viewData(): array
    {
        return (new TableLayout($this, $this->resolve()))->build();
    }

    // ── 內部 ───────────────────────────────────────────────────────────────

    /**
     * @param  list<Column>  $columns
     * @return list<string>
     */
    private function shownToggleableColumns(array $columns, TableState $state): array
    {
        $toggleable = array_values(array_filter($columns, static fn (Column $column): bool => $column->isToggleable()));
        $keys = array_map(static fn (Column $column): string => (string) $column->key(), $toggleable);

        if ($state->columns !== null) {
            return array_values(array_intersect($keys, $state->columns));
        }

        return array_values(array_map(
            static fn (Column $column): string => (string) $column->key(),
            array_filter($toggleable, static fn (Column $column): bool => ! $column->isToggledHiddenByDefault()),
        ));
    }

    /**
     * 依使用者順序排列頂層節點與群組內的欄位；沒出現在順序中的保持宣告順序並排在後面。
     *
     * @param  list<TableColumnNode>  $nodes
     * @param  list<string>  $shown
     * @return list<TableColumnNode>
     */
    private function orderTree(array $nodes, TableState $state, array $shown): array
    {
        $nodes = array_values(array_filter($nodes, fn (TableColumnNode $node): bool => $this->activeLeaves($node, $shown, $state) !== []));

        if ($state->order === null) {
            return $nodes;
        }

        $position = array_flip($state->order);
        $weight = static fn (TableColumnNode $node, int $index): int => $position[(string) $node->key()]
            ?? min(array_map(static fn (Column $leaf): int => $position[(string) $leaf->key()] ?? PHP_INT_MAX - 1000 + $index, $node->leafColumns()) ?: [PHP_INT_MAX - 1000 + $index]);
        $indexed = [];

        foreach ($nodes as $index => $node) {
            $indexed[] = [$weight($node, $index), $index, $node];
        }

        usort($indexed, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return array_map(static fn (array $item): TableColumnNode => $item[2], $indexed);
    }

    /**
     * @internal
     *
     * @param  list<string>  $shown
     * @return list<Column>
     */
    public function activeLeaves(TableColumnNode $node, array $shown, TableState $state): array
    {
        $leaves = array_values(array_filter(
            $node->leafColumns(),
            static fn (Column $column): bool => ! $column->isToggleable() || in_array($column->key(), $shown, true),
        ));

        if ($node instanceof ColumnGroup && $state->order !== null) {
            $position = array_flip($state->order);
            $indexed = array_map(static fn (Column $c, int $i): array => [$position[(string) $c->key()] ?? PHP_INT_MAX - 1000 + $i, $i, $c], $leaves, array_keys($leaves));
            usort($indexed, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
            $leaves = array_map(static fn (array $item): Column => $item[2], $indexed);
        }

        return $leaves;
    }

    /**
     * 只接受宣告為受管排序的欄位，避免使用者以 query string 對任意欄位排序。
     *
     * @param  list<Column>  $columns
     * @return array{0: string|null, 1: string}
     */
    private function resolveSort(array $columns, TableState $state): array
    {
        if ($state->sortColumn !== null) {
            foreach ($columns as $column) {
                if ($column->key() === $state->sortColumn && $column->isManagedSortable()) {
                    return [$state->sortColumn, $state->sortDirection ?? 'asc'];
                }
            }
        }

        return [$this->defaultSortColumn, $this->defaultSortDirection];
    }

    private function resolveGroup(TableState $state): ?Group
    {
        $name = $state->group ?? $this->defaultGroup;

        if ($name === null || $name === TableState::NO_GROUP) {
            return null;
        }

        foreach ($this->groups as $group) {
            if ($group->getName() === $name) {
                return $group;
            }
        }

        // query string 帶了未宣告的分組：退回預設，而不是信任使用者輸入。
        return $state->group !== null && $this->defaultGroup !== null && $state->group !== $this->defaultGroup
            ? $this->resolveGroup($state->with(['group' => null]))
            : null;
    }

    private function resolvePerPage(TableState $state): ?int
    {
        if ($this->perPage === null) {
            return null;
        }

        return $state->perPage !== null && in_array($state->perPage, $this->perPageOptions, true)
            ? $state->perPage
            : $this->perPage;
    }

    private function assertPerPage(mixed $value): int
    {
        if (! is_int($value) || $value < 1 || $value > 500) {
            throw new InvalidArgumentException('Table 每頁筆數必須介於 1 到 500。');
        }

        return $value;
    }

    /**
     * @param  iterable<int|string, mixed>  $records
     * @return list<array{record: mixed, key: int|string, index: int, group: string|null}>
     */
    private function rowsFrom(iterable $records, ?Group $group): array
    {
        $rows = [];
        $seen = [];

        foreach ($records as $index => $record) {
            $key = $this->resolveRowKey($record, $index);
            $identity = get_debug_type($key).':'.(string) $key;

            if (isset($seen[$identity])) {
                throw new InvalidArgumentException("Table 有重複 row key [{$key}]。");
            }

            $seen[$identity] = true;
            $rows[] = ['record' => $record, 'key' => $key, 'index' => count($rows), 'group' => $group?->getKey($record)];
        }

        return $rows;
    }

    /** @param list<Column> $columns */
    private function hasSummaries(array $columns, string $scope): bool
    {
        foreach ($columns as $column) {
            foreach ($column->getSummarizers() as $summarizer) {
                if ($summarizer->getScope() === $scope) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  list<Column>  $columns
     * @param  list<array{record: mixed, key: int|string, index: int, group: string|null}>  $rows
     * @return array<string, list<array{label: string, value: mixed, html: string|Htmlable|null}>>
     */
    private function computeSummaries(array $columns, ColumnSet $set, ?string $scope, array $rows, ?QuerySource $query, bool $available): array
    {
        $result = [];

        foreach ($columns as $column) {
            foreach ($column->getSummarizers() as $summarizer) {
                // 群組小計（$scope === null）一律以該組在本頁的紀錄計算。
                if ($scope !== null && $summarizer->getScope() !== $scope) {
                    continue;
                }

                if (! $available) {
                    continue;
                }

                $value = $summarizer->compute(new SummaryContext($column, $set, $rows, $query, $scope ?? 'page'));
                $result[(string) $column->key()][] = [
                    'label' => $summarizer->getLabel(),
                    'value' => $value,
                    'html' => $summarizer->format($value, $column),
                ];
            }
        }

        return $result;
    }

    /** @return array<string, mixed> */
    private function paginationQuery(TableState $state): array
    {
        return array_merge($this->foreignQuery([$this->getPageName()]), $this->wrapTableQuery($state->toQuery()));
    }

    private function resolveRowKey(mixed $record, int|string $index): int|string
    {
        $key = match (true) {
            $this->rowKey instanceof Closure => ($this->rowKey)($record, $index, $this),
            is_string($this->rowKey) => data_get($record, $this->rowKey),
            $record instanceof Model => $record->getKey(),
            default => $index,
        };

        if (! is_int($key) && ! is_string($key) || $key === '') {
            throw new InvalidArgumentException('Table row key 必須是非空字串或整數。');
        }

        return $key;
    }
}
