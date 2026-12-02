<?php

namespace Cg\ComponentFramework\Component\Table\Summaries;

use InvalidArgumentException;

/** Sum、Average、Min、Max、Count 的共同實作：能在資料庫聚合就在資料庫聚合。 */
abstract class Aggregate extends Summarizer
{
    /** 對應 Query Builder 的聚合方法名稱。 */
    abstract protected function function(): string;

    /** @param list<int|float> $numbers */
    abstract protected function computeNumbers(array $numbers, array $values): mixed;

    public function compute(SummaryContext $context): mixed
    {
        if ($context->scope === 'all' && $context->query !== null) {
            $attribute = $context->column->getDatabaseAttribute();

            if ($attribute === null) {
                throw new InvalidArgumentException(
                    "Column [{$context->column->key()}] 是公式、stateUsing 或關聯欄位，無法在資料庫彙總；請改用 ->page() 或記憶體資料源。"
                );
            }

            return $context->query->aggregate($this->function(), $attribute);
        }

        $values = $context->values();

        return $this->computeNumbers(self::numbers($values), $values);
    }
}
