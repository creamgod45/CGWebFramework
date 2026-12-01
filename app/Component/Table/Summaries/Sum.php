<?php

namespace App\Component\Table\Summaries;

class Sum extends Aggregate
{
    protected function function(): string
    {
        return 'sum';
    }

    protected function computeNumbers(array $numbers, array $values): mixed
    {
        return array_sum($numbers);
    }

    protected function defaultLabel(): string
    {
        return '合計';
    }
}
