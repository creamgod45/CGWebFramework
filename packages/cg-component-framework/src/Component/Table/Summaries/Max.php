<?php

namespace Cg\ComponentFramework\Component\Table\Summaries;

class Max extends Aggregate
{
    protected function function(): string
    {
        return 'max';
    }

    protected function computeNumbers(array $numbers, array $values): mixed
    {
        return $numbers === [] ? null : max($numbers);
    }

    protected function defaultLabel(): string
    {
        return '最大';
    }
}
