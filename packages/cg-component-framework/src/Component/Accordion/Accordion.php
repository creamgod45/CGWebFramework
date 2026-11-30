<?php

namespace Cg\ComponentFramework\Component\Accordion;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Support\NodeCollection;
use Illuminate\Support\Str;
use InvalidArgumentException;

class Accordion extends Component
{
    protected string $view = 'cg-component::Accordion.AccordionView';

    protected NodeCollection $items;

    protected bool $single = false;

    protected ?string $label = null;

    final protected function __construct(iterable $items = [])
    {
        $this->items = new NodeCollection($this, AccordionItem::class, $items);
    }

    public static function make(iterable $items = []): static
    {
        return new static($items);
    }

    public function items(iterable $items): static
    {
        $this->items = new NodeCollection($this, AccordionItem::class, $items);

        return $this;
    }

    public function push(AccordionItem $item): static
    {
        $this->items->add($item);

        return $this;
    }

    public function single(bool $condition = true): static
    {
        $this->single = $condition;

        return $this;
    }

    public function label(?string $label): static
    {
        if ($label !== null && trim($label) === '') {
            throw new InvalidArgumentException('Accordion accessible label 不可為空。');
        }

        $this->label = $label;

        return $this;
    }

    public function getItems(): NodeCollection
    {
        return $this->items;
    }

    protected function viewData(): array
    {
        $seed = $this->nodeKey ?? 'instance-'.spl_object_id($this);
        $hasOpenItem = false;
        $items = [];

        /** @var AccordionItem $item */
        foreach ($this->items->all() as $item) {
            $open = $item->isOpen() && (! $this->single || ! $hasOpenItem);
            $hasOpenItem = $hasOpenItem || $open;
            $items[] = [
                'component' => $item,
                'key' => $item->key(),
                'label' => $item->getLabel(),
                'icon' => $item->getIcon(),
                'content' => $item->getContent(),
                'open' => $open,
            ];
        }

        return [
            'items' => $items,
            'single' => $this->single,
            'label' => $this->label,
            'groupName' => 'cg-accordion-'.Str::lower(substr(hash('xxh128', $seed), 0, 12)),
        ];
    }
}
