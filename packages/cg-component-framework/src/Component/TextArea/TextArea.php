<?php

namespace Cg\ComponentFramework\Component\TextArea;

use Cg\ComponentFramework\Component\Field\Field;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

/** @phpstan-consistent-constructor */
class TextArea extends Field
{
    protected string $view = 'cg-component::TextArea.TextAreaView';

    protected mixed $value = null;

    protected string|Closure|null $placeholder = null;

    protected int $rows = 4;

    protected ?int $minLength = null;

    protected ?int $maxLength = null;

    public static function make(string $name, string|Htmlable|Closure|null $label = null): static
    {
        return new static($name, $label);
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

    public function rows(int $rows): static
    {
        if ($rows < 1) {
            throw new InvalidArgumentException('TextArea rows 必須是正整數。');
        }

        $this->rows = $rows;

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

    protected function viewData(): array
    {
        return $this->fieldViewData() + [
            'value' => $this->oldValue($this->evaluate($this->value)),
            'placeholder' => $this->evaluate($this->placeholder),
            'rows' => $this->rows,
            'minLength' => $this->minLength,
            'maxLength' => $this->maxLength,
        ];
    }

    private function assertLength(?int $length): void
    {
        if ($length !== null && $length < 0) {
            throw new InvalidArgumentException('TextArea 長度限制不可小於 0。');
        }
    }
}
