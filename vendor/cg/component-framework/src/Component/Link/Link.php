<?php

namespace Cg\ComponentFramework\Component\Link;

use Cg\ComponentFramework\Component\Action\Action;
use Cg\ComponentFramework\Component\Support\SafeUrl;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

class Link extends Action
{
    public const TARGETS = ['_self', '_blank', '_parent', '_top'];

    protected string $view = 'cg-component::Link.LinkView';

    protected string|Closure $url;

    protected string $target = '_self';

    /** @var array<int, string> */
    protected array $rel = [];

    protected bool|string $download = false;

    final protected function __construct(string|Htmlable|Closure $label, string|Closure $url = '#')
    {
        parent::__construct($label);
        $this->url = $url;
    }

    public static function make(string|Htmlable|Closure $label, string|Closure $url = '#'): static
    {
        return new static($label, $url);
    }

    public function target(string $target): static
    {
        if (! in_array($target, self::TARGETS, true)) {
            throw new InvalidArgumentException('Link target 不合法。');
        }

        $this->target = $target;

        return $this;
    }

    public function newTab(bool $condition = true): static
    {
        $this->target = $condition ? '_blank' : '_self';

        return $this;
    }

    public function rel(string|array $relations): static
    {
        $relations = is_string($relations) ? preg_split('/\s+/', trim($relations)) : $relations;

        foreach ($relations ?: [] as $relation) {
            if (! preg_match('/^[a-z][a-z0-9-]*$/', $relation)) {
                throw new InvalidArgumentException("Link rel token 不合法 [{$relation}]。");
            }

            $this->rel[] = $relation;
        }

        $this->rel = array_values(array_unique($this->rel));

        return $this;
    }

    public function download(bool|string $download = true): static
    {
        $this->download = $download;

        return $this;
    }

    protected function viewData(): array
    {
        $url = (string) $this->evaluate($this->url);

        if (! SafeUrl::link($url)) {
            throw new InvalidArgumentException('Link url 只接受安全的相對、http、https、mailto 或 tel 網址。');
        }

        $rel = $this->rel;

        if ($this->target === '_blank') {
            $rel = array_values(array_unique(array_merge($rel, ['noopener', 'noreferrer'])));
        }

        return $this->actionViewData() + [
            'url' => $url,
            'target' => $this->target,
            'rel' => implode(' ', $rel),
            'download' => $this->download,
        ];
    }
}
