<?php

namespace Cg\ComponentFramework\Component\DatePicker;

use Cg\ComponentFramework\Component\Field\Field;
use Closure;
use DateTimeImmutable;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

/** @phpstan-consistent-constructor */
class DatePicker extends Field
{
    public const DISPLAY_FORMATS = ['Y-m-d', 'Y/m/d', 'd/m/Y', 'm/d/Y'];

    protected string $view = 'cg-component::DatePicker.DatePickerView';

    protected string|Closure|null $value = null;

    protected ?string $min = null;

    protected ?string $max = null;

    protected string|Closure|null $placeholder = '選擇日期';

    protected string $displayFormat = 'Y-m-d';

    protected int $weekStartsOn = 1;

    protected bool|Closure $clearable = true;

    public static function make(string $name, string|Htmlable|Closure|null $label = null): static
    {
        return new static($name, $label);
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

    public function placeholder(string|Closure|null $placeholder): static
    {
        $this->placeholder = $placeholder;

        return $this;
    }

    public function displayFormat(string $format): static
    {
        if (! in_array($format, self::DISPLAY_FORMATS, true)) {
            throw new InvalidArgumentException('DatePicker displayFormat 不受支援。');
        }

        $this->displayFormat = $format;

        return $this;
    }

    public function weekStartsOn(int $day): static
    {
        if (! in_array($day, [0, 1], true)) {
            throw new InvalidArgumentException('DatePicker weekStartsOn 只接受 0（日）或 1（一）。');
        }

        $this->weekStartsOn = $day;

        return $this;
    }

    public function clearable(bool|Closure $condition = true): static
    {
        $this->clearable = $condition;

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
        $placeholder = $this->evaluate($this->placeholder);

        foreach (['value' => $value, 'min' => $this->min, 'max' => $this->max] as $property => $candidate) {
            if ($candidate !== null && (! is_string($candidate) || ! $this->isDate($candidate))) {
                throw new InvalidArgumentException("DatePicker {$property} 必須是有效的 Y-m-d 日期。");
            }
        }

        if ($placeholder !== null && ! is_string($placeholder)) {
            throw new InvalidArgumentException('DatePicker placeholder 必須是字串或 null。');
        }

        if ($this->min !== null && $this->max !== null && $this->min > $this->max) {
            throw new InvalidArgumentException('DatePicker min 不可晚於 max。');
        }

        if (is_string($value) && (($this->min !== null && $value < $this->min) || ($this->max !== null && $value > $this->max))) {
            throw new InvalidArgumentException('DatePicker value 必須介於 min 與 max 之間。');
        }

        $initial = $value ?? now()->format('Y-m-d');

        return $this->fieldViewData() + [
            'value' => $value,
            'min' => $this->min,
            'max' => $this->max,
            'placeholder' => $placeholder,
            'displayValue' => $value === null ? null : (new DateTimeImmutable($value))->format($this->displayFormat),
            'displayFormat' => $this->displayFormat,
            'weekStartsOn' => $this->weekStartsOn,
            'clearable' => (bool) $this->evaluate($this->clearable),
            'initialMonth' => substr($initial, 0, 7),
        ];
    }

    private function isDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }
}
