<?php

namespace Cg\ComponentFramework\Support\Linker;

use InvalidArgumentException;

/**
 * 動作註冊表。
 *
 * 伺服器不送 JS，只送「呼叫哪一支具名動作、參數是什麼」。實作在
 * resources/js/linker/actions.js，這裡登記的是**參數規格**，用途有兩個：
 *
 *   1. PHP 端就能驗參數與名字 —— 打錯字在開發期炸，不是在瀏覽器
 *   2. 這份清單就是「伺服器最多能叫瀏覽器做什麼」的完整答案
 *
 * 第 2 點是這套設計的核心性質。走 eval 的話這個問題沒有答案：
 * 攻擊面會等於「PHP 裡每一個字串拼接點」，而那會隨業務無限成長。
 *
 * 註冊集中在 LinkerServiceProvider，跟 JS 那邊一對一。
 * 兩邊對不對得起來用 `php artisan linker:list` 檢查（對不上就回非零離開碼）。
 */
class LinkerAction
{
    /** @var array<string, array<string, string>> name => [arg => 型別] */
    protected static array $actions = [];

    /** 認得的型別。後面加 ? 代表這個參數可省略 */
    public const TYPES = ['string', 'int', 'number', 'bool', 'array', 'mixed'];

    /**
     * @param  array<array-key, mixed>  $args  參數名 => 型別（string|int|number|bool|array|mixed）
     *                                         型別後面加 ? 代表可省略
     */
    public static function define(string $name, array $args = []): void
    {
        if (! preg_match('/^[a-z][a-z0-9]*\.[a-z][a-zA-Z0-9]*$/', $name)) {
            throw new InvalidArgumentException(
                "動作名稱要用 namespace.action 形式（小寫命名空間 + 點）：{$name}"
            );
        }

        /*
         * 型別在**註冊時**檢查，不是等到有人呼叫才發現。
         *
         * 少了這一段，`define('x.y', ['a' => 'strig'])` 會安靜成功，然後每一次
         * 呼叫都失敗在「參數 a 應該是 strig」—— 訊息裡有錯字，但沒有人會想到
         * 問題出在註冊那一行。這是把錯誤推到開發期的同一條原則。
         */
        foreach ($args as $arg => $type) {
            if (! is_string($arg) || ! is_string($type)) {
                throw new InvalidArgumentException("動作 {$name} 的參數規格要是「參數名 => 型別」的字串");
            }

            if (! in_array(rtrim($type, '?'), self::TYPES, true)) {
                throw new InvalidArgumentException(
                    "動作 {$name} 的參數 {$arg} 用了不認得的型別 {$type}"
                    .'（可用：'.implode(' ', self::TYPES).'，後面加 ? 代表可省略）'
                );
            }
        }

        self::$actions[$name] = $args;
    }

    /**
     * 一次註冊一整張表。
     *
     *   LinkerAction::defineMany([
     *       'dom.scrollTo' => ['target' => 'string'],
     *       'ui.toast' => ['level' => 'string', 'message' => 'string'],
     *   ]);
     *
     * 寫成一個 array literal 而不是十幾行方法呼叫，是為了讓「伺服器最多能叫
     * 瀏覽器做什麼」這件事在稽核時是**一個看得完的區塊**，而不是要一行一行讀。
     *
     * @param  array<string, array<string, string>>  $actions  name => [arg => 型別]
     */
    public static function defineMany(array $actions): void
    {
        foreach ($actions as $name => $args) {
            self::define((string) $name, $args);
        }
    }

    public static function has(string $name): bool
    {
        return array_key_exists($name, self::$actions);
    }

    /** @return array<string, array<string, string>> */
    public static function all(): array
    {
        return self::$actions;
    }

    public static function flush(): void
    {
        self::$actions = [];
    }

    /**
     * 名字要註冊過、參數要對得上。不合就丟例外 ——
     * 這是開發期錯誤，不該安靜略過變成半套執行。
     */
    public static function assertCallable(string $name, array $args): void
    {
        if (! self::has($name)) {
            throw new InvalidArgumentException(
                "沒有註冊的 linker 動作：{$name}（可用："
                .implode(', ', array_keys(self::$actions)).'）'
            );
        }

        $schema = self::$actions[$name];

        foreach ($args as $key => $value) {
            if (! isset($schema[$key])) {
                throw new InvalidArgumentException("動作 {$name} 不吃參數 {$key}");
            }
        }

        foreach ($schema as $key => $type) {
            $optional = str_ends_with($type, '?');
            $type = rtrim($type, '?');

            if (! array_key_exists($key, $args)) {
                if (! $optional) {
                    throw new InvalidArgumentException("動作 {$name} 缺少參數 {$key}");
                }

                continue;
            }

            if (! self::matches($args[$key], $type)) {
                throw new InvalidArgumentException(
                    "動作 {$name} 的參數 {$key} 應該是 {$type}，收到 ".get_debug_type($args[$key])
                );
            }
        }
    }

    protected static function matches(mixed $value, string $type): bool
    {
        return match ($type) {
            'string' => is_string($value),
            'int' => is_int($value),
            'number' => is_int($value) || is_float($value),
            'bool' => is_bool($value),
            'array' => is_array($value),
            'mixed' => true,
            default => false,
        };
    }
}
