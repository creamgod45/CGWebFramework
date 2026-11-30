<?php

namespace Cg\ComponentFramework\Component\Button;

use Cg\ComponentFramework\Component\Action\Action;
use InvalidArgumentException;

class Button extends Action
{
    public const TYPES = ['button', 'submit', 'reset'];

    protected string $view = 'cg-component::Button.ButtonView';

    protected string $buttonType = 'button';

    protected ?string $name = null;

    protected string|int|float|bool|null $value = null;

    public function type(string $type): static
    {
        if (! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException('Button type 只接受 button、submit 或 reset。');
        }

        $this->buttonType = $type;

        return $this;
    }

    public function name(?string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function value(string|int|float|bool|null $value): static
    {
        $this->value = $value;

        return $this;
    }

    protected function viewData(): array
    {
        return $this->actionViewData() + [
            'buttonType' => $this->buttonType,
            'name' => $this->name,
            'value' => $this->value,
        ];
    }
}
