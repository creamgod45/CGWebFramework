<?php

namespace Cg\ComponentFramework\Page;

use Cg\ComponentFramework\Component\Node;
use Cg\ComponentFramework\Component\Support\NodeCollection;
use Cg\ComponentFramework\Schema\Schema;
use Closure;
use Illuminate\Support\Str;

class Page extends Node
{
    protected string $view = 'cg-page::PageView';

    protected NodeCollection $schemas;

    protected string|Closure $title;

    protected ?string $slug = null;

    protected ?string $url = null;

    final protected function __construct(string|Closure $title)
    {
        $this->title = $title;
        $this->schemas = new NodeCollection($this, Schema::class);
    }

    public static function make(string|Closure $title): static
    {
        return new static($title);
    }

    public function schemas(iterable $schemas): static
    {
        $this->schemas = new NodeCollection($this, Schema::class, $schemas);

        return $this;
    }

    public function push(Schema $schema): static
    {
        $this->schemas->add($schema);

        return $this;
    }

    public function slug(?string $slug): static
    {
        $this->slug = $slug;

        return $this;
    }

    public function url(?string $url): static
    {
        $this->url = $url;

        return $this;
    }

    public function getTitle(): string
    {
        return (string) $this->evaluate($this->title);
    }

    public function getSlug(): string
    {
        return $this->slug ?? $this->nodeKey ?? Str::slug($this->getTitle());
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }

    public function getSchemas(): NodeCollection
    {
        return $this->schemas;
    }

    protected function viewData(): array
    {
        return [
            'title' => $this->getTitle(),
            'schemas' => $this->getSchemas(),
        ];
    }
}
