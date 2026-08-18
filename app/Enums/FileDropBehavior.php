<?php

namespace App\Enums;

/** 選檔之後要不要立刻開始上傳 */
enum FileDropBehavior: string
{
    /** 選完就傳 */
    case AUTO = 'auto';

    /** 進佇列等待，按「上傳」才開始 */
    case MANUAL = 'manual';

    public static function coerce(string|self|null $value): self
    {
        return $value instanceof self
            ? $value
            : (self::tryFrom((string) $value) ?? self::AUTO);
    }
}
