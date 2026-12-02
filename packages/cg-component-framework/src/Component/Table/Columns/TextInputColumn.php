<?php

namespace Cg\ComponentFramework\Component\Table\Columns;

use InvalidArgumentException;

/** 編輯型：文字／數字／日期輸入。 */
class TextInputColumn extends EditableColumn
{
    public const TYPES = ['text', 'number', 'email', 'url', 'tel', 'date', 'time', 'datetime-local'];

    protected string $type = 'text';

    protected ?string $inputPlaceholder = null;

    protected int|float|string|null $step = null;

    protected ?int $maxLength = null;

    public function type(string $type): static
    {
        if (! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException('TextInputColumn type 只接受 '.implode('、', self::TYPES).'。');
        }

        $this->type = $type;

        return $this;
    }

    public function inputPlaceholder(?string $placeholder): static
    {
        $this->inputPlaceholder = $placeholder;

        return $this;
    }

    public function step(int|float|string|null $step): static
    {
        $this->step = $step;

        return $this;
    }

    public function maxLength(?int $length): static
    {
        $this->maxLength = $length;

        return $this;
    }

    protected function renderInput(mixed $state, mixed $record, int|string $rowKey, string $attributes): string
    {
        return '<input type="'.$this->type.'" class="cg-field__control cg-table__input" value="'.e(self::scalar($state)).'" '.$attributes
            .($this->inputPlaceholder !== null ? ' placeholder="'.e($this->inputPlaceholder).'"' : '')
            .($this->step !== null ? ' step="'.e((string) $this->step).'"' : '')
            .($this->maxLength !== null ? ' maxlength="'.$this->maxLength.'"' : '')
            .'>';
    }
}
