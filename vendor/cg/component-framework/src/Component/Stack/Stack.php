<?php

namespace Cg\ComponentFramework\Component\Stack;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Contracts\RequiresMultipart;
use Cg\ComponentFramework\Component\Support\NodeCollection;
use InvalidArgumentException;

class Stack extends Component implements RequiresMultipart
{
    public const DIRECTIONS = ['row', 'column'];

    public const GAPS = ['none', 'xs', 'sm', 'md', 'lg', 'xl'];

    public const ALIGNS = ['start', 'center', 'end', 'stretch', 'baseline'];

    public const JUSTIFIES = ['start', 'center', 'end', 'between', 'around', 'evenly'];

    protected string $view = 'cg-component::Stack.StackView';

    protected NodeCollection $components;

    protected string $direction = 'column';

    protected string $gap = 'md';

    protected string $align = 'stretch';

    protected string $justify = 'start';

    protected bool $wrap = false;

    /** @var array<int, Component>|null */
    protected ?array $resolvedForRender = null;

    final protected function __construct(iterable $components = [])
    {
        $this->components = new NodeCollection($this, Component::class, $components);
    }

    public static function make(iterable $components = []): static
    {
        return new static($components);
    }

    public function components(iterable $components): static
    {
        $this->components = new NodeCollection($this, Component::class, $components);
        $this->resolvedForRender = null;

        return $this;
    }

    public function push(Component $component): static
    {
        $this->components->add($component);
        $this->resolvedForRender = null;

        return $this;
    }

    public function direction(string $direction): static
    {
        $this->direction = $this->accept($direction, self::DIRECTIONS, 'direction');

        return $this;
    }

    public function gap(string $gap): static
    {
        $this->gap = $this->accept($gap, self::GAPS, 'gap');

        return $this;
    }

    public function align(string $align): static
    {
        $this->align = $this->accept($align, self::ALIGNS, 'align');

        return $this;
    }

    public function justify(string $justify): static
    {
        $this->justify = $this->accept($justify, self::JUSTIFIES, 'justify');

        return $this;
    }

    public function wrap(bool $condition = true): static
    {
        $this->wrap = $condition;

        return $this;
    }

    public function getComponents(): NodeCollection
    {
        return $this->components;
    }

    public function requiresMultipart(): bool
    {
        $this->resolvedForRender = $this->components->all();

        return collect($this->resolvedForRender)->contains(
            static fn (Component $component): bool => $component instanceof RequiresMultipart
                && $component->requiresMultipart(),
        );
    }

    protected function viewData(): array
    {
        $components = $this->resolvedForRender ?? $this->components->all();
        $this->resolvedForRender = null;

        return [
            'components' => new NodeCollection($this, Component::class, $components),
            'direction' => $this->direction,
            'gap' => $this->gap,
            'align' => $this->align,
            'justify' => $this->justify,
            'wrap' => $this->wrap,
        ];
    }

    /** @param array<int, string> $allowed */
    private function accept(string $value, array $allowed, string $property): string
    {
        if (! in_array($value, $allowed, true)) {
            throw new InvalidArgumentException(
                "Stack {$property} 不支援 [{$value}]；可用：".implode(', ', $allowed).'。'
            );
        }

        return $value;
    }
}
