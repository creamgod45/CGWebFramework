<?php

namespace Cg\ComponentFramework\Component\Table\Summaries;

use Cg\ComponentFramework\Component\Table\Column;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

/**
 * 欄位彙總，渲染在 tfoot（以及群組小計列）。
 *
 * 範圍：
 * - all()：全部符合搜尋／篩選的紀錄。資料庫資料源以聚合查詢計算（不載入紀錄）；
 *   記憶體資料源直接計算。公式欄位與關聯欄位無法在資料庫聚合，需改用 page()。
 * - page()：只算目前這一頁。
 */
abstract class Summarizer
{
    public const SCOPES = ['all', 'page'];

    protected ?string $label = null;

    protected string $scope = 'all';

    protected ?Closure $formatter = null;

    protected bool $useColumnFormat = true;

    final public function __construct(?string $label = null)
    {
        $this->label = $label;
        $this->scope = $this->defaultScope();
    }

    public static function make(?string $label = null): static
    {
        return new static($label);
    }

    public function label(?string $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function scope(string $scope): static
    {
        if (! in_array($scope, self::SCOPES, true)) {
            throw new InvalidArgumentException('Summarizer scope 只接受 all 或 page。');
        }

        $this->scope = $scope;

        return $this;
    }

    public function page(): static
    {
        return $this->scope('page');
    }

    public function all(): static
    {
        return $this->scope('all');
    }

    public function getScope(): string
    {
        return $this->scope;
    }

    /** @param  Closure(mixed $value, Column $column): (string|Htmlable|null)  $formatter */
    public function formatStateUsing(?Closure $formatter): static
    {
        $this->formatter = $formatter;

        return $this;
    }

    /** 預設沿用欄位的 numeric／money／prefix 等格式；關掉則輸出原始值。 */
    public function useColumnFormat(bool $condition = true): static
    {
        $this->useColumnFormat = $condition;

        return $this;
    }

    public function getLabel(): string
    {
        return $this->label ?? $this->defaultLabel();
    }

    abstract public function compute(SummaryContext $context): mixed;

    public function format(mixed $value, Column $column): string|Htmlable|null
    {
        if ($this->formatter !== null) {
            return ($this->formatter)($value, $column);
        }

        if ($value === null) {
            return null;
        }

        if (is_float($value) && floor($value) !== $value) {
            $value = round($value, 4);
        }

        return $this->useColumnFormat ? $column->formatSummaryValue($value) : (string) $value;
    }

    abstract protected function defaultLabel(): string;

    protected function defaultScope(): string
    {
        return 'all';
    }

    /**
     * @param  list<mixed>  $values
     * @return list<int|float>
     */
    protected static function numbers(array $values): array
    {
        $numbers = [];

        foreach ($values as $value) {
            if ($value instanceof \BackedEnum) {
                $value = $value->value;
            }

            if (is_int($value) || is_float($value)) {
                $numbers[] = $value;
            } elseif (is_string($value) && is_numeric($value)) {
                $numbers[] = $value + 0;
            } elseif (is_bool($value)) {
                $numbers[] = $value ? 1 : 0;
            }
        }

        return $numbers;
    }
}
