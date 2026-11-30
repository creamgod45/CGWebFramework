<?php

namespace Cg\ComponentFramework\Component\Table;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Support\SafeUrl;
use Cg\ComponentFramework\Support\Linker\LinkerAttributes;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;
use Stringable;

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

    public function headingData(): array
    {
        $nextDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        $url = $this->resolveSortUrl($nextDirection);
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
            'sortDirection' => $this->sortDirection,
            'nextDirection' => $nextDirection,
            'sortUrl' => $url,
            'sortBinding' => $binding,
        ];
    }

    public function resolveCell(mixed $record, int|string $rowKey, int $rowIndex): HtmlString
    {
        $state = $this->stateResolver === null
            ? data_get($record, (string) $this->nodeKey)
            : ($this->stateResolver)($record, $this, $rowKey, $rowIndex);

        if ($this->stateFormatter !== null) {
            $state = ($this->stateFormatter)($state, $record, $this, $rowKey, $rowIndex);
        }

        if ($state === null || $state === '') {
            $state = $this->evaluate($this->placeholder);
        }

        if ($state instanceof Htmlable) {
            return new HtmlString($state->toHtml());
        }

        if ($state !== null && ! is_scalar($state) && ! $state instanceof Stringable) {
            throw new InvalidArgumentException(
                "Column [{$this->nodeKey}] 的 cell 值必須是 scalar、Stringable、Htmlable 或 null。"
            );
        }

        return new HtmlString(e($state === null ? '' : (string) $state));
    }

    protected function viewData(): array
    {
        return $this->headingData();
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
