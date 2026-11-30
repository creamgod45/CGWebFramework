<?php

namespace Cg\ComponentFramework\Component\Checkbox;

use Cg\ComponentFramework\Component\Field\Field;
use Closure;
use Illuminate\Contracts\Support\Htmlable;

/** @phpstan-consistent-constructor */
class Checkbox extends Field
{
    protected string $view = 'cg-component::Checkbox.CheckboxView';

    protected string|int|float|bool $value = '1';

    protected string|int|float|bool|null $uncheckedValue = '0';

    protected bool|Closure $checked = false;

    public static function make(string $name, string|Htmlable|Closure|null $label = null): static
    {
        return new static($name, $label);
    }

    public function value(string|int|float|bool $value): static
    {
        $this->value = $value;

        return $this;
    }

    public function uncheckedValue(string|int|float|bool|null $value): static
    {
        $this->uncheckedValue = $value;

        return $this;
    }

    public function checked(bool|Closure $condition = true): static
    {
        $this->checked = $condition;

        return $this;
    }

    protected function defaultLiveEvent(): string
    {
        return 'change';
    }

    protected function viewData(): array
    {
        $checked = (bool) $this->evaluate($this->checked);

        if (session()->hasOldInput($this->name)) {
            $checked = (string) session()->getOldInput($this->name) === (string) $this->value;
        }

        return $this->fieldViewData() + [
            'value' => $this->value,
            'uncheckedValue' => $this->uncheckedValue,
            'checked' => $checked,
        ];
    }
}
