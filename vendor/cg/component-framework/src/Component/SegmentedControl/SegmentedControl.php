<?php

namespace Cg\ComponentFramework\Component\SegmentedControl;

use Cg\ComponentFramework\Component\Field\Field;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

/** @phpstan-consistent-constructor */
class SegmentedControl extends Field
{
    public const SIZES = ['sm', 'md', 'lg'];

    protected string $view = 'cg-component::SegmentedControl.SegmentedControlView';

    protected iterable|Closure $options = [];

    protected mixed $selected = null;

    /** @var list<string> */
    protected array $disabledOptions = [];

    protected string $size = 'md';

    protected bool $block = false;

    public static function make(string $name, string|Htmlable|Closure|null $label = null): static
    {
        return new static($name, $label);
    }

    public function options(iterable|Closure $options): static
    {
        $this->options = $options;

        return $this;
    }

    public function selected(mixed $value): static
    {
        $this->selected = $value;

        return $this;
    }

    public function disableOptions(iterable $values): static
    {
        $this->disabledOptions = [];

        foreach ($values as $value) {
            if (! is_scalar($value) && ! $value instanceof \Stringable) {
                throw new InvalidArgumentException('SegmentedControl disabled option 必須可轉為字串。');
            }

            $this->disabledOptions[] = (string) $value;
        }

        $this->disabledOptions = array_values(array_unique($this->disabledOptions));

        return $this;
    }

    public function size(string $size): static
    {
        if (! in_array($size, self::SIZES, true)) {
            throw new InvalidArgumentException('SegmentedControl size 只接受 sm、md 或 lg。');
        }

        $this->size = $size;

        return $this;
    }

    public function block(bool $condition = true): static
    {
        $this->block = $condition;

        return $this;
    }

    protected function defaultLiveEvent(): string
    {
        return 'change';
    }

    protected function viewData(): array
    {
        $options = $this->evaluate($this->options);

        if (! is_iterable($options)) {
            throw new InvalidArgumentException('SegmentedControl options 必須是 iterable。');
        }

        $normalized = [];
        foreach ($options as $value => $label) {
            if ((! is_scalar($value) && ! $value instanceof \Stringable) || (string) $value === '') {
                throw new InvalidArgumentException('SegmentedControl option value 必須是非空 scalar。');
            }

            if (! is_string($label) && ! $label instanceof Htmlable) {
                throw new InvalidArgumentException('SegmentedControl option label 必須是字串或 Htmlable。');
            }

            $normalized[] = [
                'value' => (string) $value,
                'label' => $label,
                'disabled' => in_array((string) $value, $this->disabledOptions, true),
            ];
        }

        if ($normalized === []) {
            throw new InvalidArgumentException('SegmentedControl 至少需要一個 option。');
        }

        $data = $this->fieldViewData();
        $selected = $this->oldValue($this->evaluate($this->selected));

        return $data + [
            'options' => $normalized,
            'selectedValue' => $selected === null ? null : (string) $selected,
            'size' => $this->size,
            'block' => $this->block,
        ];
    }
}
