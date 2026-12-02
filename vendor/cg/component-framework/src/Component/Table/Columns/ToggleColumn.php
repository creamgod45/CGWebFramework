<?php

namespace Cg\ComponentFramework\Component\Table\Columns;

/** 編輯型：開關。表單模式會先輸出 value="0" 的 hidden input，取消勾選也送得出去。 */
class ToggleColumn extends EditableColumn
{
    protected function renderInput(mixed $state, mixed $record, int|string $rowKey, string $attributes): string
    {
        $checked = (bool) ($state instanceof \BackedEnum ? $state->value : $state);
        $hidden = $this->linker === null
            ? '<input type="hidden" name="'.e($this->resolveInputName($rowKey, $record)).'" value="0">'
            : '';

        return $hidden.'<input type="checkbox" role="switch" class="cg-choice-field__control cg-checkbox cg-table__toggle-input" value="1" '
            .$attributes.($checked ? ' checked' : '').'>';
    }
}
