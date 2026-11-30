<?php

namespace Cg\ComponentFramework\Component\Toggle;

use Cg\ComponentFramework\Component\Checkbox\Checkbox;
use InvalidArgumentException;

class Toggle extends Checkbox
{
    public const COLORS = ['primary', 'success', 'warning', 'danger'];

    public const SIZES = ['sm', 'md', 'lg'];

    protected string $view = 'cg-component::Toggle.ToggleView';

    protected string $color = 'primary';

    protected string $size = 'md';

    protected bool $inline = false;

    public function color(string $color): static
    {
        if (! in_array($color, self::COLORS, true)) {
            throw new InvalidArgumentException('Toggle color 只接受 primary、success、warning 或 danger。');
        }

        $this->color = $color;

        return $this;
    }

    public function size(string $size): static
    {
        if (! in_array($size, self::SIZES, true)) {
            throw new InvalidArgumentException('Toggle size 只接受 sm、md 或 lg。');
        }

        $this->size = $size;

        return $this;
    }

    public function inline(bool $condition = true): static
    {
        $this->inline = $condition;

        return $this;
    }

    protected function viewData(): array
    {
        return parent::viewData() + [
            'color' => $this->color,
            'size' => $this->size,
            'inline' => $this->inline,
        ];
    }
}
