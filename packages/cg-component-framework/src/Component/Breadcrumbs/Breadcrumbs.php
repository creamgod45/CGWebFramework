<?php

namespace Cg\ComponentFramework\Component\Breadcrumbs;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Support\NodeCollection;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

class Breadcrumbs extends Component
{
    protected string $view = 'cg-component::Breadcrumbs.BreadcrumbsView';

    protected NodeCollection $items;

    protected string $label = '麵包屑導覽';

    protected string|Htmlable $separator = '/';

    final protected function __construct(iterable $items = [])
    {
        $this->items = new NodeCollection($this, BreadcrumbItem::class, $items);
    }

    public static function make(iterable $items = []): static
    {
        return new static($items);
    }

    public function items(iterable $items): static
    {
        $this->items = new NodeCollection($this, BreadcrumbItem::class, $items);

        return $this;
    }

    public function push(BreadcrumbItem $item): static
    {
        $this->items->add($item);

        return $this;
    }

    public function label(string $label): static
    {
        if (trim($label) === '') {
            throw new InvalidArgumentException('Breadcrumbs accessible label 不可為空。');
        }

        $this->label = $label;

        return $this;
    }

    public function separator(string|Htmlable $separator): static
    {
        $this->separator = $separator;

        return $this;
    }

    protected function viewData(): array
    {
        $components = $this->items->all();

        if ($components === []) {
            throw new InvalidArgumentException('Breadcrumbs 至少需要一個 BreadcrumbItem。');
        }

        $items = [];
        $explicitCurrent = [];

        foreach ($components as $index => $component) {
            $item = $component->resolve();
            $item['component'] = $component;
            $items[] = $item;

            if ($item['current']) {
                $explicitCurrent[] = $index;
            }
        }

        if (count($explicitCurrent) > 1) {
            throw new InvalidArgumentException('Breadcrumbs 只能有一個 current item。');
        }

        $last = array_key_last($items);

        if ($explicitCurrent !== [] && $explicitCurrent[0] !== $last) {
            throw new InvalidArgumentException('Breadcrumbs current item 必須是最後一項。');
        }

        $items[$last]['current'] = true;

        return [
            'items' => $items,
            'label' => $this->label,
            'separator' => $this->separator,
        ];
    }
}
