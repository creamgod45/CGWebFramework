<?php

namespace Cg\ComponentFramework\Component\Table\Source;

use Cg\ComponentFramework\Component\Table\Column;
use Cg\ComponentFramework\Component\Table\ColumnSet;
use Closure;
use Illuminate\Contracts\Pagination\CursorPaginator as CursorPaginatorContract;
use Illuminate\Contracts\Pagination\Paginator as PaginatorContract;

/**
 * 呼叫端已經分頁好的資料。
 *
 * Table 無法再對一頁資料做搜尋、篩選、排序（只會得到錯誤的結果），所以這些
 * 操作在這裡是 no-op；需要由 Table 處理時，改傳 query() 讓 Table 自己分頁。
 * 仍可用 records(fn (Table $table) => ...) 讀取 $table->getState() 自行查詢。
 */
final class PaginatorSource extends TableSource
{
    public function __construct(private readonly PaginatorContract|CursorPaginatorContract $paginator) {}

    public function isManaged(): bool
    {
        return false;
    }

    public function modify(Closure $callback): void {}

    public function search(array $columns, string $search, ?ColumnSet $set = null): void {}

    public function sort(Column|string $column, string $direction, ?ColumnSet $set = null): void {}

    public function filter(?Closure $query, ?Closure $record, string $label): void {}

    public function get(): iterable
    {
        return $this->paginator->items();
    }

    public function paginate(int $perPage, string $pageName, string $mode = 'length', mixed $page = null): PaginatorContract|CursorPaginatorContract
    {
        return $this->paginator;
    }

    public function paginator(): PaginatorContract|CursorPaginatorContract
    {
        return $this->paginator;
    }
}
