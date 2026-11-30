<?php

namespace Cg\ComponentFramework\Component\Header;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Support\NodeCollection;
use Cg\ComponentFramework\Component\Support\SafeUrl;
use Cg\ComponentFramework\Schema\Actions;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

class Header extends Component
{
    public const VARIANTS = ['default', 'transparent', 'dark'];

    protected string $view = 'cg-component::Header.HeaderView';

    protected string|Htmlable|Closure|null $brand = null;

    protected string|Closure|null $brandUrl = null;

    protected NodeCollection $content;

    protected Actions $actions;

    protected string $variant = 'default';

    protected bool $sticky = false;

    protected bool $bordered = true;

    protected bool $compact = false;

    final protected function __construct(string|Htmlable|Closure|null $brand = null)
    {
        $this->brand = $brand;
        $this->content = new NodeCollection($this, Component::class);
        $this->actions = Actions::make();
    }

    public static function make(string|Htmlable|Closure|null $brand = null): static
    {
        return new static($brand);
    }

    public function brand(string|Htmlable|Closure|null $brand, string|Closure|null $url = null): static
    {
        $this->brand = $brand;
        $this->brandUrl = $url;

        return $this;
    }

    public function content(iterable $components): static
    {
        $this->content = new NodeCollection($this, Component::class, $components);

        return $this;
    }

    public function push(Component $component): static
    {
        $this->content->add($component);

        return $this;
    }

    public function actions(Actions|iterable $actions): static
    {
        $this->actions = $actions instanceof Actions ? $actions : Actions::make($actions);

        return $this;
    }

    public function variant(string $variant): static
    {
        if (! in_array($variant, self::VARIANTS, true)) {
            throw new InvalidArgumentException('Header variant 不受支援。');
        }

        $this->variant = $variant;

        return $this;
    }

    public function sticky(bool $condition = true): static
    {
        $this->sticky = $condition;

        return $this;
    }

    public function bordered(bool $condition = true): static
    {
        $this->bordered = $condition;

        return $this;
    }

    public function compact(bool $condition = true): static
    {
        $this->compact = $condition;

        return $this;
    }

    protected function viewData(): array
    {
        $brand = $this->evaluate($this->brand);
        $brandUrl = $this->evaluate($this->brandUrl);

        if ($brand !== null && ! is_string($brand) && ! $brand instanceof Htmlable) {
            throw new InvalidArgumentException('Header brand 必須是字串、Htmlable 或 null。');
        }

        if (is_string($brand) && trim($brand) === '') {
            throw new InvalidArgumentException('Header brand 不可為空字串。');
        }

        if ($brandUrl !== null && (! is_string($brandUrl) || ! SafeUrl::link($brandUrl))) {
            throw new InvalidArgumentException('Header brand URL 不安全。');
        }

        if ($brandUrl !== null && $brand === null) {
            throw new InvalidArgumentException('Header brand URL 需要 brand。');
        }

        $content = $this->content->all();
        $actionComponents = $this->actions->getComponents()->all();
        $actions = clone $this->actions;
        $actions->components($actionComponents);

        return [
            'brand' => $brand,
            'brandUrl' => $brandUrl,
            'content' => new NodeCollection($this, Component::class, $content),
            'hasContent' => $content !== [],
            'actions' => $actions,
            'hasActions' => $actionComponents !== [],
            'variant' => $this->variant,
            'sticky' => $this->sticky,
            'bordered' => $this->bordered,
            'compact' => $this->compact,
        ];
    }
}
