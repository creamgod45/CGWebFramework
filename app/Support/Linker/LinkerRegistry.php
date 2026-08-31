<?php

namespace App\Support\Linker;

use App\Http\LinkerComponents\LinkerComponent;
use InvalidArgumentException;

/**
 * 元件別名表。
 *
 * 前端送的是**別名**（'customer'），不是類別名稱。
 * render-blade 那邊收類別名 + trait 白名單，能動但有兩個代價：
 * 攻擊者知道你的命名空間結構，而且白名單散在各個類別身上。
 * 這裡改成集中的別名表 —— 前端連類別存不存在都不知道。
 */
class LinkerRegistry
{
    /** @var array<string, class-string<LinkerComponent>> */
    protected static array $components = [];

    /** @param class-string<LinkerComponent> $class */
    public static function register(string $alias, string $class): void
    {
        if (! is_subclass_of($class, LinkerComponent::class)) {
            throw new InvalidArgumentException("{$class} 不是 LinkerComponent");
        }

        if (! preg_match('/^[a-z][a-zA-Z0-9]*$/', $alias)) {
            throw new InvalidArgumentException("別名要用 camelCase：{$alias}");
        }

        self::$components[$alias] = $class;
    }

    public static function has(string $alias): bool
    {
        return array_key_exists($alias, self::$components);
    }

    /** @return class-string<LinkerComponent>|null */
    public static function resolve(string $alias): ?string
    {
        return self::$components[$alias] ?? null;
    }

    /** @return array<string, class-string<LinkerComponent>> */
    public static function all(): array
    {
        return self::$components;
    }

    public static function flush(): void
    {
        self::$components = [];
    }
}
