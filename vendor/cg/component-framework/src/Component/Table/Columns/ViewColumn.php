<?php

namespace Cg\ComponentFramework\Component\Table\Columns;

use Cg\ComponentFramework\Component\Table\Column;
use Closure;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;

/**
 * 檢視型：以自訂 Blade view 渲染每一格。
 *
 * ViewColumn::make('status', '狀態')->cellView('orders.cells.status', fn ($record) => ['late' => $record->isLate()])
 *
 * view 會收到 $state、$record、$rowKey、$column 與額外資料；Blade 的 {{ }} 仍會 escape。
 */
class ViewColumn extends Column
{
    protected ?string $cellView = null;

    /** @var array<string, mixed>|Closure */
    protected array|Closure $cellViewData = [];

    /** @param array<string, mixed>|Closure(mixed $record, mixed $state): array<string, mixed> $data */
    public function cellView(string $view, array|Closure $data = []): static
    {
        $this->cellView = $view;
        $this->cellViewData = $data;

        return $this;
    }

    protected function formatCellState(mixed $state, mixed $record, int|string $rowKey, int $rowIndex): mixed
    {
        if ($this->cellView === null) {
            throw new InvalidArgumentException("ViewColumn [{$this->nodeKey}] 需要 cellView()。");
        }

        $data = $this->cellViewData instanceof Closure ? ($this->cellViewData)($record, $state) : $this->cellViewData;

        return new HtmlString(view($this->cellView, array_merge($data, [
            'state' => $state,
            'record' => $record,
            'rowKey' => $rowKey,
            'column' => $this,
        ]))->render());
    }
}
