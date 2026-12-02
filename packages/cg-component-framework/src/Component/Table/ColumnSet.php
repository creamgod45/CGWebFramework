<?php

namespace Cg\ComponentFramework\Component\Table;

use Cg\ComponentFramework\Component\Table\Formula\FormulaException;

/**
 * 一次渲染中所有欄位的索引，負責解析公式欄位彼此的參照。
 *
 * 由 Table 在每次 resolve 時建立、只活在那一次渲染中，所以同一個 Column
 * 實例放進多張 Table 也不會互相影響。
 */
final class ColumnSet
{
    /** @var array<string, Column> */
    private array $columns = [];

    /** @var array<string, true> 目前正在求值的公式欄位，用於偵測循環參照 */
    private array $evaluating = [];

    /** @param iterable<Column> $columns */
    public function __construct(iterable $columns)
    {
        foreach ($columns as $column) {
            $this->columns[(string) $column->key()] = $column;
        }
    }

    public function has(string $key): bool
    {
        return isset($this->columns[$key]);
    }

    public function get(string $key): ?Column
    {
        return $this->columns[$key] ?? null;
    }

    /** 公式中的參照：先找欄位（可能也是公式），找不到就讀紀錄本身。 */
    public function resolve(string $reference, mixed $record, int|string|null $rowKey = null, int $rowIndex = 0): mixed
    {
        $column = $this->columns[$reference] ?? null;

        if ($column === null) {
            return data_get($record, $reference);
        }

        if (isset($this->evaluating[$reference])) {
            throw new FormulaException('#CYCLE!', "公式欄位 [{$reference}] 形成循環參照。");
        }

        $this->evaluating[$reference] = true;

        try {
            return $column->getState($record, $rowKey, $rowIndex, $this);
        } finally {
            unset($this->evaluating[$reference]);
        }
    }

    /**
     * 彙總情境：整欄的值。
     *
     * @param  list<array{record: mixed, key: int|string, index: int}>  $rows
     * @return list<mixed>
     */
    public function values(string $reference, array $rows): array
    {
        return array_map(
            fn (array $row): mixed => $this->resolve($reference, $row['record'], $row['key'], $row['index']),
            $rows,
        );
    }
}
