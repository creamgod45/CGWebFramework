<?php

namespace App\Support\Linker;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * 元件實例的伺服器端狀態。
 *
 * 為什麼是 Cache 不是 Session：
 *   Session 有鎖 —— 同一個 session 的並行請求會被序列化，
 *   而 linker 天生是多路並行（一個畫面好幾個元件同時問）。
 *   Session 也是跨分頁共用的，同一個使用者開兩個分頁跑同一個精靈會互相蓋。
 *
 * 身分是「每次 mount 產生的 uuid」而不是類別名稱，所以兩個分頁、
 * 甚至同一頁的兩個相同元件，各自有各自的狀態 —— 跟客戶端狀態存放區
 * 用物件名稱當命名空間是同一個道理。
 *
 * key 裡帶 user id：換人登入之後拿到的一定是 expired，不會撿到別人的狀態。
 */
class InstanceStore
{
    /** 放棄的精靈不會有人來收，只能靠 TTL */
    public const TTL_MINUTES = 30;

    protected static function key(int $userId, string $instance): string
    {
        return "linker:{$userId}:{$instance}";
    }

    public static function newId(): string
    {
        return (string) Str::uuid();
    }

    /**
     * @return array{alias: string, state: array, rev: int}|null
     */
    public static function read(int $userId, string $instance): ?array
    {
        $record = Cache::get(self::key($userId, $instance));

        return is_array($record) ? $record : null;
    }

    public static function write(int $userId, string $instance, string $alias, array $state, int $rev): void
    {
        Cache::put(
            self::key($userId, $instance),
            ['alias' => $alias, 'state' => $state, 'rev' => $rev],
            now()->addMinutes(self::TTL_MINUTES)
        );
    }

    public static function forget(int $userId, string $instance): void
    {
        Cache::forget(self::key($userId, $instance));
    }
}
