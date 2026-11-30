<?php

namespace Cg\ComponentFramework\Component\Concerns;

use Closure;
use InvalidArgumentException;

trait HasProgressValue
{
    protected string|Closure $progressLabel = '處理進度';

    protected int|float|Closure|null $progressValue = null;

    protected float $progressMin = 0;

    protected float $progressMax = 100;

    protected bool|Closure $showProgressValue = false;

    protected string $progressPrefix = '';

    protected string $progressSuffix = '';

    public function label(string|Closure $label): static
    {
        $this->progressLabel = $label;

        return $this;
    }

    public function value(int|float|Closure|null $value): static
    {
        $this->progressValue = $value;

        return $this;
    }

    public function range(int|float $min, int|float $max): static
    {
        $this->assertFiniteProgressNumber($min, 'min');
        $this->assertFiniteProgressNumber($max, 'max');

        if ($min >= $max) {
            throw new InvalidArgumentException('Progress min 必須小於 max。');
        }

        $this->progressMin = (float) $min;
        $this->progressMax = (float) $max;

        return $this;
    }

    public function showValue(bool|Closure $condition = true): static
    {
        $this->showProgressValue = $condition;

        return $this;
    }

    public function unit(string $suffix, string $prefix = ''): static
    {
        $this->progressSuffix = $suffix;
        $this->progressPrefix = $prefix;

        return $this;
    }

    /** @return array{label: string, value: ?string, min: string, max: string, percent: ?float, displayValue: ?string, showValue: bool, indeterminate: bool} */
    protected function progressViewData(): array
    {
        $label = $this->evaluate($this->progressLabel);

        if (! is_string($label) || trim($label) === '') {
            throw new InvalidArgumentException('Progress accessible label 必須是非空字串。');
        }

        $rawValue = $this->evaluate($this->progressValue);
        $value = null;
        $percent = null;
        $displayValue = null;

        if ($rawValue !== null) {
            if (! is_numeric($rawValue) || ! is_finite((float) $rawValue)) {
                throw new InvalidArgumentException('Progress value 必須是有限數字或 null。');
            }

            $numeric = (float) $rawValue;

            if ($numeric < $this->progressMin || $numeric > $this->progressMax) {
                throw new InvalidArgumentException('Progress value 必須介於 min 與 max 之間。');
            }

            $value = $this->progressNumber($numeric);
            $percent = ($numeric - $this->progressMin) / ($this->progressMax - $this->progressMin) * 100;
            $displayValue = $this->progressPrefix !== '' || $this->progressSuffix !== ''
                ? $this->progressPrefix.$value.$this->progressSuffix
                : $this->progressNumber($percent).'%';
        }

        return [
            'label' => $label,
            'value' => $value,
            'min' => $this->progressNumber($this->progressMin),
            'max' => $this->progressNumber($this->progressMax),
            'percent' => $percent,
            'displayValue' => $displayValue,
            'showValue' => (bool) $this->evaluate($this->showProgressValue),
            'indeterminate' => $value === null,
        ];
    }

    private function assertFiniteProgressNumber(int|float $value, string $property): void
    {
        if (! is_finite((float) $value)) {
            throw new InvalidArgumentException("Progress {$property} 必須是有限數字。");
        }
    }

    private function progressNumber(float $value): string
    {
        return rtrim(rtrim(sprintf('%.10F', $value), '0'), '.');
    }
}
