<?php

namespace Cg\ComponentFramework\Component\Rating;

use Cg\ComponentFramework\Component\Field\Field;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

/** @phpstan-consistent-constructor */
class Rating extends Field
{
    protected string $view = 'cg-component::Rating.RatingView';

    protected int $maxRating = 5;

    protected int|Closure|null $value = null;

    protected bool|Closure $clearable = false;

    protected string $clearLabel = '清除評分';

    protected bool|Closure $showValue = true;

    public static function make(string $name, string|Htmlable|Closure|null $label = null): static
    {
        return new static($name, $label);
    }

    public function max(int $max): static
    {
        if ($max < 1 || $max > 10) {
            throw new InvalidArgumentException('Rating max 必須介於 1 到 10。');
        }

        $this->maxRating = $max;

        return $this;
    }

    public function value(int|Closure|null $value): static
    {
        $this->value = $value;

        return $this;
    }

    public function clearable(bool|Closure $condition = true, string $label = '清除評分'): static
    {
        if ($condition === true && trim($label) === '') {
            throw new InvalidArgumentException('Rating clear label 不可為空。');
        }

        $this->clearable = $condition;
        $this->clearLabel = $label;

        return $this;
    }

    public function showValue(bool|Closure $condition = true): static
    {
        $this->showValue = $condition;

        return $this;
    }

    protected function defaultLiveEvent(): string
    {
        return 'change';
    }

    protected function viewData(): array
    {
        $value = $this->oldValue($this->evaluate($this->value));

        if ($value === null || $value === '') {
            $value = null;
        } elseif (filter_var($value, FILTER_VALIDATE_INT) === false) {
            throw new InvalidArgumentException('Rating value 必須是整數或 null。');
        } else {
            $value = (int) $value;
        }

        if ($value !== null && ($value < 1 || $value > $this->maxRating)) {
            throw new InvalidArgumentException('Rating value 必須介於 1 與 max 之間。');
        }

        $clearable = (bool) $this->evaluate($this->clearable);

        if ($clearable && trim($this->clearLabel) === '') {
            throw new InvalidArgumentException('Rating clear label 不可為空。');
        }

        $field = $this->fieldViewData();

        if ($field['label'] === null
            && blank($this->getAttribute('aria-label'))
            && blank($this->getAttribute('aria-labelledby'))) {
            throw new InvalidArgumentException('Rating 需要 label、aria-label 或 aria-labelledby。');
        }

        if ($field['required'] && $field['readOnly'] && $value === null) {
            throw new InvalidArgumentException('Required readonly Rating 必須有 value。');
        }

        return $field + [
            'value' => $value,
            'maxRating' => $this->maxRating,
            'clearable' => $clearable,
            'clearLabel' => $this->clearLabel,
            'showValue' => (bool) $this->evaluate($this->showValue),
            'stateBinding' => $this->getAttribute('data-state-bind'),
            'linkerBinding' => $this->getAttribute('data-linker-bind'),
        ];
    }
}
