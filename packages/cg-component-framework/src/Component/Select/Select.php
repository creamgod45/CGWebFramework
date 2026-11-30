<?php

namespace Cg\ComponentFramework\Component\Select;

use Cg\ComponentFramework\Component\Field\Field;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

/** @phpstan-consistent-constructor */
class Select extends Field
{
    protected string $view = 'cg-component::Select.SelectView';

    protected iterable|Closure $options = [];

    protected mixed $selected = null;

    protected string|Closure|null $placeholder = null;

    protected bool|Closure $multiple = false;

    public static function make(string $name, string|Htmlable|Closure|null $label = null): static
    {
        return new static($name, $label);
    }

    public function options(iterable|Closure $options): static
    {
        $this->options = $options;

        return $this;
    }

    public function selected(mixed $value): static
    {
        $this->selected = $value;

        return $this;
    }

    public function placeholder(string|Closure|null $placeholder): static
    {
        $this->placeholder = $placeholder;

        return $this;
    }

    public function multiple(bool|Closure $condition = true): static
    {
        $this->multiple = $condition;

        return $this;
    }

    protected function defaultLiveEvent(): string
    {
        return 'change';
    }

    protected function viewData(): array
    {
        $options = $this->evaluate($this->options);

        if (! is_iterable($options)) {
            throw new InvalidArgumentException('Select options 必須是 iterable。');
        }

        $multiple = (bool) $this->evaluate($this->multiple);
        $selected = $this->oldValue($this->evaluate($this->selected));
        $selected = $multiple ? (array) $selected : [$selected];

        return $this->fieldViewData() + [
            'options' => $this->normalizeOptions($options),
            'selectedValues' => array_map(static fn (mixed $value): string => (string) $value, $selected),
            'placeholder' => $this->evaluate($this->placeholder),
            'multiple' => $multiple,
            'htmlName' => $multiple && ! str_ends_with($this->name, '[]') ? $this->name.'[]' : $this->name,
        ];
    }

    /** @return array<int, array{value?: string, label: string, options?: array}> */
    private function normalizeOptions(iterable $options): array
    {
        $normalized = [];

        foreach ($options as $value => $label) {
            if (is_iterable($label)) {
                $group = [];
                foreach ($label as $nestedValue => $nestedLabel) {
                    if (! is_scalar($nestedLabel) && ! $nestedLabel instanceof \Stringable) {
                        throw new InvalidArgumentException('Select option label 必須可轉為字串。');
                    }
                    $group[] = ['value' => (string) $nestedValue, 'label' => (string) $nestedLabel];
                }
                $normalized[] = ['label' => (string) $value, 'options' => $group];

                continue;
            }

            if (! is_scalar($label) && ! $label instanceof \Stringable) {
                throw new InvalidArgumentException('Select option label 必須可轉為字串。');
            }

            $normalized[] = ['value' => (string) $value, 'label' => (string) $label];
        }

        return $normalized;
    }
}
