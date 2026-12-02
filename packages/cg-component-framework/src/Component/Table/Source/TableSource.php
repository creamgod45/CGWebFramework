<?php

namespace Cg\ComponentFramework\Component\Table\Source;

use Cg\ComponentFramework\Component\Table\Column;
use Cg\ComponentFramework\Component\Table\ColumnSet;
use Closure;
use Illuminate\Contracts\Pagination\CursorPaginator as CursorPaginatorContract;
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
 * - {@see PaginatorSource}：呼叫端已處理好的 Paginator／CursorPaginator，表格只負責呈現與分頁導覽。
 *
 * 每次 Table::resolve() 都會建立新的資料源實例（QuerySource 會 clone 查詢），
 * 所以同一份查詢可以同時交給多張 Table，彼此的搜尋、篩選、排序不會互相影響。
 */
abstract class TableSource
{
    public const PAGINATION_MODES = ['length', 'simple', 'cursor'];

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
            $records instanceof PaginatorContract,
            $records instanceof CursorPaginatorContract => new PaginatorSource($records),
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
     * 生命週期掛勾 modifyQueryUsing()：查詢資料源收到 Builder，記憶體資料源收到 Collection。
     *
     * @param  Closure(mixed $target): mixed  $callback
     */
    abstract public function modify(Closure $callback): void;

    /**
     * 在所有 $columns 之間做 OR 搜尋。
     *
     * @param  list<Column>  $columns
     */
    abstract public function search(array $columns, string $search, ?ColumnSet $set = null): void;

    abstract public function sort(Column|string $column, string $direction, ?ColumnSet $set = null): void;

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

    /**
     * length：LengthAwarePaginator（會 COUNT 總數）
     * simple：LIMIT/OFFSET，多取一筆判斷下一頁，不 COUNT
     * cursor：以排序欄位的值當游標，不 COUNT 也不 OFFSET，適合大量資料
     *
     * $page 是 query string 裡 $pageName 的原始值（頁碼或編碼後的游標），由 Table
     * 從自己的 request 讀出；null 表示沒有帶。不可信任，各資料源必須自行驗證。
     */
    abstract public function paginate(int $perPage, string $pageName, string $mode = 'length', mixed $page = null): PaginatorContract|CursorPaginatorContract;

    /** 原始頁碼 → 正整數；非整數、小於 1 都視為第 1 頁。 */
    protected static function pageNumber(mixed $page): int
    {
        $number = is_int($page) || is_string($page) ? filter_var($page, FILTER_VALIDATE_INT) : false;

        return is_int($number) && $number >= 1 ? $number : 1;
    }

    /** 呼叫端已處理好分頁時（PaginatorSource）回傳該 Paginator。 */
    public function paginator(): PaginatorContract|CursorPaginatorContract|null
    {
        return null;
    }
}
