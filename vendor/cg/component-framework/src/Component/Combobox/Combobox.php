<?php

namespace Cg\ComponentFramework\Component\Combobox;

use Cg\ComponentFramework\Component\Field\Field;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** @phpstan-consistent-constructor */
class Combobox extends Field
{
    protected string $view = 'cg-component::Combobox.ComboboxView';

    protected iterable|Closure $options = [];

    protected string|int|float|Closure|null $selected = null;

    protected string|Closure|null $placeholder = null;

    protected string|Closure $emptyMessage = '找不到符合的選項';

    protected bool|Closure $clearable = true;

    protected string $clearLabel = '清除選取';

    protected ?string $autocomplete = 'off';

    public static function make(string $name, string|Htmlable|Closure|null $label = null): static
    {
        return new static($name, $label);
    }

    public function options(iterable|Closure $options): static
    {
        $this->options = $options;

        return $this;
    }

    public function selected(string|int|float|Closure|null $value): static
    {
        $this->selected = $value;

        return $this;
    }

    public function placeholder(string|Closure|null $placeholder): static
    {
        $this->placeholder = $placeholder;

        return $this;
    }

    public function emptyMessage(string|Closure $message): static
    {
        $this->emptyMessage = $message;

        return $this;
    }

    public function clearable(bool|Closure $condition = true, string $label = '清除選取'): static
    {
        if ($condition === true && trim($label) === '') {
            throw new InvalidArgumentException('Combobox clear label 不可為空。');
        }

        $this->clearable = $condition;
        $this->clearLabel = $label;

        return $this;
    }

    public function autocomplete(?string $autocomplete): static
    {
        $this->autocomplete = $autocomplete;

        return $this;
    }

    protected function defaultLiveEvent(): string
    {
        return 'input';
    }

    protected function viewData(): array
    {
        $source = $this->evaluate($this->options);

        if (! is_iterable($source)) {
            throw new InvalidArgumentException('Combobox options 必須是 iterable。');
        }

        $options = [];
        $values = [];

        foreach ($source as $value => $option) {
            if (! $option instanceof ComboboxOption) {
                if (! is_scalar($option) && ! $option instanceof \Stringable) {
                    throw new InvalidArgumentException('Combobox shorthand option label 必須可轉為字串。');
                }

                $option = ComboboxOption::make($value, (string) $option);
            }

            $resolved = $option->resolve();

            if (isset($values[$resolved['value']])) {
                throw new InvalidArgumentException("Combobox 有重複 option value [{$resolved['value']}]。");
            }

            $values[$resolved['value']] = true;
            $resolved['component'] = $option;
            $options[] = $resolved;
        }

        $selected = $this->oldValue($this->evaluate($this->selected));

        if ($selected !== null && ! is_scalar($selected) && ! $selected instanceof \Stringable) {
            throw new InvalidArgumentException('Combobox selected value 必須可轉為字串或為 null。');
        }

        $selected = $selected === null ? '' : (string) $selected;
        $selectedOption = null;

        foreach ($options as $option) {
            if ($option['value'] === $selected) {
                $selectedOption = $option;
                break;
            }
        }

        if ($selected !== '' && $selectedOption === null) {
            throw new InvalidArgumentException("Combobox selected value [{$selected}] 不存在。");
        }

        if ($selectedOption !== null && $selectedOption['disabled']) {
            throw new InvalidArgumentException("Combobox selected value [{$selected}] 不可指向 disabled option。");
        }

        $emptyMessage = $this->evaluate($this->emptyMessage);
        $clearable = (bool) $this->evaluate($this->clearable);

        if (! is_string($emptyMessage) || trim($emptyMessage) === '') {
            throw new InvalidArgumentException('Combobox empty message 必須是非空字串。');
        }

        if ($clearable && trim($this->clearLabel) === '') {
            throw new InvalidArgumentException('Combobox clear label 不可為空。');
        }

        $field = $this->fieldViewData();
        $scope = Str::lower(substr(hash('xxh128', $this->nodeKey ?? $field['id']), 0, 12));

        return $field + [
            'options' => $options,
            'selectedValue' => $selected,
            'selectedLabel' => $selectedOption['label'] ?? '',
            'placeholder' => $this->evaluate($this->placeholder),
            'emptyMessage' => $emptyMessage,
            'clearable' => $clearable,
            'clearLabel' => $this->clearLabel,
            'autocomplete' => $this->autocomplete,
            'listboxId' => 'cg-combobox-'.$scope.'-listbox',
            'stateBinding' => $this->getAttribute('data-state-bind'),
            'linkerBinding' => $this->getAttribute('data-linker-bind'),
        ];
    }
}
