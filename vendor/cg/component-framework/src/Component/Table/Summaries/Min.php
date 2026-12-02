<?php

namespace Cg\ComponentFramework\Component\Table\Summaries;

class Min extends Aggregate
{
    protected function function(): string
    {
        return 'min';
    }

    protected function computeNumbers(array $numbers, array $values): mixed
    {
        return $numbers === [] ? null : min($numbers);
    }

    protected function defaultLabel(): string
    {
        return '最小';
    }
}
