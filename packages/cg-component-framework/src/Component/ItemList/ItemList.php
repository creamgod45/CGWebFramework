<?php

namespace Cg\ComponentFramework\Component\ItemList;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Support\NodeCollection;
use InvalidArgumentException;

class ItemList extends Component
{
    public const SPACINGS = ['none', 'sm', 'md', 'lg'];

    protected string $view = 'cg-component::ItemList.ItemListView';

    protected NodeCollection $items;

    protected bool $ordered = false;

    protected int $start = 1;

    protected string $spacing = 'md';

    protected bool $divided = false;

    protected ?string $label = null;

    final protected function __construct(iterable $items = [])
    {
        $this->items = new NodeCollection($this, ListItem::class, $items);
    }

    public static function make(iterable $items = []): static
    {
        return new static($items);
    }

    public function items(iterable $items): static
    {
        $this->items = new NodeCollection($this, ListItem::class, $items);

        return $this;
    }

    public function push(ListItem $item): static
    {
        $this->items->add($item);

        return $this;
    }

    public function ordered(bool $condition = true, int $start = 1): static
    {
        if ($start < 1) {
            throw new InvalidArgumentException('ItemList start 必須是正整數。');
        }

        $this->ordered = $condition;
        $this->start = $start;

        return $this;
    }

    public function spacing(string $spacing): static
    {
        if (! in_array($spacing, self::SPACINGS, true)) {
            throw new InvalidArgumentException('ItemList spacing 不受支援。');
        }

        $this->spacing = $spacing;

        return $this;
    }

    public function divided(bool $condition = true): static
    {
        $this->divided = $condition;

        return $this;
    }

    public function label(?string $label): static
    {
        if ($label !== null && trim($label) === '') {
            throw new InvalidArgumentException('ItemList accessible label 不可為空。');
        }

        $this->label = $label;

        return $this;
    }

    protected function viewData(): array
    {
        $items = array_map(static fn (ListItem $item): array => $item->resolve() + [
            'component' => $item,
            'key' => $item->key(),
        ], $this->items->all());

        if ($items === []) {
            throw new InvalidArgumentException('ItemList 至少需要一個 ListItem。');
        }

        if (count(array_filter($items, static fn (array $item): bool => $item['current'])) > 1) {
            throw new InvalidArgumentException('ItemList 只能有一個 current ListItem。');
        }

        if (collect($items)->contains(static fn (array $item): bool => $item['current'] && $item['disabled'])) {
            throw new InvalidArgumentException('ItemList current ListItem 不可為 disabled。');
        }

        return [
            'items' => $items,
            'ordered' => $this->ordered,
            'start' => $this->start,
            'spacing' => $this->spacing,
            'divided' => $this->divided,
            'label' => $this->label,
        ];
    }
}
