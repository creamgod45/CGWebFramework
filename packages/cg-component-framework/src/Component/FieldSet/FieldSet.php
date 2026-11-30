<?php

namespace Cg\ComponentFramework\Component\FieldSet;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Contracts\RequiresMultipart;
use Cg\ComponentFramework\Component\Support\NodeCollection;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;
use InvalidArgumentException;

class FieldSet extends Component implements RequiresMultipart
{
    protected string $view = 'cg-component::FieldSet.FieldSetView';

    protected string|Htmlable|Closure $legend;

    protected string|Htmlable|Closure|null $description = null;

    protected NodeCollection $components;

    protected bool|Closure $disabled = false;

    protected bool $legendHidden = false;

    protected int $columns = 1;

    /** @var array<int, Component>|null */
    protected ?array $resolvedForRender = null;

    final protected function __construct(string|Htmlable|Closure $legend, iterable $components = [])
    {
        $this->legend = $legend;
        $this->components = new NodeCollection($this, Component::class, $components);
    }

    public static function make(string|Htmlable|Closure $legend, iterable $components = []): static
    {
        return new static($legend, $components);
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

    public function description(string|Htmlable|Closure|null $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function disabled(bool|Closure $condition = true): static
    {
        $this->disabled = $condition;

        return $this;
    }

    public function hideLegend(bool $condition = true): static
    {
        $this->legendHidden = $condition;

        return $this;
    }

    public function columns(int $columns): static
    {
        if ($columns < 1 || $columns > 4) {
            throw new InvalidArgumentException('FieldSet columns 必須介於 1 到 4。');
        }

        $this->columns = $columns;

        return $this;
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
        $legend = $this->evaluate($this->legend);
        $description = $this->evaluate($this->description);

        $this->assertContent($legend, 'legend', false);
        $this->assertContent($description, 'description');

        $components = $this->resolvedForRender ?? $this->components->all();
        $this->resolvedForRender = null;

        if ($components === []) {
            throw new InvalidArgumentException('FieldSet 至少需要一個 Component。');
        }

        $domId = 'cg-fieldset-'.Str::lower(substr(hash(
            'xxh128',
            $this->nodeKey ?? 'instance-'.spl_object_id($this),
        ), 0, 12));

        return [
            'legend' => $legend,
            'description' => $description,
            'components' => new NodeCollection($this, Component::class, $components),
            'disabled' => (bool) $this->evaluate($this->disabled),
            'legendHidden' => $this->legendHidden,
            'columns' => $this->columns,
            'descriptionId' => $description === null ? null : $domId.'-description',
        ];
    }

    private function assertContent(mixed $value, string $property, bool $nullable = true): void
    {
        if ($nullable && $value === null) {
            return;
        }

        if (! is_string($value) && ! $value instanceof Htmlable) {
            throw new InvalidArgumentException("FieldSet {$property} 必須是字串或 Htmlable。");
        }

        if (is_string($value) && trim($value) === '') {
            throw new InvalidArgumentException("FieldSet {$property} 不可為空。");
        }
    }
}
