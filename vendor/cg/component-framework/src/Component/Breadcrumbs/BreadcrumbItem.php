<?php

namespace Cg\ComponentFramework\Component\Breadcrumbs;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Icon\Icon;
use Cg\ComponentFramework\Component\Support\SafeUrl;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

class BreadcrumbItem extends Component
{
    protected string $view = 'cg-component::Breadcrumbs.BreadcrumbItemView';

    protected string|Htmlable|Closure $label;

    protected string|Closure|null $url = null;

    protected ?Icon $icon = null;

    protected bool|Closure $current = false;

    final protected function __construct(string $key, string|Htmlable|Closure $label)
    {
        if (! preg_match('/^[A-Za-z][A-Za-z0-9_.-]*$/', $key)) {
            throw new InvalidArgumentException("BreadcrumbItem key 不合法 [{$key}]。");
        }

        $this->nodeKey = $key;
        $this->label = $label;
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

    public function icon(string|Icon|null $icon): static
    {
        $this->icon = is_string($icon) ? Icon::make($icon)->size('sm') : $icon;

        return $this;
    }

    public function current(bool|Closure $condition = true): static
    {
        $this->current = $condition;

        return $this;
    }

    /** @return array{label: string|Htmlable, url: ?string, icon: ?Icon, current: bool} */
    public function resolve(): array
    {
        $label = $this->evaluate($this->label);
        $url = $this->evaluate($this->url);

        if (! is_string($label) && ! $label instanceof Htmlable) {
            throw new InvalidArgumentException("BreadcrumbItem [{$this->nodeKey}] label 必須是字串或 Htmlable。");
        }

        if ($url !== null && (! is_string($url) || ! SafeUrl::link($url))) {
            throw new InvalidArgumentException("BreadcrumbItem [{$this->nodeKey}] URL 不安全。");
        }

        return [
            'label' => $label,
            'url' => $url,
            'icon' => $this->icon,
            'current' => (bool) $this->evaluate($this->current),
        ];
    }

    protected function viewData(): array
    {
        return $this->resolve();
    }
}
