<?php

namespace Cg\ComponentFramework\Component\Badge;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Icon\Icon;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

class Badge extends Component
{
    public const COLORS = ['neutral', 'primary', 'success', 'warning', 'danger', 'info'];

    public const SIZES = ['sm', 'md', 'lg'];

    protected string $view = 'cg-component::Badge.BadgeView';

    protected string|Htmlable|Closure $label;

    protected string $color = 'neutral';

    protected string $size = 'md';

    protected ?Icon $icon = null;

    protected bool $rounded = true;

    final protected function __construct(string|Htmlable|Closure $label)
    {
        $this->label = $label;
    }

    public static function make(string|Htmlable|Closure $label): static
    {
        return new static($label);
    }

    public function color(string $color): static
    {
        if (! in_array($color, self::COLORS, true)) {
            throw new InvalidArgumentException('Badge color 可用：'.implode(', ', self::COLORS).'。');
        }

        $this->color = $color;

        return $this;
    }

    public function size(string $size): static
    {
        if (! in_array($size, self::SIZES, true)) {
            throw new InvalidArgumentException('Badge size 可用：'.implode(', ', self::SIZES).'。');
        }

        $this->size = $size;

        return $this;
    }

    public function icon(string|Icon|null $icon): static
    {
        $this->icon = is_string($icon) ? Icon::make($icon)->size('sm') : $icon;

        return $this;
    }

    public function rounded(bool $condition = true): static
    {
        $this->rounded = $condition;

        return $this;
    }

    protected function viewData(): array
    {
        return [
            'label' => $this->evaluate($this->label),
            'color' => $this->color,
            'size' => $this->size,
            'icon' => $this->icon,
            'rounded' => $this->rounded,
        ];
    }
}
