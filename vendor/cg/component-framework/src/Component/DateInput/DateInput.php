<?php

namespace Cg\ComponentFramework\Component\DateInput;

use Cg\ComponentFramework\Component\Field\Field;
use Closure;
use DateTimeImmutable;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

/** @phpstan-consistent-constructor */
class DateInput extends Field
{
    public const MODES = ['date', 'datetime-local', 'time', 'month', 'week'];

    protected string $view = 'cg-component::DateInput.DateInputView';

    protected string $mode = 'date';

    protected string|Closure|null $value = null;

    protected ?string $min = null;

    protected ?string $max = null;

    protected int|float|string|null $step = null;

    protected ?string $autocomplete = null;

    public static function make(string $name, string|Htmlable|Closure|null $label = null): static
    {
        return new static($name, $label);
    }

    public function mode(string $mode): static
    {
        if (! in_array($mode, self::MODES, true)) {
            throw new InvalidArgumentException('DateInput mode 不受支援。');
        }

        $this->mode = $mode;

        return $this;
    }

    public function value(string|Closure|null $value): static
    {
        $this->value = $value;

        return $this;
    }

    public function min(?string $value): static
    {
        $this->min = $value;

        return $this;
    }

    public function max(?string $value): static
    {
        $this->max = $value;

        return $this;
    }

    public function step(int|float|string|null $step): static
    {
        if ($step !== null && $step !== 'any' && (! is_numeric($step) || ! is_finite((float) $step) || (float) $step <= 0)) {
            throw new InvalidArgumentException('DateInput step 必須是正數、any 或 null。');
        }

        $this->step = $step;

        return $this;
    }

    public function autocomplete(?string $autocomplete): static
    {
        $this->autocomplete = $autocomplete;

        return $this;
    }

    protected function defaultLiveEvent(): string
    {
        return 'change';
    }

    protected function viewData(): array
    {
        $value = $this->oldValue($this->evaluate($this->value));
        $value = $value === '' ? null : $value;

        foreach (['value' => $value, 'min' => $this->min, 'max' => $this->max] as $property => $candidate) {
            if ($candidate !== null && (! is_string($candidate) || ! $this->isValidValue($candidate))) {
                throw new InvalidArgumentException("DateInput {$property} 不符合 {$this->mode} 格式。");
            }
        }

        if ($this->min !== null && $this->max !== null && $this->min > $this->max) {
            throw new InvalidArgumentException('DateInput min 不可晚於 max。');
        }

        if (is_string($value) && (($this->min !== null && $value < $this->min) || ($this->max !== null && $value > $this->max))) {
            throw new InvalidArgumentException('DateInput value 必須介於 min 與 max 之間。');
        }

        return $this->fieldViewData() + [
            'mode' => $this->mode,
            'value' => $value,
            'min' => $this->min,
            'max' => $this->max,
            'step' => $this->step,
            'autocomplete' => $this->autocomplete,
        ];
    }

    private function isValidValue(string $value): bool
    {
        $formats = match ($this->mode) {
            'date' => ['Y-m-d'],
            'datetime-local' => ['Y-m-d\TH:i', 'Y-m-d\TH:i:s'],
            'time' => ['H:i', 'H:i:s'],
            'month' => ['Y-m'],
            'week' => [],
            default => throw new InvalidArgumentException('DateInput mode 不受支援。'),
        };

        if ($this->mode === 'week') {
            if (! preg_match('/^(\d{4})-W(\d{2})$/', $value, $matches)) {
                return false;
            }

            $week = (int) $matches[2];
            $date = (new DateTimeImmutable)->setISODate((int) $matches[1], $week);

            return $week >= 1 && $week <= 53 && $date->format('o-\WW') === $value;
        }

        foreach ($formats as $format) {
            $date = DateTimeImmutable::createFromFormat('!'.$format, $value);

            if ($date !== false && $date->format($format) === $value) {
                return true;
            }
        }

        return false;
    }
}
