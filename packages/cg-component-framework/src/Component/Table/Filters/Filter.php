<?php

namespace Cg\ComponentFramework\Component\Table\Filters;

/**
 * 勾選式篩選器：勾選才啟用。
 *
 * Filter::make('verified', '已驗證')                                    // where verified = true
 * Filter::make('recent', '最近 7 天')->query(fn ($q) => $q->where('created_at', '>=', now()->subWeek()))
 */
class Filter extends BaseFilter
{
    protected string $view = 'cg-component::Table.Filters.FilterView';

    public function parse(mixed $raw): mixed
    {
        return in_array($raw, [true, 1, '1', 'true', 'on'], true) ? true : null;
    }

    protected function applyToQuery(mixed $query, string $column, mixed $value): void
    {
        $query->where($column, true);
    }

    protected function matches(mixed $state, mixed $value): bool
    {
        return (bool) $state;
    }

    protected function defaultIndicator(mixed $value): string
    {
        return $this->label;
    }
}
