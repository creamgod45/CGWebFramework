<?php

namespace Cg\ComponentFramework\Component\Table\Source;

use Cg\ComponentFramework\Component\Table\Column;
use Cg\ComponentFramework\Component\Table\ColumnSet;
use Closure;
use Illuminate\Contracts\Pagination\CursorPaginator as CursorPaginatorContract;
use Illuminate\Contracts\Pagination\Paginator as PaginatorContract;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Stringable;

/**
 * 記憶體資料源：array、Collection、LazyCollection、Generator 等任何 iterable。
 *
 * 搜尋與排序使用 Column 解析後的 state（包含 stateUsing()），
 * 所以畫面上看到什麼就能搜到什麼。key 會保留，作為預設 row key。
 */
final class CollectionSource extends TableSource
{
    private Collection $items;

    public function __construct(iterable $records)
    {
        $this->items = $records instanceof Collection ? $records : Collection::make($records);
    }

    public function modify(Closure $callback): void
    {
        $result = $callback($this->items);

        if ($result !== null) {
            if (! is_iterable($result)) {
                throw new InvalidArgumentException('modifyQueryUsing 在記憶體資料源必須回傳 iterable 或 null。');
            }

            $this->items = $result instanceof Collection ? $result : Collection::make($result);
        }
    }

    public function search(array $columns, string $search, ?ColumnSet $set = null): void
    {
        foreach ($columns as $column) {
            if ($column->getSearchQueryCallback() !== null) {
                throw new InvalidArgumentException(
                    "Column [{$column->key()}] 的 searchUsing() 只適用查詢資料源；記憶體資料源會以 state 比對。"
                );
            }
        }

        $this->items = $this->items->filter(static function (mixed $record) use ($columns, $search, $set): bool {
            foreach ($columns as $column) {
                foreach ($column->getSearchValues($record, $set) as $value) {
                    if (Str::contains(self::stringify($value), $search, ignoreCase: true)) {
                        return true;
                    }
                }
            }

            return false;
        });
    }

    public function sort(Column|string $column, string $direction, ?ColumnSet $set = null): void
    {
        if ($column instanceof Column && $column->getSortQueryCallback() !== null) {
            throw new InvalidArgumentException(
                "Column [{$column->key()}] 的 sortUsing() 只適用查詢資料源；記憶體資料源會以 state 排序。"
            );
        }

        $resolver = $column instanceof Column
            ? static fn (mixed $record): mixed => self::sortable($column->getSortValue($record, $set))
            : static fn (mixed $record): mixed => self::sortable(data_get($record, $column));

        $this->items = $this->items->sortBy($resolver, SORT_REGULAR, $direction === 'desc');
    }

    public function filter(?Closure $query, ?Closure $record, string $label): void
    {
        if ($record === null) {
            throw new InvalidArgumentException(
                "篩選器 [{$label}] 只提供 query()，記憶體資料源需要 field() 或 filterRecordsUsing()。"
            );
        }

        $this->items = $this->items->filter(static fn (mixed $item): bool => (bool) $record($item));
    }

    public function get(): iterable
    {
        return $this->items;
    }

    /** cursor 模式在記憶體資料源沒有意義，退回 simple（同樣不計算總數）。 */
    public function paginate(int $perPage, string $pageName, string $mode = 'length', mixed $page = null): PaginatorContract|CursorPaginatorContract
    {
        $simple = $mode !== 'length';

        $page = self::pageNumber($page);
        $options = ['path' => Paginator::resolveCurrentPath(), 'pageName' => $pageName];

        if ($simple) {
            // simple Paginator 靠多取一筆判斷是否還有下一頁。
            return new Paginator(
                $this->items->slice(($page - 1) * $perPage, $perPage + 1),
                $perPage,
                $page,
                $options,
            );
        }

        return new LengthAwarePaginator(
            $this->items->forPage($page, $perPage),
            $this->items->count(),
            $perPage,
            $page,
            $options,
        );
    }

    private static function stringify(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? '1' : '0',
            is_scalar($value), $value instanceof Stringable => (string) $value,
            $value instanceof \BackedEnum => (string) $value->value,
            default => '',
        };
    }

    private static function sortable(mixed $value): mixed
    {
        return match (true) {
            $value instanceof \DateTimeInterface => $value->getTimestamp(),
            $value instanceof \BackedEnum => $value->value,
            $value instanceof Stringable => (string) $value,
            is_string($value) => mb_strtolower($value),
            default => $value,
        };
    }
}
