<?php

namespace Cg\ComponentFramework\Component\TextInput;

use Cg\ComponentFramework\Component\Field\Field;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

/** @phpstan-consistent-constructor */
class TextInput extends Field
{
    public const TYPES = [
        'text', 'email', 'password', 'url', 'tel', 'search', 'number',
        'date', 'time', 'datetime-local', 'month', 'week', 'color', 'range',
    ];

    protected string $view = 'cg-component::TextInput.TextInputView';

    protected string $inputType = 'text';

    protected mixed $value = null;

    protected string|Closure|null $placeholder = null;

    protected ?string $autocomplete = null;

    protected string|int|float|null $min = null;

    protected string|int|float|null $max = null;

    protected string|int|float|null $step = null;

    protected ?int $minLength = null;

    protected ?int $maxLength = null;

    protected ?string $inputMode = null;

    public static function make(string $name, string|Htmlable|Closure|null $label = null): static
    {
        return new static($name, $label);
    }

    public function type(string $type): static
    {
        if (! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException('TextInput type 不受支援。');
        }

        $this->inputType = $type;

        return $this;
    }

    public function value(mixed $value): static
    {
        $this->value = $value;

        return $this;
    }

    public function placeholder(string|Closure|null $placeholder): static
    {
        $this->placeholder = $placeholder;

        return $this;
    }

    public function autocomplete(?string $autocomplete): static
    {
        $this->autocomplete = $autocomplete;

        return $this;
    }

    public function min(string|int|float|null $value): static
    {
        $this->min = $value;

        return $this;
    }

    public function max(string|int|float|null $value): static
    {
        $this->max = $value;

        return $this;
    }

    public function step(string|int|float|null $value): static
    {
        $this->step = $value;

        return $this;
    }

    public function minLength(?int $length): static
    {
        $this->assertLength($length);
        $this->minLength = $length;

        return $this;
    }

    public function maxLength(?int $length): static
    {
        $this->assertLength($length);
        $this->maxLength = $length;

        return $this;
    }

    public function inputMode(?string $mode): static
    {
        $this->inputMode = $mode;

        return $this;
    }

    protected function viewData(): array
    {
        $default = $this->evaluate($this->value);

        return $this->fieldViewData() + [
            'inputType' => $this->inputType,
            'value' => $this->inputType === 'password' ? $default : $this->oldValue($default),
            'placeholder' => $this->evaluate($this->placeholder),
            'autocomplete' => $this->autocomplete,
            'min' => $this->min,
            'max' => $this->max,
            'step' => $this->step,
            'minLength' => $this->minLength,
            'maxLength' => $this->maxLength,
            'inputMode' => $this->inputMode,
        ];
    }

    private function assertLength(?int $length): void
    {
        if ($length !== null && $length < 0) {
            throw new InvalidArgumentException('TextInput 長度限制不可小於 0。');
        }
    }
}
