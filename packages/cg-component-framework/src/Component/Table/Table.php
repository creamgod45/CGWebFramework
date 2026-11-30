<?php

namespace Cg\ComponentFramework\Component\Table;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Pagination\Pagination;
use Cg\ComponentFramework\Component\Support\NodeCollection;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

class Table extends Component
{
    protected string $view = 'cg-component::Table.TableView';

    protected NodeCollection $columns;

    protected iterable|Closure $records = [];

    protected string|Closure|null $rowKey = null;

    protected string|Htmlable|Closure|null $caption = null;

    protected string $accessibleLabel = '資料表';

    protected string|Htmlable|Closure $emptyState = '沒有資料';

    protected bool $striped = false;

    protected bool $hoverable = true;

    protected bool $compact = false;

    protected ?Pagination $pagination = null;

    final protected function __construct(iterable $columns = [])
    {
        $this->columns = new NodeCollection($this, Column::class, $columns);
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

    public function records(iterable|Closure $records): static
    {
        $this->records = $records;

        return $this;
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

    public function pagination(?Pagination $pagination): static
    {
        $this->pagination = $pagination;

        return $this;
    }

    protected function viewData(): array
    {
        /** @var array<int, Column> $columnComponents */
        $columnComponents = array_values(array_filter(
            $this->columns->all(),
            static fn (Column $column): bool => $column->isVisible(),
        ));

        if ($columnComponents === []) {
            throw new InvalidArgumentException('Table 至少需要一個可見的 Column。');
        }

        $records = $this->evaluate($this->records);

        if (! is_iterable($records)) {
            throw new InvalidArgumentException('Table records 必須是 iterable。');
        }

        $columns = array_map(static fn (Column $column): array => $column->headingData(), $columnComponents);
        $rows = [];
        $seen = [];

        foreach ($records as $index => $record) {
            $rowKey = $this->resolveRowKey($record, $index);
            $identity = get_debug_type($rowKey).':'.(string) $rowKey;

            if (isset($seen[$identity])) {
                throw new InvalidArgumentException("Table 有重複 row key [{$rowKey}]。");
            }

            $seen[$identity] = true;
            $cells = [];

            foreach ($columnComponents as $columnIndex => $column) {
                $cells[] = [
                    'key' => $column->key(),
                    'align' => $columns[$columnIndex]['align'],
                    'wrap' => $columns[$columnIndex]['wrap'],
                    'html' => $column->resolveCell($record, $rowKey, count($rows)),
                ];
            }

            $rows[] = ['key' => $rowKey, 'record' => $record, 'cells' => $cells];
        }

        return [
            'columns' => $columns,
            'rows' => $rows,
            'caption' => $this->evaluate($this->caption),
            'accessibleLabel' => $this->accessibleLabel,
            'emptyState' => $this->evaluate($this->emptyState),
            'striped' => $this->striped,
            'hoverable' => $this->hoverable,
            'compact' => $this->compact,
            'pagination' => $this->pagination,
        ];
    }

    private function resolveRowKey(mixed $record, int|string $index): int|string
    {
        $key = match (true) {
            $this->rowKey instanceof Closure => ($this->rowKey)($record, $index, $this),
            is_string($this->rowKey) => data_get($record, $this->rowKey),
            default => $index,
        };

        if (! is_int($key) && ! is_string($key) || $key === '') {
            throw new InvalidArgumentException('Table row key 必須是非空字串或整數。');
        }

        return $key;
    }
}
