<?php

namespace Cg\ComponentFramework\Cluster;

use Cg\ComponentFramework\Component\Node;
use Cg\ComponentFramework\Component\Support\NodeCollection;
use Cg\ComponentFramework\Page\Page;
use Closure;
use Illuminate\Support\Str;
use InvalidArgumentException;

class Cluster extends Node
{
    protected string $view = 'cg-cluster::ClusterView';

    protected NodeCollection $pages;

    protected string|Closure $label;

    protected ?string $slug = null;

    protected ?string $activePage = null;

    protected bool $rendersActivePage = false;

    final protected function __construct(string|Closure $label)
    {
        $this->label = $label;
        $this->pages = new NodeCollection($this, Page::class);
    }

    public static function make(string|Closure $label): static
    {
        return new static($label);
    }

    public function pages(iterable $pages): static
    {
        $this->pages = new NodeCollection($this, Page::class, $pages);

        return $this;
    }

    public function push(Page $page): static
    {
        $this->pages->add($page);

        return $this;
    }

    public function slug(?string $slug): static
    {
        $this->slug = $slug;

        return $this;
    }

    public function getLabel(): string
    {
        return (string) $this->evaluate($this->label);
    }

    public function getSlug(): string
    {
        return $this->slug ?? $this->nodeKey ?? Str::slug($this->getLabel());
    }

    public function getPages(): NodeCollection
    {
        return $this->pages;
    }

    /** Select one page and opt in to rendering it below the cluster navigation. */
    public function activePage(?string $key, bool $render = true): static
    {
        $this->activePage = $key;
        $this->rendersActivePage = $render;

        return $this;
    }

    public function renderActivePage(bool $condition = true): static
    {
        $this->rendersActivePage = $condition;

        return $this;
    }

    public function page(string $key): ?Page
    {
        foreach ($this->pages as $page) {
            if ($page->key() === $key || $page->getSlug() === $key) {
                return $page;
            }
        }

        return null;
    }

    protected function viewData(): array
    {
        $pages = $this->getPages()->all();
        $activePage = $this->resolveActivePage($pages);

        return [
            'label' => $this->getLabel(),
            // Resolve lazy pages once so navigation and active-page rendering share
            // the exact same instances during a render.
            'pages' => new NodeCollection($this, Page::class, $pages),
            'activePage' => $activePage,
            'rendersActivePage' => $this->rendersActivePage,
        ];
    }

    /** @param list<Page> $pages */
    private function resolveActivePage(array $pages): ?Page
    {
        if ($this->activePage !== null) {
            foreach ($pages as $page) {
                if (($page->key() === $this->activePage || $page->getSlug() === $this->activePage)
                    && $page->isVisible()) {
                    return $page;
                }
            }

            throw new InvalidArgumentException(
                "Cluster [{$this->getSlug()}] 找不到可見 Page [{$this->activePage}]。"
            );
        }

        foreach ($pages as $page) {
            if ($page->isVisible()) {
                return $page;
            }
        }

        return null;
    }
}
