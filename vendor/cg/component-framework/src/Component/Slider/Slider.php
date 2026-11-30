<?php

namespace Cg\ComponentFramework\Component\Slider;

use Cg\ComponentFramework\Component\Field\Field;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

/** @phpstan-consistent-constructor */
class Slider extends Field
{
    protected string $view = 'cg-component::Slider.SliderView';

    protected float $min = 0;

    protected float $max = 100;

    protected float $step = 1;

    protected int|float|Closure|null $value = null;

    protected bool|Closure $showValue = true;

    protected string $prefix = '';

    protected string $suffix = '';

    public static function make(string $name, string|Htmlable|Closure|null $label = null): static
    {
        return new static($name, $label);
    }

    public function range(int|float $min, int|float $max): static
    {
        $this->assertFinite($min, 'min');
        $this->assertFinite($max, 'max');

        if ($min >= $max) {
            throw new InvalidArgumentException('Slider min 必須小於 max。');
        }

        $this->min = (float) $min;
        $this->max = (float) $max;

        return $this;
    }

    public function step(int|float $step): static
    {
        $this->assertFinite($step, 'step');

        if ($step <= 0) {
            throw new InvalidArgumentException('Slider step 必須大於 0。');
        }

        $this->step = (float) $step;

        return $this;
    }

    public function value(int|float|Closure|null $value): static
    {
        $this->value = $value;

        return $this;
    }

    public function showValue(bool|Closure $condition = true): static
    {
        $this->showValue = $condition;

        return $this;
    }

    public function unit(string $suffix, string $prefix = ''): static
    {
        $this->suffix = $suffix;
        $this->prefix = $prefix;

        return $this;
    }

    protected function viewData(): array
    {
        $value = $this->oldValue($this->evaluate($this->value) ?? $this->min);

        if (! is_numeric($value) || ! is_finite((float) $value)) {
            throw new InvalidArgumentException('Slider value 必須是有限數字。');
        }

        $value = (float) $value;

        if ($value < $this->min || $value > $this->max) {
            throw new InvalidArgumentException('Slider value 必須介於 min 與 max 之間。');
        }

        return $this->fieldViewData() + [
            'min' => $this->number($this->min),
            'max' => $this->number($this->max),
            'step' => $this->number($this->step),
            'value' => $this->number($value),
            'showValue' => (bool) $this->evaluate($this->showValue),
            'prefix' => $this->prefix,
            'suffix' => $this->suffix,
            'progress' => ($value - $this->min) / ($this->max - $this->min) * 100,
        ];
    }

    private function assertFinite(int|float $value, string $property): void
    {
        if (! is_finite((float) $value)) {
            throw new InvalidArgumentException("Slider {$property} 必須是有限數字。");
        }
    }

    private function number(float $value): string
    {
        return rtrim(rtrim(sprintf('%.10F', $value), '0'), '.');
    }
}
