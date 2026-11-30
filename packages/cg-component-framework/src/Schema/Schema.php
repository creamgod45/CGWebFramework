<?php

namespace Cg\ComponentFramework\Schema;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Node;
use Cg\ComponentFramework\Component\Support\NodeCollection;

/** @phpstan-consistent-constructor */
class Schema extends Node
{
    protected string $view = 'cg-schema::SchemaView';

    protected NodeCollection $components;

    protected string $schemaType = 'schema';

    protected function __construct(iterable $components = [])
    {
        $this->components = new NodeCollection($this, $this->acceptedComponent(), $components);
    }

    public static function make(iterable $components = []): static
    {
        return new static($components);
    }

    public function components(iterable $components): static
    {
        $this->components = new NodeCollection($this, $this->acceptedComponent(), $components);

        return $this;
    }

    public function push(Component $component): static
    {
        $this->components->add($component);

        return $this;
    }

    public function getComponents(): NodeCollection
    {
        return $this->components;
    }

    public function schemaType(): string
    {
        return $this->schemaType;
    }

    /** @return class-string */
    protected function acceptedComponent(): string
    {
        return Component::class;
    }

    protected function viewData(): array
    {
        return [
            'schemaType' => $this->schemaType(),
            'components' => $this->getComponents(),
        ];
    }
}
