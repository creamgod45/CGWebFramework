<?php

namespace Cg\ComponentFramework\Component\Footer;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Support\NodeCollection;
use Cg\ComponentFramework\Schema\Actions;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

class Footer extends Component
{
    public const VARIANTS = ['default', 'muted', 'dark'];

    protected string $view = 'cg-component::Footer.FooterView';

    protected NodeCollection $columns;

    protected Actions $actions;

    protected string|Htmlable|Closure|null $copyright = null;

    protected string $variant = 'default';

    protected bool $bordered = true;

    final protected function __construct(string|Htmlable|Closure|null $copyright = null)
    {
        $this->copyright = $copyright;
        $this->columns = new NodeCollection($this, Component::class);
        $this->actions = Actions::make();
    }

    public static function make(string|Htmlable|Closure|null $copyright = null): static
    {
        return new static($copyright);
    }

    public function columns(iterable $components): static
    {
        $this->columns = new NodeCollection($this, Component::class, $components);

        return $this;
    }

    public function push(Component $component): static
    {
        $this->columns->add($component);

        return $this;
    }

    public function actions(Actions|iterable $actions): static
    {
        $this->actions = $actions instanceof Actions ? $actions : Actions::make($actions);

        return $this;
    }

    public function copyright(string|Htmlable|Closure|null $copyright): static
    {
        $this->copyright = $copyright;

        return $this;
    }

    public function variant(string $variant): static
    {
        if (! in_array($variant, self::VARIANTS, true)) {
            throw new InvalidArgumentException('Footer variant 不受支援。');
        }

        $this->variant = $variant;

        return $this;
    }

    public function bordered(bool $condition = true): static
    {
        $this->bordered = $condition;

        return $this;
    }

    protected function viewData(): array
    {
        $copyright = $this->evaluate($this->copyright);

        if ($copyright !== null && ! is_string($copyright) && ! $copyright instanceof Htmlable) {
            throw new InvalidArgumentException('Footer copyright 必須是字串、Htmlable 或 null。');
        }

        if (is_string($copyright) && trim($copyright) === '') {
            throw new InvalidArgumentException('Footer copyright 不可為空字串。');
        }

        $columns = $this->columns->all();
        $actionComponents = $this->actions->getComponents()->all();
        $actions = clone $this->actions;
        $actions->components($actionComponents);

        return [
            'columns' => new NodeCollection($this, Component::class, $columns),
            'hasColumns' => $columns !== [],
            'actions' => $actions,
            'hasActions' => $actionComponents !== [],
            'copyright' => $copyright,
            'variant' => $this->variant,
            'bordered' => $this->bordered,
        ];
    }
}
