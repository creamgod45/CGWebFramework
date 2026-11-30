<?php

namespace Cg\ComponentFramework\Component\Spinner;

use Cg\ComponentFramework\Component\Component;
use InvalidArgumentException;

/** @phpstan-consistent-constructor */
class Spinner extends Component
{
    public const COLORS = ['current', 'primary', 'success', 'warning', 'danger', 'info'];

    public const SIZES = ['xs', 'sm', 'md', 'lg', 'xl'];

    protected string $view = 'cg-component::Spinner.SpinnerView';

    protected string $label = '載入中';

    protected string $color = 'current';

    protected string $size = 'md';

    protected bool $decorative = false;

    public static function make(string $label = '載入中'): static
    {
        return (new static)->label($label);
    }

    public function label(string $label): static
    {
        if (trim($label) === '') {
            throw new InvalidArgumentException('Spinner accessible label 不可為空。');
        }

        $this->label = $label;

        return $this;
    }

    public function color(string $color): static
    {
        if (! in_array($color, self::COLORS, true)) {
            throw new InvalidArgumentException('Spinner color 不受支援。');
        }

        $this->color = $color;

        return $this;
    }

    public function size(string $size): static
    {
        if (! in_array($size, self::SIZES, true)) {
            throw new InvalidArgumentException('Spinner size 不受支援。');
        }

        $this->size = $size;

        return $this;
    }

    public function decorative(bool $condition = true): static
    {
        $this->decorative = $condition;

        return $this;
    }

    protected function viewData(): array
    {
        return [
            'label' => $this->label,
            'color' => $this->color,
            'size' => $this->size,
            'decorative' => $this->decorative,
        ];
    }
}
