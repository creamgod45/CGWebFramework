<?php

namespace Cg\ComponentFramework\Component\Table\Contracts;

use Cg\ComponentFramework\Component\Contracts\RenderableNode;
use Cg\ComponentFramework\Component\Table\Column;

/** Table::columns() 接受的節點：單一 Column 或 ColumnGroup。 */
interface TableColumnNode extends RenderableNode
{
    public function isVisible(): bool;

    /** @return list<Column> 依宣告順序的葉節點欄位（不含 hidden()） */
    public function leafColumns(): array;
}
