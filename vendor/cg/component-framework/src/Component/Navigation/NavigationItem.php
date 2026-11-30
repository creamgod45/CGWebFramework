<?php

namespace Cg\ComponentFramework\Component\Navigation;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Icon\Icon;
use Cg\ComponentFramework\Component\Support\NodeCollection;
use Cg\ComponentFramework\Component\Support\SafeUrl;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

class NavigationItem extends Component
{
    protected string $view = 'cg-component::Navigation.NavigationItemView';

    protected string|Htmlable|Closure $label;

    protected string|Closure|null $url = null;

    protected string|Closure|null $description = null;

    protected string|Htmlable|Closure|null $badge = null;

    protected ?Icon $icon = null;

    protected NodeCollection $children;

    protected bool|Closure $current = false;

    protected bool|Closure $disabled = false;

    protected bool|Closure $expanded = false;

    final protected function __construct(string $key, string|Htmlable|Closure $label)
    {
        if (! preg_match('/^[A-Za-z][A-Za-z0-9_.-]*$/', $key)) {
            throw new InvalidArgumentException("NavigationItem key 不合法 [{$key}]。");
        }

        $this->nodeKey = $key;
        $this->label = $label;
        $this->children = new NodeCollection($this, self::class);
    }

    public static function make(string $key, string|Htmlable|Closure $label): static
    {
        return new static($key, $label);
    }

    public function url(string|Closure|null $url): static
    {
        $this->url = $url;

        return $this;
    }

    public function description(string|Closure|null $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function badge(string|Htmlable|Closure|null $badge): static
    {
        $this->badge = $badge;

        return $this;
    }

    public function icon(string|Icon|null $icon): static
    {
        $this->icon = is_string($icon) ? Icon::make($icon)->size('sm') : $icon;

        return $this;
    }

    public function children(iterable $children): static
    {
        $this->children = new NodeCollection($this, self::class, $children);

        return $this;
    }

    public function push(NavigationItem $child): static
    {
        $this->children->add($child);

        return $this;
    }

    public function current(bool|Closure $condition = true): static
    {
        $this->current = $condition;

        return $this;
    }

    public function disabled(bool|Closure $condition = true): static
    {
        $this->disabled = $condition;

        return $this;
    }

    public function expanded(bool|Closure $condition = true): static
    {
        $this->expanded = $condition;

        return $this;
    }

    public function getChildren(): NodeCollection
    {
        return $this->children;
    }

    /** @return array{label: string|Htmlable, url: ?string, description: ?string, badge: string|Htmlable|null, icon: ?Icon, current: bool, disabled: bool, expanded: bool} */
    public function resolve(): array
    {
        $label = $this->evaluate($this->label);
        $url = $this->evaluate($this->url);
        $description = $this->evaluate($this->description);
        $badge = $this->evaluate($this->badge);

        if (! is_string($label) && ! $label instanceof Htmlable) {
            throw new InvalidArgumentException("NavigationItem [{$this->nodeKey}] label 必須是字串或 Htmlable。");
        }

        if ($url !== null && (! is_string($url) || ! SafeUrl::link($url))) {
            throw new InvalidArgumentException("NavigationItem [{$this->nodeKey}] URL 不安全。");
        }

        if ($description !== null && ! is_string($description)) {
            throw new InvalidArgumentException("NavigationItem [{$this->nodeKey}] description 必須是字串或 null。");
        }

        if ($badge !== null && ! is_string($badge) && ! $badge instanceof Htmlable) {
            throw new InvalidArgumentException("NavigationItem [{$this->nodeKey}] badge 必須是字串、Htmlable 或 null。");
        }

        return [
            'label' => $label,
            'url' => $url,
            'description' => $description,
            'badge' => $badge,
            'icon' => $this->icon,
            'current' => (bool) $this->evaluate($this->current),
            'disabled' => (bool) $this->evaluate($this->disabled),
            'expanded' => (bool) $this->evaluate($this->expanded),
        ];
    }

    protected function viewData(): array
    {
        return $this->resolve() + ['children' => $this->children];
    }
}
