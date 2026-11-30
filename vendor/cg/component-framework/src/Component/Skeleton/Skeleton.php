<?php

namespace Cg\ComponentFramework\Component\Skeleton;

use Cg\ComponentFramework\Component\Component;
use InvalidArgumentException;

/** @phpstan-consistent-constructor */
class Skeleton extends Component
{
    public const SHAPES = ['text', 'rectangle', 'circle'];

    public const ANIMATIONS = ['pulse', 'wave', 'none'];

    protected string $view = 'cg-component::Skeleton.SkeletonView';

    protected string $label = '載入中';

    protected string $shape = 'text';

    protected string $animation = 'pulse';

    protected string $width = '100%';

    protected string $height = '1rem';

    protected int $lines = 1;

    protected bool $decorative = false;

    public static function make(string $label = '載入中'): static
    {
        return (new static)->label($label);
    }

    public function label(string $label): static
    {
        if (trim($label) === '') {
            throw new InvalidArgumentException('Skeleton accessible label 不可為空。');
        }

        $this->label = $label;

        return $this;
    }

    public function shape(string $shape): static
    {
        if (! in_array($shape, self::SHAPES, true)) {
            throw new InvalidArgumentException('Skeleton shape 只接受 text、rectangle 或 circle。');
        }

        $this->shape = $shape;

        return $this;
    }

    public function animation(string $animation): static
    {
        if (! in_array($animation, self::ANIMATIONS, true)) {
            throw new InvalidArgumentException('Skeleton animation 只接受 pulse、wave 或 none。');
        }

        $this->animation = $animation;

        return $this;
    }

    public function dimensions(string|int|float $width, string|int|float|null $height = null): static
    {
        $this->width = $this->cssLength($width, 'width');
        $this->height = $this->cssLength($height ?? ($this->shape === 'circle' ? $width : $this->height), 'height');

        return $this;
    }

    public function lines(int $lines): static
    {
        if ($lines < 1 || $lines > 20) {
            throw new InvalidArgumentException('Skeleton lines 必須介於 1 到 20。');
        }

        $this->lines = $lines;

        return $this;
    }

    public function decorative(bool $condition = true): static
    {
        $this->decorative = $condition;

        return $this;
    }

    protected function viewData(): array
    {
        if ($this->shape !== 'text' && $this->lines !== 1) {
            throw new InvalidArgumentException('Skeleton lines 只適用於 text shape。');
        }

        $height = $this->shape === 'circle' && $this->height === '1rem' ? $this->width : $this->height;

        return [
            'label' => $this->label,
            'shape' => $this->shape,
            'animation' => $this->animation,
            'width' => $this->width,
            'height' => $height,
            'lines' => $this->lines,
            'decorative' => $this->decorative,
        ];
    }

    private function cssLength(string|int|float $value, string $property): string
    {
        if (is_int($value) || is_float($value)) {
            if (! is_finite((float) $value) || $value <= 0) {
                throw new InvalidArgumentException("Skeleton {$property} 必須是正數 CSS 長度。");
            }

            return $value.'px';
        }

        $value = trim($value);

        if (! preg_match('/^(?:\d+(?:\.\d+)?)(?:px|rem|em|%|vw|vh)$/', $value)) {
            throw new InvalidArgumentException("Skeleton {$property} 必須是安全的 CSS 長度。");
        }

        return $value;
    }
}
