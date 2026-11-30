<?php

namespace Cg\ComponentFramework\Component\Catalog;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Contracts\ActionComponent;
use Cg\ComponentFramework\Component\Contracts\FieldComponent;
use InvalidArgumentException;

final class ComponentDefinition
{
    /** @var list<string> */
    private array $tags;

    /**
     * @param  iterable<array-key, mixed>  $tags
     */
    public function __construct(
        private readonly string $id,
        private readonly string $componentClass,
        private readonly string $label,
        private readonly ComponentCategory $category,
        private readonly string $description = '',
        iterable $tags = [],
        private readonly string $package = 'cg/framework',
        private readonly string $since = '0.1.0',
    ) {
        if (! preg_match('/^[a-z][a-z0-9]*(?:[.-][a-z0-9]+)*$/', $id)) {
            throw new InvalidArgumentException("Component id 不合法 [{$id}]。");
        }

        if (! is_a($componentClass, Component::class, true)) {
            throw new InvalidArgumentException(
                'Component class 必須繼承 '.Component::class."，收到 [{$componentClass}]。"
            );
        }

        if (trim($label) === '') {
            throw new InvalidArgumentException('Component label 不可為空。');
        }

        if (trim($package) === '' || trim($since) === '') {
            throw new InvalidArgumentException('Component package 與 since 不可為空。');
        }

        $this->tags = $this->normalizeTags($tags);
    }

    /** @param array<string, mixed> $definition */
    public static function fromArray(string $id, array $definition): self
    {
        foreach (['class', 'label', 'category'] as $required) {
            if (! isset($definition[$required]) || ! is_string($definition[$required])) {
                throw new InvalidArgumentException("Component [{$id}] 缺少字串欄位 {$required}。");
            }
        }

        $tags = $definition['tags'] ?? [];
        if (! is_iterable($tags)) {
            throw new InvalidArgumentException("Component [{$id}] tags 必須是 iterable。");
        }

        return new self(
            id: $id,
            componentClass: $definition['class'],
            label: $definition['label'],
            category: ComponentCategory::resolve($definition['category']),
            description: (string) ($definition['description'] ?? ''),
            tags: $tags,
            package: (string) ($definition['package'] ?? 'app'),
            since: (string) ($definition['since'] ?? '0.1.0'),
        );
    }

    public function id(): string
    {
        return $this->id;
    }

    /** @return class-string<Component> */
    public function componentClass(): string
    {
        return $this->componentClass;
    }

    public function label(): string
    {
        return $this->label;
    }

    public function category(): ComponentCategory
    {
        return $this->category;
    }

    public function description(): string
    {
        return $this->description;
    }

    /** @return list<string> */
    public function tags(): array
    {
        return $this->tags;
    }

    public function package(): string
    {
        return $this->package;
    }

    public function since(): string
    {
        return $this->since;
    }

    public function isAction(): bool
    {
        return is_a($this->componentClass, ActionComponent::class, true);
    }

    public function isField(): bool
    {
        return is_a($this->componentClass, FieldComponent::class, true);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'class' => $this->componentClass,
            'label' => $this->label,
            'category' => $this->category->value,
            'description' => $this->description,
            'tags' => $this->tags,
            'package' => $this->package,
            'since' => $this->since,
            'isAction' => $this->isAction(),
            'isField' => $this->isField(),
        ];
    }

    /** @param iterable<array-key, mixed> $tags
     * @return list<string>
     */
    private function normalizeTags(iterable $tags): array
    {
        $normalized = [];

        foreach ($tags as $tag) {
            if (! is_string($tag) || trim($tag) === '') {
                throw new InvalidArgumentException("Component [{$this->id}] tag 必須是非空字串。");
            }

            $normalized[] = mb_strtolower(trim($tag));
        }

        return array_values(array_unique($normalized));
    }
}
