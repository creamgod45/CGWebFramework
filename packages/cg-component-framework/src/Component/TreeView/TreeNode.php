<?php

namespace Cg\ComponentFramework\Component\TreeView;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Icon\Icon;
use Cg\ComponentFramework\Component\Support\NodeCollection;
use Cg\ComponentFramework\Component\Support\SafeUrl;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

class TreeNode extends Component
{
    protected string $view = 'cg-component::TreeView.TreeNodeView';

    protected string|Htmlable|Closure $label;

    protected string|Closure|null $description = null;

    protected ?Icon $icon = null;

    protected string|Closure|null $url = null;

    protected NodeCollection $children;

    protected bool|Closure $expanded = false;

    protected bool|Closure $selected = false;

    protected bool|Closure $disabled = false;

    final protected function __construct(string $key, string|Htmlable|Closure $label)
    {
        if (! preg_match('/^[A-Za-z][A-Za-z0-9_.-]*$/', $key)) {
            throw new InvalidArgumentException("TreeNode key 不合法 [{$key}]。");
        }

        $this->nodeKey = $key;
        $this->label = $label;
        $this->children = new NodeCollection($this, self::class);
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

    public function description(string|Closure|null $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function icon(string|Icon|null $icon): static
    {
        $this->icon = is_string($icon) ? Icon::make($icon)->size('sm') : $icon;

        return $this;
    }

    public function url(string|Closure|null $url): static
    {
        $this->url = $url;

        return $this;
    }

    public function children(iterable $children): static
    {
        $this->children = new NodeCollection($this, self::class, $children);

        return $this;
    }

    public function push(TreeNode $child): static
    {
        $this->children->add($child);

        return $this;
    }

    public function expanded(bool|Closure $condition = true): static
    {
        $this->expanded = $condition;

        return $this;
    }

    public function selected(bool|Closure $condition = true): static
    {
        $this->selected = $condition;

        return $this;
    }

    public function disabled(bool|Closure $condition = true): static
    {
        $this->disabled = $condition;

        return $this;
    }

    public function getLabel(): string|Htmlable
    {
        return $this->evaluate($this->label);
    }

    public function getDescription(): ?string
    {
        $description = $this->evaluate($this->description);

        return $description === null ? null : (string) $description;
    }

    public function getIcon(): ?Icon
    {
        return $this->icon;
    }

    public function getUrl(): ?string
    {
        $url = $this->evaluate($this->url);

        if ($url !== null && (! is_string($url) || ! SafeUrl::link($url))) {
            throw new InvalidArgumentException("TreeNode [{$this->nodeKey}] URL 不安全。");
        }

        return $url;
    }

    public function getChildren(): NodeCollection
    {
        return $this->children;
    }

    public function isExpanded(): bool
    {
        return (bool) $this->evaluate($this->expanded);
    }

    public function isSelected(): bool
    {
        return (bool) $this->evaluate($this->selected);
    }

    public function isDisabled(): bool
    {
        return (bool) $this->evaluate($this->disabled);
    }

    protected function viewData(): array
    {
        return [
            'label' => $this->getLabel(),
            'description' => $this->getDescription(),
            'icon' => $this->getIcon(),
            'url' => $this->getUrl(),
            'children' => $this->getChildren(),
            'expanded' => $this->isExpanded(),
            'selected' => $this->isSelected(),
            'disabled' => $this->isDisabled(),
        ];
    }
}
