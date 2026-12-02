<?php

namespace Cg\ComponentFramework\Component\Table\Summaries;

use Cg\ComponentFramework\Component\Table\Column;
use Illuminate\Contracts\Support\Htmlable;

/**
 * 筆數統計。all() 在資料庫資料源會執行一次 COUNT 查詢——這正是 simple／cursor
 * 分頁刻意省掉的成本，所以只有明確加上 Count 才會計算。
 */
class Count extends Aggregate
{
    protected function function(): string
    {
        return 'count';
    }

    protected function computeNumbers(array $numbers, array $values): mixed
    {
        return count(array_filter($values, static fn (mixed $value): bool => $value !== null && $value !== ''));
    }

    public function format(mixed $value, Column $column): string|Htmlable|null
    {
        return $this->formatter !== null ? ($this->formatter)($value, $column) : number_format((int) $value);
    }

    protected function defaultLabel(): string
    {
        return '筆數';
    }
}
