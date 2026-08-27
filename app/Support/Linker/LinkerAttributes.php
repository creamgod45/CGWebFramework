<?php

namespace App\Support\Linker;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;

/**
 * @linker 的屬性產生器。
 *
 *   <div class="customer-page" @linker('customer')>
 *
 * 產出：
 *   data-linker="customer"
 *   data-linker-instance="9f2c…"
 *   data-linker-rev="0"
 *
 * 掛載會真的建立一個伺服器端實例（寫進 cache，TTL 30 分鐘），
 * 所以這個 directive 有副作用 —— 一個容器只能寫一次。
 *
 * 值一律過 e()，理由與 RenderAttributes::bag() 相同：屬性值常常來自
 * 使用者資料，沒逃逸就是斷屬性注入。
 */
class LinkerAttributes
{
    public static function mount(string $alias, array $params = []): HtmlString
    {
        $class = LinkerRegistry::resolve($alias);

        if ($class === null) {
            // 開發期就炸掉：打錯別名不該等到瀏覽器才發現
            throw new InvalidArgumentException(
                "沒有註冊的 linker 元件：{$alias}（可用：".implode(', ', array_keys(LinkerRegistry::all())).'）'
            );
        }

        $userId = (int) (Auth::id() ?? 0);

        if ($userId === 0) {
            throw new InvalidArgumentException('@linker 需要登入的使用者');
        }

        $component = $class::mountNew($userId, $params);

        return new HtmlString(implode(' ', [
            'data-linker="'.e($alias).'"',
            'data-linker-instance="'.e($component->instance).'"',
            'data-linker-rev="'.e((string) $component->rev).'"',
        ]));
    }
}
