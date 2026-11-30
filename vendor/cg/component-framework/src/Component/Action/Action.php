<?php

namespace Cg\ComponentFramework\Component\Action;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Concerns\HasActionInteraction;
use Cg\ComponentFramework\Component\Contracts\ActionComponent;
use Cg\ComponentFramework\Component\Icon\Icon;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

/** @phpstan-consistent-constructor */
abstract class Action extends Component implements ActionComponent
{
    use HasActionInteraction;

    public const COLORS = ['neutral', 'primary', 'success', 'warning', 'danger', 'info'];

    public const SIZES = ['sm', 'md', 'lg'];

    public const VARIANTS = ['solid', 'outline', 'ghost'];

    protected string|Htmlable|Closure $label;

    protected string $color = 'primary';

    protected string $size = 'md';

    protected string $variant = 'solid';

    protected string|Icon|Closure|null $icon = null;

    protected string $iconPosition = 'before';

    protected bool|Closure $disabled = false;

    protected bool $iconOnly = false;

    protected ?string $accessibleLabel = null;

    protected function __construct(string|Htmlable|Closure $label)
    {
        $this->label = $label;
    }

    public static function make(string|Htmlable|Closure $label): static
    {
        return new static($label);
    }

    public function color(string $color): static
    {
        $this->color = $this->accept($color, self::COLORS, 'color');

        return $this;
    }

    public function size(string $size): static
    {
        $this->size = $this->accept($size, self::SIZES, 'size');

        return $this;
    }

    public function variant(string $variant): static
    {
        $this->variant = $this->accept($variant, self::VARIANTS, 'variant');

        return $this;
    }

    public function icon(string|Icon|Closure|null $icon, string $position = 'before'): static
    {
        if (! in_array($position, ['before', 'after'], true)) {
            throw new InvalidArgumentException('Action icon position 只接受 before 或 after。');
        }

        $this->icon = $icon;
        $this->iconPosition = $position;

        return $this;
    }

    public function iconOnly(?string $accessibleLabel = null): static
    {
        $this->iconOnly = true;
        $this->accessibleLabel = $accessibleLabel;

        return $this;
    }

    public function disabled(bool|Closure $condition = true): static
    {
        $this->disabled = $condition;

        return $this;
    }

    protected function actionViewData(): array
    {
        $label = $this->evaluate($this->label);
        $icon = $this->evaluate($this->icon);

        if (is_string($icon)) {
            $icon = Icon::make($icon)->size('sm');
        }

        if ($icon !== null && ! $icon instanceof Icon) {
            throw new InvalidArgumentException('Action icon Closure 必須回傳 Icon、名稱或 null。');
        }

        if ($this->iconOnly && $icon === null) {
            throw new InvalidArgumentException('iconOnly Action 必須設定 icon。');
        }

        $accessibleLabel = $this->accessibleLabel;

        if ($this->iconOnly && blank($accessibleLabel) && is_string($label)) {
            $accessibleLabel = $label;
        }

        if ($this->iconOnly && blank($accessibleLabel)) {
            throw new InvalidArgumentException('iconOnly Action 需要純文字 accessible label。');
        }

        return [
            'label' => $label,
            'color' => $this->color,
            'size' => $this->size,
            'variant' => $this->variant,
            'icon' => $icon,
            'iconPosition' => $this->iconPosition,
            'disabled' => (bool) $this->evaluate($this->disabled),
            'iconOnly' => $this->iconOnly,
            'accessibleLabel' => $accessibleLabel,
        ];
    }

    /** @param array<int, string> $allowed */
    private function accept(string $value, array $allowed, string $property): string
    {
        if (! in_array($value, $allowed, true)) {
            throw new InvalidArgumentException(
                "Action {$property} 不支援 [{$value}]；可用：".implode(', ', $allowed).'。'
            );
        }

        return $value;
    }
}
