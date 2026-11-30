<?php

namespace Cg\ComponentFramework\Component\ItemList;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Icon\Icon;
use Cg\ComponentFramework\Component\Support\SafeUrl;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

class ListItem extends Component
{
    protected string $view = 'cg-component::ItemList.ListItemView';

    protected string|Htmlable|Closure $label;

    protected string|Htmlable|Closure|null $description = null;

    protected string|Htmlable|Closure|null $meta = null;

    protected ?Icon $icon = null;

    protected string|Closure|null $url = null;

    protected bool|Closure $current = false;

    protected bool|Closure $disabled = false;

    final protected function __construct(string $key, string|Htmlable|Closure $label)
    {
        if (! preg_match('/^[A-Za-z][A-Za-z0-9_.-]*$/', $key)) {
            throw new InvalidArgumentException("ListItem key 不合法 [{$key}]。");
        }

        $this->nodeKey = $key;
        $this->label = $label;
    }

    public static function make(string $key, string|Htmlable|Closure $label): static
    {
        return new static($key, $label);
    }

    public function description(string|Htmlable|Closure|null $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function meta(string|Htmlable|Closure|null $meta): static
    {
        $this->meta = $meta;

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

    /** @return array{label: string|Htmlable, description: string|Htmlable|null, meta: string|Htmlable|null, icon: ?Icon, url: ?string, current: bool, disabled: bool} */
    public function resolve(): array
    {
        $label = $this->evaluate($this->label);
        $description = $this->evaluate($this->description);
        $meta = $this->evaluate($this->meta);
        $url = $this->evaluate($this->url);

        $this->assertContent($label, 'label', false);
        $this->assertContent($description, 'description');
        $this->assertContent($meta, 'meta');

        if ($url !== null && (! is_string($url) || ! SafeUrl::link($url))) {
            throw new InvalidArgumentException("ListItem [{$this->nodeKey}] URL 不安全。");
        }

        return [
            'label' => $label,
            'description' => $description,
            'meta' => $meta,
            'icon' => $this->icon,
            'url' => $url,
            'current' => (bool) $this->evaluate($this->current),
            'disabled' => (bool) $this->evaluate($this->disabled),
        ];
    }

    protected function viewData(): array
    {
        return $this->resolve();
    }

    private function assertContent(mixed $value, string $property, bool $nullable = true): void
    {
        if ($nullable && $value === null) {
            return;
        }

        if (! is_string($value) && ! $value instanceof Htmlable) {
            throw new InvalidArgumentException("ListItem [{$this->nodeKey}] {$property} 必須是字串或 Htmlable。");
        }

        if (is_string($value) && trim($value) === '') {
            throw new InvalidArgumentException("ListItem [{$this->nodeKey}] {$property} 不可為空。");
        }
    }
}
