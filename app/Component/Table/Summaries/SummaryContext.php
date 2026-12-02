<?php

namespace App\Component\Table\Summaries;

use App\Component\Table\Column;
use App\Component\Table\ColumnSet;
use App\Component\Table\Source\QuerySource;

/**
 * 一次彙總計算所需的資料。
 *
 * $rows 是記憶體中可用的紀錄（本頁、某個群組，或記憶體資料源的全部篩選結果）；
 * $query 只有在「全部」範圍且資料源是資料庫時才有，指向已套用搜尋與篩選、尚未分頁的查詢。
 */
final class SummaryContext
{
    /**
     * @param  list<array{record: mixed, key: int|string, index: int}>  $rows
     */
    public function __construct(
        public readonly Column $column,
        public readonly ColumnSet $columns,
        public readonly array $rows,
        public readonly ?QuerySource $query,
        public readonly string $scope,
    ) {}

    /** @return list<mixed> */
    public function values(): array
    {
        return $this->columns->values((string) $this->column->key(), $this->rows);
    }
}
