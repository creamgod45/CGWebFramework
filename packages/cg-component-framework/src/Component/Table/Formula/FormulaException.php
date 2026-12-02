<?php

namespace Cg\ComponentFramework\Component\Table\Formula;

use InvalidArgumentException;

/**
 * 公式錯誤。$code 對應 Excel 的錯誤值，渲染時直接顯示在 cell：
 * #DIV/0!（除以零）、#VALUE!（型別錯誤）、#NAME?（未知函式）、#REF!（未知欄位）、#CYCLE!（循環參照）。
 * 語法錯誤在宣告時就丟出（#SYNTAX!），不會等到渲染。
 */
final class FormulaException extends InvalidArgumentException
{
    public function __construct(public readonly string $errorValue, string $message)
    {
        parent::__construct($message);
    }

    public static function syntax(string $message): self
    {
        return new self('#SYNTAX!', $message);
    }

    public static function value(string $message): self
    {
        return new self('#VALUE!', $message);
    }
}
