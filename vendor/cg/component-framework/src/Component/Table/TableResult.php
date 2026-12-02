<?php

namespace Cg\ComponentFramework\Component\Table;

use Cg\ComponentFramework\Component\Table\Contracts\TableColumnNode;
use Cg\ComponentFramework\Component\Table\Filters\BaseFilter;
use Cg\ComponentFramework\Component\Table\Grouping\Group;
use Illuminate\Contracts\Pagination\CursorPaginator as CursorPaginatorContract;
use Illuminate\Contracts\Pagination\Paginator as PaginatorContract;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Table::resolve() 的結果：已套用搜尋、篩選、排序、分頁與彙總的資料，與渲染無關。
 *
 * 可以在 Controller、匯出、API 或測試中直接使用，不需要先渲染 HTML：
 *
 *   $result = $table->resolve();
 *   foreach ($result->rows as $row) { $row['record']; }
 *   $result->summaries['all']['total'];
 */
final class TableResult
{
    /**
     * @param  list<TableColumnNode>  $tree  依使用者順序排列、已套用欄位切換的頂層節點
     * @param  list<Column>  $allColumns  所有可見葉節點（含被切換隱藏者），宣告順序
     * @param  list<Column>  $tableColumns  主表格輸出的欄位（不含 collapsible）
     * @param  list<Column>  $detailColumns  收進展開面板的欄位
     * @param  list<string>  $shownToggleable
     * @param  list<BaseFilter>  $filters
     * @param  array<string, mixed>  $filterValues
     * @param  array<string, mixed>  $filterInputs  篩選器收到的原始值（query string 或預設值），用來回填控制項
     * @param  array<string, list<string>>  $filterErrors  驗證失敗的篩選器 => 錯誤訊息；這些篩選器不會被套用
     * @param  list<array{record: mixed, key: int|string, index: int, group: string|null}>  $rows
     * @param  array<string, array{title: string, count: int}>  $groups
     * @param  array<string, array<string, list<array{label: string, value: mixed, html: string|Htmlable|null}>>>  $summaries  scope → column key → 彙總
     * @param  array<string, array<string, list<array{label: string, value: mixed, html: string|Htmlable|null}>>>  $groupSummaries  group key → column key → 彙總
     */
    public function __construct(
        public readonly TableState $state,
        public readonly array $tree,
        public readonly array $allColumns,
        public readonly array $tableColumns,
        public readonly array $detailColumns,
        public readonly array $shownToggleable,
        public readonly ColumnSet $columnSet,
        public readonly array $filters,
        public readonly array $filterValues,
        public readonly bool $searchable,
        public readonly array $rows,
        public readonly PaginatorContract|CursorPaginatorContract|null $paginator,
        public readonly ?int $perPage,
        public readonly ?string $sortColumn,
        public readonly string $sortDirection,
        public readonly ?Group $group,
        public readonly array $groups,
        public readonly array $summaries,
        public readonly array $groupSummaries,
        public readonly bool $managed,
        public readonly array $filterInputs = [],
        public readonly array $filterErrors = [],
    ) {}

    /** @return list<mixed> */
    public function records(): array
    {
        return array_map(static fn (array $row): mixed => $row['record'], $this->rows);
    }

    /** 以 ColumnSet 解析某一列某一欄的原始 state（含公式）。 */
    public function state(array $row, string $column): mixed
    {
        return $this->columnSet->resolve($column, $row['record'], $row['key'], $row['index']);
    }
}
