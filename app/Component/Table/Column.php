<?php

namespace App\Component\Table;

use App\Component\Badge\Badge;
use App\Component\Component;
use App\Component\Icon\Icon;
use App\Component\Support\SafeUrl;
use App\Support\Linker\LinkerAttributes;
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

class Column extends Component
{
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
    public function getSearchValues(mixed $record): array
    {
        if ($this->stateResolver !== null && $this->searchAttributes === null) {
            return [$this->getState($record)];
        }

        return array_map(static fn (string $attribute): mixed => data_get($record, $attribute), $this->getSearchAttributes());
    }

    /** 未格式化的原始 state，供記憶體資料源排序。 */
    public function getSortValue(mixed $record): mixed
    {
        if ($this->stateResolver !== null && $this->sortAttribute === null) {
            return $this->getState($record);
        }

        return data_get($record, $this->getSortAttribute());
    }

    public function getState(mixed $record, int|string|null $rowKey = null, int $rowIndex = 0): mixed
    {
        return $this->stateResolver === null
            ? data_get($record, (string) $this->nodeKey)
            : ($this->stateResolver)($record, $this, $rowKey, $rowIndex);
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

    public function resolveCell(mixed $record, int|string $rowKey, int $rowIndex): HtmlString
    {
        $raw = $this->getState($record, $rowKey, $rowIndex);
        $state = $raw;

        if ($this->stateFormatter !== null) {
            $state = ($this->stateFormatter)($state, $record, $this, $rowKey, $rowIndex);
        } elseif ($this->boolean !== null) {
            $state = $this->booleanIcon($raw);
        } else {
            $state = $this->applyFormat($state, $record);
        }

        if ($state === null || $state === '') {
            $state = $this->evaluate($this->placeholder);
        } elseif ($this->badge !== false && ! $state instanceof Htmlable) {
            $state = $this->badgeFor($this->stringify($state), $raw, $record);
        }

        $html = $this->cellHtml($state);
        $description = $this->description instanceof Closure
            ? ($this->description)($record, $this)
            : $this->description;

        if ($description !== null && $description !== '') {
            $html .= '<span class="cg-table__description">'.$this->cellHtml($description).'</span>';
        }

        return new HtmlString($html);
    }

    protected function viewData(): array
    {
        return $this->headingData();
    }

    private function cellHtml(mixed $state): string
    {
        if ($state instanceof Htmlable) {
            return $state->toHtml();
        }

        return e($this->stringify($state));
    }

    private function stringify(mixed $state): string
    {
        if ($state !== null && ! is_scalar($state) && ! $state instanceof Stringable) {
            throw new InvalidArgumentException(
                "Column [{$this->nodeKey}] 的 cell 值必須是 scalar、Stringable、Htmlable 或 null。"
            );
        }

        return $state === null ? '' : (is_bool($state) ? ($state ? '1' : '0') : (string) $state);
    }

    private function applyFormat(mixed $state, mixed $record): mixed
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
            $prefix = $this->prefix instanceof Closure ? ($this->prefix)($record, $this) : $this->prefix;
            $suffix = $this->suffix instanceof Closure ? ($this->suffix)($record, $this) : $this->suffix;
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

    private function assertAttribute(mixed $attribute): void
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
