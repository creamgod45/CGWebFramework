<?php

namespace App\Component\StatusBadge;

use Cg\ComponentFramework\Component\Badge\Badge;

/**
 * 覆寫範例一：繼承套件元件。
 *
 * 套件的 Badge 不動，專案在子類別加上自己的預設與捷徑方法。
 * Badge::make() 回傳 `new static`，所以 StatusBadge::make() 拿到的是這個類別。
 */
class StatusBadge extends Badge
{
    public static function ready(): static
    {
        return static::make('Ready')->color('success')->icon('check');
    }

    public static function pending(): static
    {
        return static::make('Pending')->color('warning');
    }
}
