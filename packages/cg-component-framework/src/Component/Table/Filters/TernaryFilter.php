<?php

namespace Cg\ComponentFramework\Component\Table\Filters;

/**
 * 三態篩選器：全部／是／否。
 *
 * TernaryFilter::make('is_paid', '付款')                         // where is_paid = true|false
 * TernaryFilter::make('shipped_at', '出貨')->nullable()          // whereNotNull | whereNull
 */
class TernaryFilter extends BaseFilter
{
    protected string $view = 'cg-component::Table.Filters.TernaryFilterView';

    protected string $trueLabel = '是';

    protected string $falseLabel = '否';

    protected string $placeholder = '全部';

    protected bool $nullable = false;

    public function trueLabel(string $label): static
    {
        $this->trueLabel = $label;

        return $this;
    }

    public function falseLabel(string $label): static
    {
        $this->falseLabel = $label;

        return $this;
    }

    public function placeholder(string $placeholder): static
    {
        $this->placeholder = $placeholder;

        return $this;
    }

    /** 以「是否為 null」判斷，而不是布林值；適合 shipped_at、deleted_at 這類欄位。 */
    public function nullable(bool $condition = true): static
    {
        $this->nullable = $condition;

        return $this;
    }

    public function parse(mixed $raw): mixed
    {
        return match ($raw) {
            true, 1, '1', 'true' => true,
            false, 0, '0', 'false' => false,
            default => null,
        };
    }

    protected function applyToQuery(mixed $query, string $column, mixed $value): void
    {
        if ($this->nullable) {
            $value ? $query->whereNotNull($column) : $query->whereNull($column);

            return;
        }

        $query->where($column, $value);
    }

    protected function matches(mixed $state, mixed $value): bool
    {
        $actual = $this->nullable ? $state !== null : (bool) $state;

        return $actual === $value;
    }

    protected function defaultIndicator(mixed $value): string
    {
        return $this->label.'：'.($value ? $this->trueLabel : $this->falseLabel);
    }

    protected function controlData(mixed $value): array
    {
        return [
            'value' => $value,
            'current' => $value === null ? '' : ($value ? '1' : '0'),
            'options' => ['' => $this->placeholder, '1' => $this->trueLabel, '0' => $this->falseLabel],
        ];
    }
}
