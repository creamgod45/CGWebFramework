<?php

namespace Cg\ComponentFramework\Component\ProgressBar;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Concerns\HasProgressValue;
use Closure;
use InvalidArgumentException;

/** @phpstan-consistent-constructor */
class ProgressBar extends Component
{
    use HasProgressValue;

    public const COLORS = ['primary', 'success', 'warning', 'danger', 'info'];

    public const SIZES = ['sm', 'md', 'lg'];

    protected string $view = 'cg-component::ProgressBar.ProgressBarView';

    protected string $color = 'primary';

    protected string $size = 'md';

    protected bool $showLabel = false;

    public static function make(string|Closure $label = '處理進度'): static
    {
        return (new static)->label($label);
    }

    public function color(string $color): static
    {
        if (! in_array($color, self::COLORS, true)) {
            throw new InvalidArgumentException('ProgressBar color 不受支援。');
        }

        $this->color = $color;

        return $this;
    }

    public function size(string $size): static
    {
        if (! in_array($size, self::SIZES, true)) {
            throw new InvalidArgumentException('ProgressBar size 只接受 sm、md 或 lg。');
        }

        $this->size = $size;

        return $this;
    }

    public function showLabel(bool $condition = true): static
    {
        $this->showLabel = $condition;

        return $this;
    }

    protected function viewData(): array
    {
        return $this->progressViewData() + [
            'color' => $this->color,
            'size' => $this->size,
            'showLabel' => $this->showLabel,
        ];
    }
}
