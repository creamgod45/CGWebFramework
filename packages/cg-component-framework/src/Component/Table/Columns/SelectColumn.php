<?php

namespace Cg\ComponentFramework\Component\Table\Columns;

use BackedEnum;
use Closure;
use InvalidArgumentException;
use UnitEnum;

/** 編輯型：下拉選單。options 可為陣列、enum class 或 Closure。 */
class SelectColumn extends EditableColumn
{
    /** @var array<int|string, string>|class-string<UnitEnum>|Closure */
    protected array|string|Closure $options = [];

    protected ?string $emptyOption = null;

    /** @param array<int|string, string>|class-string<UnitEnum>|Closure $options */
    public function options(array|string|Closure $options): static
    {
        if (is_string($options) && ! enum_exists($options)) {
            throw new InvalidArgumentException("SelectColumn options 字串必須是 enum class [{$options}]。");
        }

        $this->options = $options;

        return $this;
    }

    public function emptyOption(?string $label): static
    {
        $this->emptyOption = $label;

        return $this;
    }

    protected function renderInput(mixed $state, mixed $record, int|string $rowKey, string $attributes): string
    {
        $options = $this->options instanceof Closure ? ($this->options)($record) : $this->options;

        if (is_string($options)) {
            $cases = [];

            foreach ($options::cases() as $case) {
                $cases[$case instanceof BackedEnum ? $case->value : $case->name] = method_exists($case, 'label') ? $case->label() : $case->name;
            }

            $options = $cases;
        }

        $current = self::scalar($state);
        $html = '<select class="cg-field__control cg-select cg-table__input" '.$attributes.'>';

        if ($this->emptyOption !== null) {
            $html .= '<option value=""'.($current === '' ? ' selected' : '').'>'.e($this->emptyOption).'</option>';
        }

        foreach ($options as $value => $label) {
            $html .= '<option value="'.e((string) $value).'"'.((string) $value === $current ? ' selected' : '').'>'.e((string) $label).'</option>';
        }

        return $html.'</select>';
    }
}
