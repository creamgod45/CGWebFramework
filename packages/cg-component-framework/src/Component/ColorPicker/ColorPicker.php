<?php

namespace Cg\ComponentFramework\Component\ColorPicker;

use Cg\ComponentFramework\Component\Field\Field;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

/** @phpstan-consistent-constructor */
class ColorPicker extends Field
{
    protected string $view = 'cg-component::ColorPicker.ColorPickerView';

    protected string|Closure $value = '#000000';

    /** @var array<int, string> */
    protected array $presets = [];

    protected bool|Closure $showText = true;

    protected bool $uppercase = true;

    public static function make(string $name, string|Htmlable|Closure|null $label = null): static
    {
        return new static($name, $label);
    }

    public function value(string|Closure $value): static
    {
        $this->value = $value;

        return $this;
    }

    public function presets(array $colors): static
    {
        $this->presets = array_values(array_unique(array_map(
            fn (mixed $color): string => $this->normalize($color, 'preset'),
            $colors,
        )));

        return $this;
    }

    public function showText(bool|Closure $condition = true): static
    {
        $this->showText = $condition;

        return $this;
    }

    public function uppercase(bool $condition = true): static
    {
        $this->uppercase = $condition;

        return $this;
    }

    protected function viewData(): array
    {
        $value = $this->normalize($this->oldValue($this->evaluate($this->value)), 'value');
        $value = $this->uppercase ? strtoupper($value) : strtolower($value);
        $presets = array_values(array_unique(array_map(
            fn (string $preset): string => $this->uppercase ? strtoupper($preset) : strtolower($preset),
            $this->presets,
        )));

        return $this->fieldViewData() + [
            'value' => $value,
            'presets' => $presets,
            'showText' => (bool) $this->evaluate($this->showText),
            'uppercase' => $this->uppercase,
            'stateBinding' => $this->getAttribute('data-state-bind'),
            'linkerBinding' => $this->getAttribute('data-linker-bind'),
        ];
    }

    private function normalize(mixed $color, string $property): string
    {
        if (! is_string($color)) {
            throw new InvalidArgumentException("ColorPicker {$property} 必須是 HEX 色碼字串。");
        }

        $color = trim($color);

        if (preg_match('/^#([0-9A-Fa-f]{3})$/', $color, $matches)) {
            $hex = $matches[1];

            return '#'.$hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        if (! preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
            throw new InvalidArgumentException("ColorPicker {$property} 必須是 #RGB 或 #RRGGBB。");
        }

        return $color;
    }
}
