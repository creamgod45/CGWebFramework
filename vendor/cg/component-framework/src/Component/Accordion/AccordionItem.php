<?php

namespace Cg\ComponentFramework\Component\Accordion;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Icon\Icon;
use Cg\ComponentFramework\Component\Support\NodeCollection;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

class AccordionItem extends Component
{
    protected string $view = 'cg-component::Accordion.AccordionItemView';

    protected string|Htmlable|Closure $label;

    protected ?Icon $icon = null;

    protected NodeCollection $content;

    protected bool|Closure $open = false;

    final protected function __construct(string $key, string|Htmlable|Closure $label)
    {
        if (! preg_match('/^[A-Za-z][A-Za-z0-9_.-]*$/', $key)) {
            throw new InvalidArgumentException("AccordionItem key 不合法 [{$key}]。");
        }

        $this->nodeKey = $key;
        $this->label = $label;
        $this->content = new NodeCollection($this);
    }

    public static function make(string $key, string|Htmlable|Closure $label): static
    {
        return new static($key, $label);
    }

    public function label(string|Htmlable|Closure $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function icon(string|Icon|null $icon): static
    {
        $this->icon = is_string($icon) ? Icon::make($icon)->size('sm') : $icon;

        return $this;
    }

    public function content(mixed $content): static
    {
        $this->content = new NodeCollection(
            $this,
            items: is_iterable($content) ? $content : [$content],
        );

        return $this;
    }

    public function open(bool|Closure $condition = true): static
    {
        $this->open = $condition;

        return $this;
    }

    public function getLabel(): string|Htmlable
    {
        return $this->evaluate($this->label);
    }

    public function getIcon(): ?Icon
    {
        return $this->icon;
    }

    public function getContent(): NodeCollection
    {
        return $this->content;
    }

    public function isOpen(): bool
    {
        return (bool) $this->evaluate($this->open);
    }

    protected function viewData(): array
    {
        return [
            'label' => $this->getLabel(),
            'icon' => $this->getIcon(),
            'content' => $this->getContent(),
            'open' => $this->isOpen(),
            'domId' => 'cg-accordion-item-'.substr(hash('xxh128', (string) $this->nodeKey), 0, 12),
        ];
    }
}
