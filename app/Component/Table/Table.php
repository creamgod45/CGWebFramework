<?php

namespace App\Component\Table;

use App\Component\Component;
use App\Component\Pagination\Pagination;
use App\Component\Support\NodeCollection;
use App\Component\Support\SafeUrl;
use App\Component\Table\Filters\BaseFilter;
use App\Component\Table\Source\QuerySource;
use App\Component\Table\Source\TableSource;
use Closure;
use Illuminate\Contracts\Pagination\Paginator as PaginatorContract;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;

/**
 * 資料表。
 *
 * 只給 records(array) 時是純呈現表格；加上 searchable／sortable 欄位、filters()、
 * paginate() 後，Table 會從 query string 讀狀態，並交給資料源執行：
 *
 *   Table::make([...])->query(Order::query())      // Eloquent，資料庫端處理
 *   Table::make([...])->records(DB::table('orders')) // Query Builder
 *   Table::make([...])->records($collection)         // 記憶體處理
 *   Table::make([...])->records($paginator)          // 已分頁，只負責呈現
 *
 * 所有狀態都有真實 GET URL，無 JavaScript 也能搜尋、篩選、排序、分頁與切換欄位。
 */
class Table extends Component
{
    public const FILTER_LAYOUTS = ['dropdown', 'inline'];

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

    protected bool $simplePagination = false;

    protected ?string $queryStringIdentifier = null;

    protected TableState|Closure|null $state = null;

    protected ?Closure $detail = null;

    protected string $detailLabel = '詳細資料';

    protected string $searchPlaceholder = '搜尋';

    protected bool $eagerLoadRelations = true;

    protected ?Request $request = null;

    final protected function __construct(iterable $columns = [])
    {
        $this->columns = new NodeCollection($this, Column::class, $columns);
        $this->filters = new NodeCollection($this, BaseFilter::class);
    }

    public static function make(iterable $columns = []): static
    {
        return new static($columns);
    }

    public function columns(iterable $columns): static
    {
        $this->columns = new NodeCollection($this, Column::class, $columns);

        return $this;
    }

    public function pushColumn(Column $column): static
    {
        $this->columns->add($column);

        return $this;
    }

    /**
     * 資料來源：array、Collection、LazyCollection、任何 iterable、Paginator、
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

    public function defaultSort(string $column, string $direction = 'asc'): static
    {
        if (! in_array($direction, Column::SORT_DIRECTIONS, true)) {
            throw new InvalidArgumentException('Table defaultSort direction 只接受 asc 或 desc。');
        }

        $this->defaultSortColumn = $column;
        $this->defaultSortDirection = $direction;

        return $this;
    }

    /** @param  array<array-key, mixed>  $options  使用者可選的每頁筆數（整數）；空陣列＝不提供選擇 */
    public function paginate(int $perPage = 15, array $options = []): static
    {
        foreach ([$perPage, ...$options] as $value) {
            if (! is_int($value) || $value < 1 || $value > 500) {
                throw new InvalidArgumentException('Table 每頁筆數必須介於 1 到 500。');
            }
        }

        $this->perPage = $perPage;
        $this->perPageOptions = array_values(array_unique($options));

        if ($this->perPageOptions !== [] && ! in_array($perPage, $this->perPageOptions, true)) {
            throw new InvalidArgumentException('Table paginate 預設筆數必須包含在 options 中。');
        }

        return $this;
    }

    public function simplePagination(bool $condition = true): static
    {
        $this->simplePagination = $condition;

        return $this;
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

    public function searchPlaceholder(string $placeholder): static
    {
        $this->searchPlaceholder = $placeholder;

        return $this;
    }

    /** Eloquent 資料源預設會 eager load 點號欄位用到的關聯。 */
    public function eagerLoadRelations(bool $condition = true): static
    {
        $this->eagerLoadRelations = $condition;

        return $this;
    }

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
        return $this->queryStringIdentifier === null ? 'page' : $this->queryStringIdentifier.'_page';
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
        $query = $this->foreignQuery($keepPage ? [] : [$this->getPageName()]);
        $tableQuery = $state->toQuery();

        if ($tableQuery !== []) {
            $query = $this->queryStringIdentifier === null
                ? array_merge($query, $tableQuery)
                : array_merge($query, [$this->queryStringIdentifier => $tableQuery]);
        }

        $url = $this->currentRequest()->url();
        $url = $query === [] ? $url : $url.'?'.Arr::query($query);

        if (! SafeUrl::http($url)) {
            throw new InvalidArgumentException('Table 產生了不安全的 URL。');
        }

        return $url;
    }

    public function rowKey(string|Closure|null $key): static
    {
        $this->rowKey = $key;

        return $this;
    }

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

    /**
     * 外部提供的 Pagination；Table 自行分頁時可傳 Closure 客製：
     * fn (Paginator $paginator, Table $table) => Pagination::make($paginator)->renderPagesWith(...)
     */
    public function pagination(Pagination|Closure|null $pagination): static
    {
        $this->pagination = $pagination;

        return $this;
    }

    protected function viewData(): array
    {
        $state = $this->getState();

        /** @var list<Column> $allColumns */
        $allColumns = array_values(array_filter(
            $this->columns->all(),
            static fn (Column $column): bool => $column->isVisible(),
        ));
        $shown = $this->shownToggleableColumns($allColumns, $state);
        $active = array_values(array_filter(
            $allColumns,
            static fn (Column $column): bool => ! $column->isToggleable() || in_array($column->key(), $shown, true),
        ));
        $tableColumns = array_values(array_filter($active, static fn (Column $column): bool => ! $column->isCollapsible()));
        $detailColumns = array_values(array_filter($active, static fn (Column $column): bool => $column->isCollapsible()));

        if ($tableColumns === []) {
            throw new InvalidArgumentException('Table 至少需要一個可見的 Column。');
        }

        $records = $this->evaluate($this->records);
        $source = TableSource::from($records);
        /** @var list<BaseFilter> $filters */
        $filters = array_values(array_filter($this->filters->all(), static fn (BaseFilter $filter): bool => $filter->isVisible()));
        $filtersSubmitted = $state->filters !== [];
        $filterValues = [];

        foreach ($filters as $filter) {
            $value = $filter->parse($filtersSubmitted ? $state->filter($filter->name()) : $filter->getDefault());
            $filterValues[$filter->name()] = $value;

            if ($value !== null) {
                $filter->apply($source, $value);
            }
        }

        $searchColumns = array_values(array_filter($allColumns, static fn (Column $column): bool => $column->isSearchable()));

        if ($state->search !== null && $searchColumns !== []) {
            $source->search($searchColumns, $state->search);
        }

        [$sortColumn, $sortDirection] = $this->resolveSort($allColumns, $state);

        if ($sortColumn !== null) {
            $column = $this->findColumn($allColumns, $sortColumn);
            $source->sort($column !== null && $column->isManagedSortable() ? $column : $sortColumn, $sortDirection);
        }

        if ($source instanceof QuerySource && $this->eagerLoadRelations) {
            $source->eagerLoad(array_map(static fn (Column $column): string => (string) $column->key(), $active));
        }

        $perPage = $this->resolvePerPage($state);
        $paginator = $source->paginator()
            ?? ($perPage === null ? null : $source->paginate($perPage, $this->getPageName(), $this->simplePagination));
        $rowsSource = $paginator ?? $source->get();

        if ($paginator !== null && $source->isManaged()) {
            $paginator->appends($this->paginationQuery($state));
        }

        $tableId = $this->tableId();
        $hasDetail = $detailColumns !== [] || $this->detail !== null;
        $columns = array_map(fn (Column $column): array => $column->headingData($this->sortContext($column, $sortColumn, $sortDirection, $state)), $tableColumns);
        $rows = [];
        $seen = [];

        foreach ($rowsSource as $index => $record) {
            $rowKey = $this->resolveRowKey($record, $index);
            $identity = get_debug_type($rowKey).':'.(string) $rowKey;

            if (isset($seen[$identity])) {
                throw new InvalidArgumentException("Table 有重複 row key [{$rowKey}]。");
            }

            $seen[$identity] = true;
            $rowIndex = count($rows);
            $cells = [];

            foreach ($tableColumns as $columnIndex => $column) {
                $cells[] = [
                    'key' => $column->key(),
                    'align' => $columns[$columnIndex]['align'],
                    'wrap' => $columns[$columnIndex]['wrap'],
                    'html' => $column->resolveCell($record, $rowKey, $rowIndex),
                ];
            }

            $rows[] = [
                'key' => $rowKey,
                'record' => $record,
                'cells' => $cells,
                'detailId' => $hasDetail ? $tableId.'-detail-'.$rowIndex : null,
                'detail' => $hasDetail ? $this->detailData($detailColumns, $record, $rowKey, $rowIndex) : null,
            ];
        }

        return [
            'tableId' => $tableId,
            'columns' => $columns,
            'rows' => $rows,
            'caption' => $this->evaluate($this->caption),
            'accessibleLabel' => $this->accessibleLabel,
            'emptyState' => $this->evaluate($this->emptyState),
            'striped' => $this->striped,
            'hoverable' => $this->hoverable,
            'compact' => $this->compact,
            'pagination' => $this->resolvePagination($paginator),
            'hasDetail' => $hasDetail,
            'detailLabel' => $this->detailLabel,
            'colspan' => count($columns) + ($hasDetail ? 1 : 0),
            'toolbar' => $this->toolbarData($state, $allColumns, $shown, $filters, $filterValues, $searchColumns !== [], $perPage),
        ];
    }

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
     * 只接受宣告為受管排序的欄位，避免使用者以 query string 對任意欄位排序。
     *
     * @param  list<Column>  $columns
     * @return array{0: string|null, 1: string}
     */
    private function resolveSort(array $columns, TableState $state): array
    {
        if ($state->sortColumn !== null) {
            $column = $this->findColumn($columns, $state->sortColumn);

            if ($column !== null && $column->isManagedSortable()) {
                return [$state->sortColumn, $state->sortDirection ?? 'asc'];
            }
        }

        return [$this->defaultSortColumn, $this->defaultSortDirection];
    }

    /** @param  list<Column>  $columns */
    private function findColumn(array $columns, string $key): ?Column
    {
        foreach ($columns as $column) {
            if ($column->key() === $key) {
                return $column;
            }
        }

        return null;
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

    /** @return array<string, mixed> */
    private function sortContext(Column $column, ?string $sortColumn, string $sortDirection, TableState $state): array
    {
        if (! $column->isManagedSortable()) {
            return [];
        }

        $current = $sortColumn === $column->key() ? $sortDirection : null;
        // 排序循環：未排序 → 升冪 → 降冪 → 回到預設。
        $next = match ($current) {
            null => 'asc',
            'asc' => 'desc',
            default => null,
        };

        return [
            'sortDirection' => $current,
            'nextDirection' => $next ?? 'asc',
            'sortUrl' => $this->urlFor($state->with([
                'sortColumn' => $next === null ? null : $column->key(),
                'sortDirection' => $next,
            ])),
        ];
    }

    /** @return array<string, mixed> */
    private function paginationQuery(TableState $state): array
    {
        $query = $this->foreignQuery([$this->getPageName()]);
        $tableQuery = $state->toQuery();

        if ($tableQuery === []) {
            return $query;
        }

        return $this->queryStringIdentifier === null
            ? array_merge($query, $tableQuery)
            : array_merge($query, [$this->queryStringIdentifier => $tableQuery]);
    }

    private function resolvePagination(?PaginatorContract $paginator): ?Pagination
    {
        if ($this->pagination instanceof Pagination) {
            return $this->pagination;
        }

        if ($paginator === null) {
            return null;
        }

        if ($this->pagination instanceof Closure) {
            $pagination = ($this->pagination)($paginator, $this);

            if (! $pagination instanceof Pagination) {
                throw new InvalidArgumentException('Table pagination Closure 必須回傳 Pagination。');
            }

            return $pagination;
        }

        return Pagination::make($paginator);
    }

    /**
     * @param  list<Column>  $columns
     * @return array{entries: list<array{key: string|null, label: string|Htmlable, html: HtmlString}>, html: string|Htmlable|null}
     */
    private function detailData(array $columns, mixed $record, int|string $rowKey, int $rowIndex): array
    {
        $entries = array_map(static fn (Column $column): array => [
            'key' => $column->key(),
            'label' => $column->getLabel(),
            'html' => $column->resolveCell($record, $rowKey, $rowIndex),
        ], $columns);

        $html = $this->detail === null ? null : ($this->detail)($record, $this);

        if ($html !== null && ! is_string($html) && ! $html instanceof Htmlable) {
            throw new InvalidArgumentException('Table detail 必須回傳 string、Htmlable 或 null。');
        }

        return ['entries' => $entries, 'html' => $html];
    }

    /**
     * @param  list<Column>  $columns
     * @param  list<string>  $shown
     * @param  list<BaseFilter>  $filters
     * @param  array<string, mixed>  $filterValues
     * @return array<string, mixed>|null
     */
    private function toolbarData(
        TableState $state,
        array $columns,
        array $shown,
        array $filters,
        array $filterValues,
        bool $searchable,
        ?int $perPage,
    ): ?array {
        $toggleable = array_values(array_filter($columns, static fn (Column $column): bool => $column->isToggleable()));
        $hasPerPage = $perPage !== null && count($this->perPageOptions) > 1;

        if (! $searchable && $filters === [] && $toggleable === [] && ! $hasPerPage) {
            return null;
        }

        $tableId = $this->tableId();
        $indicators = [];

        foreach ($filters as $filter) {
            $value = $filterValues[$filter->name()];

            if ($value === null) {
                continue;
            }

            $remaining = array_diff_key($state->filters, [$filter->name() => true]);
            // 「_」哨兵代表使用者已經操作過篩選，移除這一項後不該再套用預設值。
            $removeUrl = $this->urlFor($state->with(['filters' => ['_' => '1'] + $remaining]));

            foreach ($filter->indicators($value) as $label) {
                $indicators[] = ['label' => $label, 'removeUrl' => $removeUrl];
            }
        }

        $hasActive = $indicators !== [] || $state->search !== null;
        $filterControls = array_map(fn (BaseFilter $filter): HtmlString => $filter->renderControl(
            $this->paramName('filters', $filter->name()),
            $tableId.'-filter-'.$filter->name(),
            $filterValues[$filter->name()],
        ), $filters);

        return [
            'action' => $this->currentRequest()->url(),
            'searchable' => $searchable,
            'searchName' => $this->paramName('search'),
            'searchValue' => $state->search,
            'searchPlaceholder' => $this->searchPlaceholder,
            'filterControls' => $filterControls,
            'filtersLayout' => $this->filtersLayout,
            'filtersSentinelName' => $this->paramName('filters', '_'),
            'activeFilterCount' => count(array_filter($filterValues, static fn (mixed $value): bool => $value !== null)),
            'indicators' => $indicators,
            'resetUrl' => $hasActive ? $this->urlFor($state->with(['search' => null, 'filters' => []])) : null,
            'hiddenInputs' => $this->hiddenInputs(array_merge(
                $this->tableQueryWithout($state, ['search', 'filters', 'per_page']),
                $this->foreignQuery([$this->getPageName()]),
            )),
            'perPage' => $hasPerPage ? $perPage : null,
            'perPageName' => $this->paramName('per_page'),
            'perPageOptions' => $this->perPageOptions,
            'toggleableColumns' => array_map(static fn (Column $column): array => [
                'key' => $column->key(),
                'label' => $column->getLabel(),
                'checked' => in_array($column->key(), $shown, true),
            ], $toggleable),
            'columnsName' => $this->paramName('columns').'[]',
            'columnsHiddenInputs' => $this->hiddenInputs(array_merge(
                $this->tableQueryWithout($state, ['columns']),
                $this->foreignQuery([$this->getPageName()]),
            )),
        ];
    }

    /**
     * 目前 request 中不屬於這張表的 query 參數。
     *
     * @param  list<string>  $without
     * @return array<string, mixed>
     */
    private function foreignQuery(array $without = []): array
    {
        $query = $this->currentRequest()->query();
        $own = $this->queryStringIdentifier === null
            ? ['search', 'sort', 'direction', 'filters', 'per_page', 'columns']
            : [$this->queryStringIdentifier];

        return Arr::except($query, array_merge($own, $without));
    }

    /**
     * 表格狀態中，除了 $without 以外仍要隨表單送出的部分。
     *
     * @param  list<string>  $without
     * @return array<string, mixed>
     */
    private function tableQueryWithout(TableState $state, array $without): array
    {
        $query = Arr::except($state->toQuery(), $without);

        if ($query === []) {
            return [];
        }

        return $this->queryStringIdentifier === null ? $query : [$this->queryStringIdentifier => $query];
    }

    /**
     * 把巢狀 query 陣列攤平成 hidden input。
     *
     * @param  array<int|string, mixed>  $query
     * @return list<array{name: string, value: string}>
     */
    private function hiddenInputs(array $query, ?string $prefix = null): array
    {
        $inputs = [];

        foreach ($query as $key => $value) {
            $name = $prefix === null ? (string) $key : $prefix.'['.(is_int($key) ? '' : $key).']';

            if (is_array($value)) {
                array_push($inputs, ...$this->hiddenInputs($value, $name));
            } elseif (is_scalar($value)) {
                $inputs[] = ['name' => $name, 'value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value];
            }
        }

        return $inputs;
    }

    private function tableId(): string
    {
        $seed = $this->queryStringIdentifier ?? $this->nodeKey ?? 'instance-'.spl_object_id($this);

        return 'cg-table-'.substr(hash('xxh128', $seed), 0, 10);
    }

    private function currentRequest(): Request
    {
        return $this->request ?? app('request');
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
