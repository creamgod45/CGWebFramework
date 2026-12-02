<?php

namespace Cg\ComponentFramework\Component\Table\Columns;

use Cg\ComponentFramework\Component\Table\Column;
use Cg\ComponentFramework\Support\Linker\LinkerAttributes;
use Closure;
use Illuminate\Support\HtmlString;

/**
 * 編輯型欄位的基底：cell 直接是輸入控制項。兩種送出方式：
 *
 * - linkerUpdate('updateCell')：值改變時呼叫 Linker，參數 {row, column, value, ...extra}，
 *   表格需放在對應 Linker 的掛載點內。
 * - 表單模式（預設）：input name 為 "{column}[{rowKey}]"，把 Table 放進 Form 一起送出。
 */
abstract class EditableColumn extends Column
{
    /** @var array{method: string, extra: array<string, mixed>}|null */
    protected ?array $linker = null;

    /** @var string|Closure(int|string, mixed): string|null */
    protected string|Closure|null $inputName = null;

    protected bool|Closure $disabled = false;

    public function linkerUpdate(string $method, array $extra = []): static
    {
        LinkerAttributes::bindingValue([['call' => $method, 'extra' => $extra]]);
        $this->linker = compact('method', 'extra');

        return $this;
    }

    /** @param string|Closure(int|string $rowKey, mixed $record): string|null $name 字串中的 {key} 會換成 row key */
    public function inputName(string|Closure|null $name): static
    {
        $this->inputName = $name;

        return $this;
    }

    /** @param bool|Closure(mixed $record): bool $condition */
    public function disabled(bool|Closure $condition = true): static
    {
        $this->disabled = $condition;

        return $this;
    }

    abstract protected function renderInput(mixed $state, mixed $record, int|string $rowKey, string $attributes): string;

    protected function formatCellState(mixed $state, mixed $record, int|string $rowKey, int $rowIndex): mixed
    {
        $disabled = $this->disabled instanceof Closure ? (bool) ($this->disabled)($record) : $this->disabled;
        $label = $this->getLabel();
        $label = is_string($label) ? $label : strip_tags($label->toHtml());
        $attributes = 'name="'.e($this->resolveInputName($rowKey, $record)).'"'
            .' aria-label="'.e($label.' '.$rowKey).'"'
            .' data-table-editable="'.e((string) $this->nodeKey).'"'
            .($disabled ? ' disabled' : '');

        if ($this->linker !== null && ! $disabled) {
            $attributes .= ' '.LinkerAttributes::bind([[
                'call' => $this->linker['method'],
                'on' => 'change',
                'value' => 'value',
                'extra' => array_merge($this->linker['extra'], ['row' => $rowKey, 'column' => $this->nodeKey]),
            ]])->toHtml();
        }

        return new HtmlString($this->renderInput($state, $record, $rowKey, $attributes));
    }

    protected function resolveInputName(int|string $rowKey, mixed $record): string
    {
        if ($this->inputName instanceof Closure) {
            return (string) ($this->inputName)($rowKey, $record);
        }

        if (is_string($this->inputName)) {
            return str_replace('{key}', (string) $rowKey, $this->inputName);
        }

        return $this->nodeKey.'['.$rowKey.']';
    }

    protected static function scalar(mixed $state): string
    {
        return match (true) {
            $state === null => '',
            $state instanceof \BackedEnum => (string) $state->value,
            $state instanceof \DateTimeInterface => $state->format('Y-m-d'),
            is_bool($state) => $state ? '1' : '0',
            is_scalar($state), $state instanceof \Stringable => (string) $state,
            default => '',
        };
    }
}
