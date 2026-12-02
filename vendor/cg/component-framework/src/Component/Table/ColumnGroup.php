<?php

namespace Cg\ComponentFramework\Component\Table;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Support\NodeCollection;
use Cg\ComponentFramework\Component\Table\Contracts\TableColumnNode;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

/**
 * 跨欄標題：把相鄰欄位收在同一個上層標題下，輸出兩列 thead 與 scope="colgroup"。
 *
 * ColumnGroup::make('金額', [
 *     Column::make('price', '單價'),
 *     Column::make('qty', '數量'),
 *     Column::make('subtotal', '小計')->formula('=price * qty'),
 * ])->key('amount')
 *
 * 拖曳排序欄位時，群組內的欄位只能在群組內移動，群組本身則與其他頂層欄位一起排序。
 */
class ColumnGroup extends Component implements TableColumnNode
{
    protected string $view = 'cg-component::Table.ColumnGroupView';

    protected string|Htmlable|Closure $label;

    protected NodeCollection $columns;

    protected string $align = 'center';

    final protected function __construct(string|Htmlable|Closure $label, iterable $columns = [])
    {
        $this->label = $label;
        $this->columns = new NodeCollection($this, Column::class, $columns);
        $this->nodeKey = 'group-'.substr(hash('xxh128', is_string($label) ? $label : spl_object_id($this).''), 0, 8);
    }

    public static function make(string|Htmlable|Closure $label, iterable $columns = []): static
    {
        return new static($label, $columns);
    }

    public function columns(iterable $columns): static
    {
        $this->columns = new NodeCollection($this, Column::class, $columns);

        return $this;
    }

    public function label(string|Htmlable|Closure $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function getLabel(): string|Htmlable
    {
        $label = $this->evaluate($this->label);

        return $label instanceof Htmlable ? $label : (string) $label;
    }

    public function align(string $align): static
    {
        if (! in_array($align, Column::ALIGNS, true)) {
            throw new InvalidArgumentException('ColumnGroup align 只接受 start、center 或 end。');
        }

        $this->align = $align;

        return $this;
    }

    public function getAlign(): string
    {
        return $this->align;
    }

    public function leafColumns(): array
    {
        return array_values(array_filter(
            $this->columns->all(),
            static fn (Column $column): bool => $column->isVisible(),
        ));
    }

    public function __clone()
    {
        $this->columns = new NodeCollection($this, Column::class, array_map(
            static fn (Column $column): Column => clone $column,
            $this->columns->all(),
        ));
    }

    protected function viewData(): array
    {
        return ['label' => $this->getLabel(), 'align' => $this->align, 'key' => $this->nodeKey];
    }
}
