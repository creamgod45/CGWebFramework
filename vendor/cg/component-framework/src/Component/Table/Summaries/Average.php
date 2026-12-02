<?php

namespace Cg\ComponentFramework\Component\Table\Summaries;

class Average extends Aggregate
{
    protected function function(): string
    {
        return 'avg';
    }

    protected function computeNumbers(array $numbers, array $values): mixed
    {
        return $numbers === [] ? null : array_sum($numbers) / count($numbers);
    }

    protected function defaultLabel(): string
    {
        return '平均';
    }
}
