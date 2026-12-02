<?php

namespace Cg\ComponentFramework\Component\Table;

use Cg\ComponentFramework\Component\Badge\Badge;
use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Icon\Icon;
use Cg\ComponentFramework\Component\Support\SafeUrl;
use Cg\ComponentFramework\Component\Table\Contracts\TableColumnNode;
use Cg\ComponentFramework\Component\Table\Formula\Expression;
use Cg\ComponentFramework\Component\Table\Formula\FormulaException;
use Cg\ComponentFramework\Component\Table\Summaries\Summarizer;
use Cg\ComponentFramework\Support\Linker\LinkerAttributes;
use BackedEnum;
use Closure;
use DateTimeInterface;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Stringable;
use UnitEnum;

/**
 * 表格欄位。可直接使用，也可以繼承成特定用途的欄位：覆寫 formatCellState()
 * 就能改變 cell 的呈現（見 Columns\ImageColumn、Columns\TextInputColumn 等）。
 */
class Column extends Component implements TableColumnNode
{
    public const BREAKPOINTS = ['sm', 'md', 'lg', 'xl'];

    public const RELATION_AGGREGATES = ['count', 'exists', 'sum', 'avg', 'min', 'max'];

    public const ALIGNS = ['start', 'center', 'end'];

    public const SORT_DIRECTIONS = ['asc', 'desc'];

    protected string $view = 'cg-component::Table.ColumnView';

    protected string|Htmlable|Closure $label;

    protected ?Closure $stateResolver = null;

    protected ?Closure $stateFormatter = null;

    protected string|Htmlable|Closure|null $placeholder = null;

    protected string $align = 'start';

    protected bool $wrap = true;

    protected bool $sortable = false;

    protected string|Closure|null $sortUrl = null;

    protected ?string $sortDirection = null;

    /** @var array{method: string, extra: array}|null */
    protected ?array $sortLinker = null;

    protected ?string $sortAttribute = null;

    /** @var (Closure(mixed, string): mixed)|null */
    protected ?Closure $sortQueryCallback = null;

    protected bool $searchable = false;

    /** @var list<string>|null */
    protected ?array $searchAttributes = null;

    /** @var (Closure(mixed, string): mixed)|null */
    protected ?Closure $searchQueryCallback = null;

    protected bool $toggleable = false;

    protected bool $toggledHiddenByDefault = false;

    protected bool $collapsible = false;

    /** @var array{type: string, options: array<string, mixed>}|null */
    protected ?array $format = null;

    protected ?int $limit = null;

    protected string $limitEnd = '…';

    protected string|Closure|null $prefix = null;

    protected string|Closure|null $suffix = null;

    /** @var array<string, string>|Closure|false */
    protected array|Closure|false $badge = false;

    /** @var array{true: string, false: string}|null */
    protected ?array $boolean = null;

    protected string|Htmlable|Closure|null $description = null;

    protected ?Expression $formula = null;

    protected bool|Closure $copyable = false;

    protected string $copyLabel = '複製';

    protected int|Closure $colspan = 1;

    protected ?string $visibleFrom = null;

    /** @var list<Summarizer> */
    protected array $summarizers = [];

    /** @var array{relation: string, function: string, column: string|null}|null */
    protected ?array $relationAggregate = null;

    final protected function __construct(string $key, string|Htmlable|Closure|null $label = null)
    {
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_.-]*$/', $key)) {
            throw new InvalidArgumentException("Column key 不合法 [{$key}]。");
        }

        $this->nodeKey = $key;
        $this->label = $label ?? $key;
    }

    public static function make(string $key, string|Htmlable|Closure|null $label = null): static
    {
        return new static($key, $label);
    }

    public function label(string|Htmlable|Closure $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function stateUsing(?Closure $resolver): static
    {
        $this->stateResolver = $resolver;

        return $this;
    }

    public function formatStateUsing(?Closure $formatter): static
    {
        $this->stateFormatter = $formatter;

        return $this;
    }

    public function placeholder(string|Htmlable|Closure|null $placeholder): static
    {
        $this->placeholder = $placeholder;

        return $this;
    }

    public function align(string $align): static
    {
        if (! in_array($align, self::ALIGNS, true)) {
            throw new InvalidArgumentException('Column align 只接受 start、center 或 end。');
        }

        $this->align = $align;

        return $this;
    }

    public function wrap(bool $condition = true): static
    {
        $this->wrap = $condition;

        return $this;
    }

    public function sortable(string|Closure|null $url = null): static
    {
        $this->sortable = true;

        if ($url !== null) {
            $this->sortUrl($url);
        }

        return $this;
    }

    public function sortUrl(string|Closure|null $url): static
    {
        if ($url !== null && $this->sortLinker !== null) {
            throw new InvalidArgumentException('Column sortUrl 與 linkerSort 不可同時設定。');
        }

        $this->sortable = $url !== null;
        $this->sortUrl = $url;

        return $this;
    }

    public function linkerSort(string $method, array $extra = []): static
    {
        if ($this->sortUrl !== null) {
            throw new InvalidArgumentException('Column linkerSort 與 sortUrl 不可同時設定。');
        }

        // 交給既有 LinkerAttributes 做 method 與 payload 的同一套驗證。
        LinkerAttributes::bindingValue([['call' => $method, 'extra' => $extra]]);
        $this->sortable = true;
        $this->sortLinker = compact('method', 'extra');

        return $this;
    }

    public function sortDirection(?string $direction): static
    {
        if ($direction !== null && ! in_array($direction, self::SORT_DIRECTIONS, true)) {
            throw new InvalidArgumentException('Column sortDirection 只接受 asc、desc 或 null。');
        }

        $this->sortDirection = $direction;

        return $this;
    }

    /** 排序實際使用的欄位，預設與 key 相同；Eloquent 關聯點號會轉成子查詢排序。 */
    public function sortAttribute(string $attribute): static
    {
        $this->assertAttribute($attribute);
        $this->sortable = true;
        $this->sortAttribute = $attribute;

        return $this;
    }

    /** @param  Closure(mixed $query, string $direction): mixed  $callback  只適用查詢資料源 */
    public function sortUsing(Closure $callback): static
    {
        $this->sortable = true;
        $this->sortQueryCallback = $callback;

        return $this;
    }

    /**
     * 加入表格全域搜尋。傳入陣列可指定實際搜尋的欄位（可含關聯點號）。
     *
     * @param  bool|array<array-key, string>  $condition
     */
    public function searchable(bool|array $condition = true): static
    {
        if (is_array($condition)) {
            if ($condition === []) {
                throw new InvalidArgumentException("Column [{$this->nodeKey}] searchable 欄位不可為空陣列。");
            }

            array_walk($condition, fn (mixed $attribute) => $this->assertAttribute($attribute));
            $this->searchAttributes = array_values($condition);
        }

        $this->searchable = $condition !== false;

        return $this;
    }

    /** @param  Closure(mixed $query, string $search): mixed  $callback  只適用查詢資料源，應使用 orWhere */
    public function searchUsing(Closure $callback): static
    {
        $this->searchable = true;
        $this->searchQueryCallback = $callback;

        return $this;
    }

    /** 讓使用者在「欄位」選單切換顯示；hiddenByDefault 決定初始狀態。 */
    public function toggleable(bool $condition = true, bool $hiddenByDefault = false): static
    {
        $this->toggleable = $condition;
        $this->toggledHiddenByDefault = $condition && $hiddenByDefault;

        return $this;
    }

    /** 收進每列的展開面板，以「標籤：值」呈現，不佔主表格的欄寬。 */
    public function collapsible(bool $condition = true): static
    {
        $this->collapsible = $condition;

        return $this;
    }

    public function date(string $format = 'Y-m-d', ?string $timezone = null): static
    {
        return $this->setFormat('date', compact('format', 'timezone'));
    }

    public function dateTime(string $format = 'Y-m-d H:i', ?string $timezone = null): static
    {
        return $this->setFormat('date', compact('format', 'timezone'));
    }

    public function numeric(int $decimals = 0, string $decimalSeparator = '.', string $thousandsSeparator = ','): static
    {
        return $this->setFormat('numeric', compact('decimals', 'decimalSeparator', 'thousandsSeparator'));
    }

    public function money(string $currency = 'TWD', int $decimals = 0, ?string $locale = null): static
    {
        if (! preg_match('/^[A-Z]{3}$/', $currency)) {
            throw new InvalidArgumentException("Column money currency 必須是 ISO 4217 代碼 [{$currency}]。");
        }

        return $this->setFormat('money', compact('currency', 'decimals', 'locale'));
    }

    public function limit(?int $length, string $end = '…'): static
    {
        if ($length !== null && $length < 1) {
            throw new InvalidArgumentException('Column limit 必須大於 0。');
        }

        $this->limit = $length;
        $this->limitEnd = $end;

        return $this;
    }

    public function prefix(string|Closure|null $prefix): static
    {
        $this->prefix = $prefix;

        return $this;
    }

    public function suffix(string|Closure|null $suffix): static
    {
        $this->suffix = $suffix;

        return $this;
    }

    /**
     * 以 Badge 呈現。$colors 可為「原始值 → 顏色」對照表，或 fn ($state, $record) => 'success'。
     *
     * @param  array<string, string>|Closure|bool  $colors
     */
    public function badge(array|Closure|bool $colors = true): static
    {
        $this->badge = $colors === true ? [] : $colors;

        return $this;
    }

    /** 以圖示呈現真偽值，並保留可被螢幕閱讀器讀出的文字。 */
    public function boolean(string $trueLabel = '是', string $falseLabel = '否'): static
    {
        $this->boolean = ['true' => $trueLabel, 'false' => $falseLabel];

        return $this;
    }

    /** cell 下方的次要說明；Closure 收到 ($record, $column)。 */
    public function description(string|Htmlable|Closure|null $description): static
    {
        $this->description = $description;

        return $this;
    }

    /**
     * 類 Excel 公式，參照同一列的其他欄位（或紀錄上的任何屬性）。
     * 公式欄位可以互相參照；循環參照會在 cell 顯示 #CYCLE!。
     */
    public function formula(?string $formula): static
    {
        $this->formula = $formula === null ? null : Expression::parse($formula);

        return $this;
    }

    public function hasFormula(): bool
    {
        return $this->formula !== null;
    }

    /**
     * 在 cell 旁加上複製按鈕。Closure 可自訂複製的內容：fn ($record, $state) => ...
     */
    public function copyable(bool|Closure $condition = true, string $label = '複製'): static
    {
        $this->copyable = $condition;
        $this->copyLabel = $label;

        return $this;
    }

    /** 這一格往右合併幾欄（被合併的欄位在該列不輸出）。Closure 收到 ($record, $column)。 */
    public function colspan(int|Closure $span): static
    {
        if (is_int($span) && $span < 1) {
            throw new InvalidArgumentException('Column colspan 必須大於 0。');
        }

        $this->colspan = $span;

        return $this;
    }

    public function getColspan(mixed $record): int
    {
        $span = $this->colspan instanceof Closure ? ($this->colspan)($record, $this) : $this->colspan;

        if (! is_int($span) || $span < 1) {
            throw new InvalidArgumentException("Column [{$this->nodeKey}] colspan 必須回傳大於 0 的整數。");
        }

        return $span;
    }

    public function hasColspan(): bool
    {
        return $this->colspan !== 1;
    }

    /** 容器寬度小於斷點時隱藏這一欄（以 container query 判斷，不需要 JavaScript）。 */
    public function visibleFrom(?string $breakpoint): static
    {
        if ($breakpoint !== null && ! in_array($breakpoint, self::BREAKPOINTS, true)) {
            throw new InvalidArgumentException('Column visibleFrom 只接受 sm、md、lg、xl 或 null。');
        }

        $this->visibleFrom = $breakpoint;

        return $this;
    }

    public function getVisibleFrom(): ?string
    {
        return $this->visibleFrom;
    }

    /** @param Summarizer|iterable<mixed> $summarizers 一個或多個 Summarizer */
    public function summarize(Summarizer|iterable $summarizers): static
    {
        $summarizers = $summarizers instanceof Summarizer ? [$summarizers] : $summarizers;
        $this->summarizers = [];

        foreach ($summarizers as $summarizer) {
            if (! $summarizer instanceof Summarizer) {
                throw new InvalidArgumentException("Column [{$this->nodeKey}] summarize 只接受 Summarizer。");
            }

            $this->summarizers[] = $summarizer;
        }

        return $this;
    }

    /** @return list<Summarizer> */
    public function getSummarizers(): array
    {
        return $this->summarizers;
    }

    /** 關聯筆數（withCount），結果放在這一欄的 key 上。 */
    public function counts(string $relation): static
    {
        return $this->relationAggregate($relation, 'count');
    }

    /** 關聯加總（withSum）。 */
    public function sum(string $relation, string $column): static
    {
        return $this->relationAggregate($relation, 'sum', $column);
    }

    public function avg(string $relation, string $column): static
    {
        return $this->relationAggregate($relation, 'avg', $column);
    }

    public function min(string $relation, string $column): static
    {
        return $this->relationAggregate($relation, 'min', $column);
    }

    public function max(string $relation, string $column): static
    {
        return $this->relationAggregate($relation, 'max', $column);
    }

    /** 關聯聚合欄位：只適用 Eloquent 資料源，以子查詢計算，可排序。 */
    public function relationAggregate(string $relation, string $function, ?string $column = null): static
    {
        if (! in_array($function, self::RELATION_AGGREGATES, true)) {
            throw new InvalidArgumentException('Column relationAggregate 只接受 '.implode('、', self::RELATION_AGGREGATES).'。');
        }

        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $relation)) {
            throw new InvalidArgumentException("Column relationAggregate relation 不合法 [{$relation}]。");
        }

        if (! in_array($function, ['count', 'exists'], true)) {
            if ($column === null) {
                throw new InvalidArgumentException("Column relationAggregate [{$function}] 需要欄位。");
            }

            $this->assertAttribute($column);
        }

        $this->relationAggregate = compact('relation', 'function', 'column');

        return $this;
    }

    /** @return array{relation: string, function: string, column: string|null}|null */
    public function getRelationAggregate(): ?array
    {
        return $this->relationAggregate;
    }

    /**
     * 能在資料庫直接聚合或比對的欄位名稱；公式、stateUsing、關聯聚合回傳 null。
     */
    public function getDatabaseAttribute(): ?string
    {
        if ($this->formula !== null || $this->stateResolver !== null || $this->relationAggregate !== null) {
            return null;
        }

        return (string) $this->nodeKey;
    }

    public function leafColumns(): array
    {
        return $this->isVisible() ? [$this] : [];
    }

    public function isSortable(): bool
    {
        return $this->sortable;
    }

    /** 由 Table 依 query string 排序（相對於 sortUrl／linkerSort 的外部排序）。 */
    public function isManagedSortable(): bool
    {
        return $this->sortable && $this->sortUrl === null && $this->sortLinker === null;
    }

    public function getSortAttribute(): string
    {
        return $this->sortAttribute ?? (string) $this->nodeKey;
    }

    public function getSortQueryCallback(): ?Closure
    {
        return $this->sortQueryCallback;
    }

    public function isSearchable(): bool
    {
        return $this->searchable;
    }

    /** @return list<string> */
    public function getSearchAttributes(): array
    {
        return $this->searchAttributes ?? [(string) $this->nodeKey];
    }

    public function getSearchQueryCallback(): ?Closure
    {
        return $this->searchQueryCallback;
    }

    public function isToggleable(): bool
    {
        return $this->toggleable;
    }

    public function isToggledHiddenByDefault(): bool
    {
        return $this->toggledHiddenByDefault;
    }

    public function isCollapsible(): bool
    {
        return $this->collapsible;
    }

    public function getLabel(): string|Htmlable
    {
        $label = $this->evaluate($this->label);

        return $label instanceof Htmlable ? $label : (string) $label;
    }

    /** 未格式化的原始 state，供記憶體資料源搜尋。 */
    public function getSearchValues(mixed $record, ?ColumnSet $columns = null): array
    {
        if (($this->stateResolver !== null || $this->formula !== null) && $this->searchAttributes === null) {
            return [$this->safeState($record, $columns)];
        }

        return array_map(static fn (string $attribute): mixed => data_get($record, $attribute), $this->getSearchAttributes());
    }

    /** 未格式化的原始 state，供記憶體資料源排序。 */
    public function getSortValue(mixed $record, ?ColumnSet $columns = null): mixed
    {
        if (($this->stateResolver !== null || $this->formula !== null) && $this->sortAttribute === null) {
            return $this->safeState($record, $columns);
        }

        return data_get($record, $this->getSortAttribute());
    }

    /**
     * 未格式化的 state。公式欄位需要 $columns 才能解析對其他欄位的參照；
     * 沒有時參照會直接讀紀錄屬性。
     */
    public function getState(mixed $record, int|string|null $rowKey = null, int $rowIndex = 0, ?ColumnSet $columns = null): mixed
    {
        if ($this->formula !== null) {
            $columns ??= new ColumnSet([]);

            return $this->formula->evaluate(
                static fn (string $reference): mixed => $columns->resolve($reference, $record, $rowKey, $rowIndex),
            );
        }

        return $this->stateResolver === null
            ? data_get($record, (string) $this->nodeKey)
            : ($this->stateResolver)($record, $this, $rowKey, $rowIndex);
    }

    /** 格式化彙總值：沿用欄位的 numeric／money／date／limit 與字串 prefix、suffix。 */
    public function formatSummaryValue(mixed $value): string|Htmlable|null
    {
        $formatted = $this->applyFormat($value, null, summary: true);

        return $formatted instanceof Htmlable ? $formatted : ($formatted === null ? null : $this->stringify($formatted));
    }

    /**
     * @param  array{sortUrl?: string|null, sortDirection?: string|null, nextDirection?: string}  $context
     *                                                                                                      由 Table 傳入的受管排序狀態
     */
    public function headingData(array $context = []): array
    {
        $sortDirection = array_key_exists('sortDirection', $context) ? $context['sortDirection'] : $this->sortDirection;
        $nextDirection = $context['nextDirection'] ?? ($sortDirection === 'asc' ? 'desc' : 'asc');
        $url = array_key_exists('sortUrl', $context) ? $context['sortUrl'] : $this->resolveSortUrl($nextDirection);
        $binding = null;

        if ($this->sortLinker !== null) {
            $binding = LinkerAttributes::bind([[
                'call' => $this->sortLinker['method'],
                'on' => 'click',
                'extra' => array_merge($this->sortLinker['extra'], [
                    'column' => $this->nodeKey,
                    'direction' => $nextDirection,
                ]),
                'prevent' => true,
            ]]);
        }

        return [
            'component' => $this,
            'key' => $this->nodeKey,
            'label' => $this->evaluate($this->label),
            'align' => $this->align,
            'wrap' => $this->wrap,
            'sortable' => $this->sortable,
            'sortDirection' => $sortDirection,
            'nextDirection' => $nextDirection,
            'sortUrl' => $url,
            'sortBinding' => $binding,
        ];
    }

    public function resolveCell(mixed $record, int|string $rowKey, int $rowIndex, ?ColumnSet $columns = null): HtmlString
    {
        try {
            $raw = $this->getState($record, $rowKey, $rowIndex, $columns);
        } catch (FormulaException $exception) {
            return new HtmlString(
                '<span class="cg-table__formula-error" title="'.e($exception->getMessage()).'">'.e($exception->errorValue).'</span>'
            );
        }

        $state = $this->formatCellState($raw, $record, $rowKey, $rowIndex);

        if ($state === null || $state === '') {
            $state = $this->evaluate($this->placeholder);
        } elseif ($this->stateFormatter !== null && $this->badge !== false && ! $state instanceof Htmlable) {
            $state = $this->badgeFor($this->stringify($state), $raw, $record);
        }

        $html = $this->cellHtml($state);
        $description = $this->description instanceof Closure
            ? ($this->description)($record, $this)
            : $this->description;

        if ($description !== null && $description !== '') {
            $html .= '<span class="cg-table__description">'.$this->cellHtml($description).'</span>';
        }

        if ($this->copyable !== false && $raw !== null && $raw !== '') {
            $html = '<span class="cg-table__copyable">'.$html.$this->copyButton($record, $raw).'</span>';
        }

        return new HtmlString($html);
    }

    /**
     * 把原始 state 轉成要輸出的內容（string、Htmlable 或 null）。子類別覆寫這裡來
     * 建立預覽、編輯等不同用途的欄位；placeholder、description、複製按鈕仍由基底處理。
     */
    protected function formatCellState(mixed $state, mixed $record, int|string $rowKey, int $rowIndex): mixed
    {
        if ($this->stateFormatter !== null) {
            return ($this->stateFormatter)($state, $record, $this, $rowKey, $rowIndex);
        }

        if ($this->boolean !== null) {
            return $this->booleanIcon($state);
        }

        $formatted = $this->applyFormat($state, $record);

        if ($formatted !== null && $formatted !== '' && $this->badge !== false && ! $formatted instanceof Htmlable) {
            return $this->badgeFor($this->stringify($formatted), $state, $record);
        }

        return $formatted;
    }

    private function copyButton(mixed $record, mixed $raw): string
    {
        $value = $this->copyable instanceof Closure ? ($this->copyable)($record, $raw) : $raw;
        $value = $value instanceof BackedEnum ? $value->value : $value;

        if ($value === null || $value === '' || $value === false) {
            return '';
        }

        // hidden：沒有 JavaScript 時無法使用剪貼簿，table.js 綁定後才顯示。
        return '<button type="button" class="cg-table__copy" data-table-copy="'.e($this->stringify($value)).'" hidden>'
            .Icon::make('copy')->size('sm')->toHtml()
            .'<span class="cg-visually-hidden">'.e($this->copyLabel).'</span></button>';
    }

    private function safeState(mixed $record, ?ColumnSet $columns): mixed
    {
        try {
            return $this->getState($record, null, 0, $columns);
        } catch (FormulaException) {
            return null;
        }
    }

    protected function viewData(): array
    {
        return $this->headingData();
    }

    protected function cellHtml(mixed $state): string
    {
        if ($state instanceof Htmlable) {
            return $state->toHtml();
        }

        return e($this->stringify($state));
    }

    protected function stringify(mixed $state): string
    {
        if ($state !== null && ! is_scalar($state) && ! $state instanceof Stringable) {
            throw new InvalidArgumentException(
                "Column [{$this->nodeKey}] 的 cell 值必須是 scalar、Stringable、Htmlable 或 null。"
            );
        }

        return $state === null ? '' : (is_bool($state) ? ($state ? '1' : '0') : (string) $state);
    }

    protected function applyFormat(mixed $state, mixed $record, bool $summary = false): mixed
    {
        if ($state === null || $state === '') {
            return $state;
        }

        if ($state instanceof UnitEnum) {
            $state = method_exists($state, 'label')
                ? $state->label()
                : ($state instanceof BackedEnum ? $state->value : $state->name);
        }

        if ($this->format !== null) {
            $options = $this->format['options'];

            $state = match ($this->format['type']) {
                'date' => $this->formatDate($state, $options['format'], $options['timezone']),
                'numeric' => is_numeric($state)
                    ? number_format((float) $state, $options['decimals'], $options['decimalSeparator'], $options['thousandsSeparator'])
                    : $state,
                'money' => is_numeric($state) ? $this->formatMoney((float) $state, $options) : $state,
                default => $state,
            };
        }

        if ($this->limit !== null && (is_string($state) || $state instanceof Stringable)) {
            $state = Str::limit((string) $state, $this->limit, $this->limitEnd);
        }

        if ($this->prefix !== null || $this->suffix !== null) {
            $prefix = $this->prefix instanceof Closure ? ($summary ? null : ($this->prefix)($record, $this)) : $this->prefix;
            $suffix = $this->suffix instanceof Closure ? ($summary ? null : ($this->suffix)($record, $this)) : $this->suffix;
            $state = ($prefix ?? '').$this->stringify($state).($suffix ?? '');
        }

        return $state;
    }

    private function formatDate(mixed $state, string $format, ?string $timezone): mixed
    {
        if (! $state instanceof DateTimeInterface && ! is_string($state) && ! is_int($state)) {
            return $state;
        }

        $date = $state instanceof DateTimeInterface ? Carbon::instance($state) : Carbon::parse($state);

        return ($timezone === null ? $date : $date->setTimezone($timezone))->format($format);
    }

    /** @param  array{currency: string, decimals: int, locale: string|null}  $options */
    private function formatMoney(float $amount, array $options): string
    {
        if (extension_loaded('intl')) {
            $formatted = Number::currency($amount, $options['currency'], $options['locale'], $options['decimals']);

            if (is_string($formatted)) {
                return $formatted;
            }
        }

        return $options['currency'].' '.number_format($amount, $options['decimals']);
    }

    private function badgeFor(string $label, mixed $raw, mixed $record): Badge
    {
        $key = $raw instanceof BackedEnum ? (string) $raw->value : ($raw instanceof UnitEnum ? $raw->name : (is_scalar($raw) ? (string) $raw : $label));
        $color = $this->badge instanceof Closure
            ? ($this->badge)($raw, $record, $this)
            : ($this->badge[$key] ?? 'neutral');

        return Badge::make($label)->color(is_string($color) ? $color : 'neutral');
    }

    private function booleanIcon(mixed $state): ?HtmlString
    {
        if ($state === null) {
            return null;
        }

        $truthy = (bool) ($state instanceof BackedEnum ? $state->value : $state);
        $label = $truthy ? $this->boolean['true'] : $this->boolean['false'];
        $icon = Icon::make($truthy ? 'check' : 'x')->size('sm')->label($label);

        return new HtmlString(
            '<span class="cg-table-boolean cg-table-boolean--'.($truthy ? 'true' : 'false').'">'.$icon->toHtml().'</span>'
        );
    }

    /** @param  array<string, mixed>  $options */
    private function setFormat(string $type, array $options): static
    {
        $this->format = compact('type', 'options');

        return $this;
    }

    protected function assertAttribute(mixed $attribute): void
    {
        if (! is_string($attribute) || ! preg_match('/^[A-Za-z_][A-Za-z0-9_.]*$/', $attribute)) {
            throw new InvalidArgumentException('Column attribute 不合法 ['.(is_string($attribute) ? $attribute : get_debug_type($attribute)).']。');
        }
    }

    private function resolveSortUrl(string $nextDirection): ?string
    {
        if ($this->sortUrl === null) {
            return null;
        }

        $url = $this->sortUrl instanceof Closure
            ? ($this->sortUrl)($this, $nextDirection)
            : $this->sortUrl;

        if (! is_string($url) || ! SafeUrl::http($url)) {
            throw new InvalidArgumentException("Column [{$this->nodeKey}] sort URL 不安全。");
        }

        return $url;
    }
}
