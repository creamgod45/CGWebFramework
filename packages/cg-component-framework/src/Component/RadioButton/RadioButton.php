<?php

namespace Cg\ComponentFramework\Component\RadioButton;

use Cg\ComponentFramework\Component\Field\Field;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;

class RadioButton extends Field
{
    protected string $view = 'cg-component::RadioButton.RadioButtonView';

    protected string|int|float|bool $value;

    protected bool|Closure $checked = false;

    final protected function __construct(string $name, string|int|float|bool $value, string|Htmlable|Closure|null $label = null)
    {
        parent::__construct($name, $label);
        $this->value = $value;
    }

    public static function make(
        string $name,
        string|int|float|bool $value,
        string|Htmlable|Closure|null $label = null,
    ): static {
        return new static($name, $value, $label);
    }

    public function checked(bool|Closure $condition = true): static
    {
        $this->checked = $condition;

        return $this;
    }

    public function getId(): string
    {
        if ($this->fieldId !== null) {
            return $this->fieldId;
        }

        $suffix = Str::slug((string) $this->value) ?: substr(sha1((string) $this->value), 0, 8);

        return parent::getId().'-'.$suffix;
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
            'checked' => $checked,
        ];
    }
}
