<?php

namespace App\Component\Catalog;

use InvalidArgumentException;
use LogicException;

final class ComponentCatalog
{
    /** @var array<string, ComponentDefinition> */
    private array $definitions = [];

    public function register(ComponentDefinition $definition, bool $replace = false): self
    {
        $this->definitions = $this->withDefinition($this->definitions, $definition, $replace);

        return $this;
    }

    /**
     * @param  iterable<string, ComponentDefinition|array<string, mixed>>  $definitions
     */
    public function registerMany(iterable $definitions, bool $replace = false): self
    {
        $next = $this->definitions;

        foreach ($definitions as $id => $definition) {
            if ($definition instanceof ComponentDefinition) {
                $resolved = $definition;
            } else {
                if (! is_string($id) || ! is_array($definition)) {
                    throw new InvalidArgumentException(
                        'Component catalog 設定必須使用 id => definition array。'
                    );
                }

                $resolved = ComponentDefinition::fromArray($id, $definition);
            }

            $next = $this->withDefinition($next, $resolved, $replace);
        }

        $this->definitions = $next;

        return $this;
    }

    public function has(string $id): bool
    {
        return isset($this->definitions[$id]);
    }

    public function find(string $id): ?ComponentDefinition
    {
        return $this->definitions[$id] ?? null;
    }

    public function get(string $id): ComponentDefinition
    {
        return $this->find($id)
            ?? throw new InvalidArgumentException("Component catalog 找不到 [{$id}]。");
    }

    /** @return list<ComponentDefinition> */
    public function all(ComponentCategory|string|null $category = null): array
    {
        $resolvedCategory = $category === null ? null : ComponentCategory::resolve($category);
        $definitions = array_values(array_filter(
            $this->definitions,
            static fn (ComponentDefinition $definition): bool => $resolvedCategory === null
                || $definition->category() === $resolvedCategory,
        ));

        usort($definitions, static function (ComponentDefinition $left, ComponentDefinition $right): int {
            $category = array_search($left->category(), ComponentCategory::cases(), true)
                <=> array_search($right->category(), ComponentCategory::cases(), true);

            return $category !== 0 ? $category : $left->id() <=> $right->id();
        });

        return $definitions;
    }

    /** @return array<string, list<ComponentDefinition>> */
    public function grouped(): array
    {
        $groups = [];

        foreach ($this->all() as $definition) {
            $groups[$definition->category()->value][] = $definition;
        }

        return $groups;
    }

    /** @return list<ComponentDefinition> */
    public function search(string $query): array
    {
        $query = mb_strtolower(trim($query));

        if ($query === '') {
            return $this->all();
        }

        return array_values(array_filter(
            $this->all(),
            static function (ComponentDefinition $definition) use ($query): bool {
                $haystack = mb_strtolower(implode(' ', [
                    $definition->id(),
                    $definition->label(),
                    $definition->description(),
                    $definition->componentClass(),
                    ...$definition->tags(),
                ]));

                return str_contains($haystack, $query);
            },
        ));
    }

    public function count(): int
    {
        return count($this->definitions);
    }

    /**
     * @param  array<string, ComponentDefinition>  $definitions
     * @return array<string, ComponentDefinition>
     */
    private function withDefinition(
        array $definitions,
        ComponentDefinition $definition,
        bool $replace,
    ): array {
        $existing = $definitions[$definition->id()] ?? null;

        if ($existing !== null && ! $replace) {
            throw new LogicException("Component id [{$definition->id()}] 已註冊。");
        }

        foreach ($definitions as $id => $candidate) {
            if ($id !== $definition->id()
                && $candidate->componentClass() === $definition->componentClass()) {
                throw new LogicException(
                    "Component class [{$definition->componentClass()}] 已由 [{$id}] 註冊。"
                );
            }
        }

        $definitions[$definition->id()] = $definition;

        return $definitions;
    }
}
