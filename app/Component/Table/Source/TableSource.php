<?php

namespace App\Component\Table\Source;

use App\Component\Table\Column;
use Closure;
use Illuminate\Contracts\Pagination\Paginator as PaginatorContract;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use InvalidArgumentException;

/**
 * Table 資料源的統一介面。
 *
 * - {@see QuerySource}：Eloquent Builder、Relation、Query Builder、Model class，由資料庫搜尋／篩選／排序／分頁。
 * - {@see CollectionSource}：array、Collection、LazyCollection、任何 iterable，在記憶體中處理。
 * - {@see PaginatorSource}：呼叫端已處理好的 Paginator，表格只負責呈現與分頁導覽。
 *
 * Table 只透過這個介面操作，所以欄位、篩選器不需要知道資料從哪裡來；
 * 真的需要原生查詢時，Filter::query() / Column::searchUsing() 會拿到 Builder。
 */
abstract class TableSource
{
    public static function from(mixed $records): self
    {
        if ($records instanceof self) {
            return $records;
        }

        if (is_string($records) && is_subclass_of($records, Model::class)) {
            return new QuerySource($records::query());
        }

        return match (true) {
            $records instanceof EloquentBuilder,
            $records instanceof Relation,
            $records instanceof QueryBuilder => new QuerySource($records),
            $records instanceof PaginatorContract => new PaginatorSource($records),
            is_iterable($records) => new CollectionSource($records),
            $records instanceof Arrayable => new CollectionSource($records->toArray()),
            default => throw new InvalidArgumentException(
                'Table records 必須是 iterable、Eloquent／Query Builder、Relation、Paginator 或 Model class，收到 '
                .get_debug_type($records).'。'
            ),
        };
    }

    /** 這個資料源是否由 Table 負責搜尋、篩選、排序與分頁。 */
    public function isManaged(): bool
    {
        return true;
    }

    /**
     * 在所有 $columns 之間做 OR 搜尋。
     *
     * @param  list<Column>  $columns
     */
    abstract public function search(array $columns, string $search): void;

    abstract public function sort(Column|string $column, string $direction): void;

    /**
     * 套用篩選。$query 給查詢型資料源，$record 給記憶體資料源；
     * 由各資料源決定呼叫哪一個，缺少對應實作時丟出清楚的錯誤。
     *
     * @param  Closure(mixed $query): mixed|null  $query
     * @param  Closure(mixed $record): bool|null  $record
     */
    abstract public function filter(?Closure $query, ?Closure $record, string $label): void;

    /** @return iterable<int|string, mixed> */
    abstract public function get(): iterable;

    abstract public function paginate(int $perPage, string $pageName, bool $simple = false): PaginatorContract;

    /** 呼叫端已處理好分頁時（PaginatorSource）回傳該 Paginator。 */
    public function paginator(): ?PaginatorContract
    {
        return null;
    }
}
