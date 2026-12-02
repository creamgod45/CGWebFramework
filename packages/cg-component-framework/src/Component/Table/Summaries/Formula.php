<?php

namespace Cg\ComponentFramework\Component\Table\Summaries;

use Cg\ComponentFramework\Component\Table\Formula\Expression;
use InvalidArgumentException;

/**
 * 公式彙總：參照會解析成「該欄在範圍內的所有值」，搭配 SUM、AVG、COUNT、MIN、MAX 使用。
 *
 * Column::make('subtotal')->formula('=price * qty')->summarize([
 *     Sum::make()->page(),
 *     Formula::make('含稅', '=ROUND(SUM(subtotal) * 1.05, 0)'),
 * ])
 *
 * 預設範圍是 page；記憶體資料源可改 all()。資料庫資料源的 all() 需要載入全部紀錄，因此不支援。
 */
class Formula extends Summarizer
{
    protected ?Expression $expression = null;

    public static function using(string $formula, ?string $label = null): static
    {
        return static::make($label)->formula($formula);
    }

    public function formula(string $formula): static
    {
        $this->expression = Expression::parse($formula);

        return $this;
    }

    public function compute(SummaryContext $context): mixed
    {
        if ($this->expression === null) {
            throw new InvalidArgumentException('Formula 彙總需要先呼叫 formula()。');
        }

        if ($context->scope === 'all' && $context->query !== null) {
            throw new InvalidArgumentException('Formula 彙總在資料庫資料源只能使用 page()。');
        }

        return $this->expression->evaluate(
            fn (string $reference): array => $context->columns->values($reference, $context->rows),
        );
    }

    protected function defaultLabel(): string
    {
        return '計算';
    }

    protected function defaultScope(): string
    {
        return 'page';
    }
}
