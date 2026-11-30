<?php

namespace Cg\ComponentFramework\Component\ProgressIndicator;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Concerns\HasProgressValue;
use Closure;
use InvalidArgumentException;

/** @phpstan-consistent-constructor */
class ProgressIndicator extends Component
{
    use HasProgressValue;

    public const COLORS = ['primary', 'success', 'warning', 'danger', 'info'];

    public const SIZES = ['sm', 'md', 'lg', 'xl'];

    protected string $view = 'cg-component::ProgressIndicator.ProgressIndicatorView';

    protected string $color = 'primary';

    protected string $size = 'md';

    public static function make(string|Closure $label = '處理進度'): static
    {
        return (new static)->label($label);
    }

    public function color(string $color): static
    {
        if (! in_array($color, self::COLORS, true)) {
            throw new InvalidArgumentException('ProgressIndicator color 不受支援。');
        }

        $this->color = $color;

        return $this;
    }

    public function size(string $size): static
    {
        if (! in_array($size, self::SIZES, true)) {
            throw new InvalidArgumentException('ProgressIndicator size 只接受 sm、md、lg 或 xl。');
        }

        $this->size = $size;

        return $this;
    }

    protected function viewData(): array
    {
        $data = $this->progressViewData();

        return $data + [
            'color' => $this->color,
            'size' => $this->size,
            'dashOffset' => $data['percent'] === null ? null : 100 - $data['percent'],
        ];
    }
}
