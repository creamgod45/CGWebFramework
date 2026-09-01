<?php

namespace App\Support\Linker;

use Closure;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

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
 *
 * store 可以獨立（config/linker.php 的 store）—— 指到專用的 redis database
 * 之後，`php artisan cache:clear` 就不會把正在進行的流程一起清掉。
 * 沒設定就走預設 store，單機開發不需要多這一層。
 */
class InstanceStore
{
    /** 舊常數保留給還沒改的呼叫端；實際值以 stateful idle config 為準 */
    public const TTL_MINUTES = 30;

    protected static function repository(): Repository
    {
        $store = config('linker.store');

        return $store ? Cache::store($store) : Cache::store();
    }

    protected static function idleMinutes(): int
    {
        return max(1, (int) config('linker.stateful.idle_minutes', self::TTL_MINUTES));
    }

    protected static function renewIntervalSeconds(): int
    {
        return max(0, (int) config('linker.stateful.renew_interval_seconds', 90));
    }

    protected static function maxLifetimeMinutes(): int
    {
        return max(1, (int) config('linker.stateful.max_lifetime_minutes', 480));
    }

    protected static function lockSafetySeconds(): int
    {
        return max(1, (int) config('linker.stateful.lock_safety_seconds', 60));
    }

    protected static function lockWaitSeconds(): int
    {
        return max(0, (int) config('linker.stateful.lock_wait_seconds', 3));
    }

    protected static function key(int $userId, string $instance): string
    {
        return "linker:{$userId}:{$instance}";
    }

    public static function lockName(int $userId, string $instance): string
    {
        return "linker:dispatch:{$userId}:{$instance}";
    }

    public static function lockLeaseSeconds(?int $userId = null, ?string $instance = null): int
    {
        $currentDispatchableSeconds = min(self::idleMinutes(), self::maxLifetimeMinutes()) * 60;
        $persistedDispatchableSeconds = 0;

        if ($userId !== null && $instance !== null) {
            $record = self::repository()->get(self::key($userId, $instance));
            $expiresAt = null;
            $absoluteExpiresAt = null;

            if (is_array($record)) {
                $expiresAt = $record['expires_at'] ?? null;
                $absoluteExpiresAt = $record['absolute_expires_at'] ?? null;
            }

            if (isset($expiresAt, $absoluteExpiresAt) && is_numeric($expiresAt) && is_numeric($absoluteExpiresAt)) {
                $persistedDispatchableSeconds = max(
                    0,
                    min((int) $expiresAt, (int) $absoluteExpiresAt) - now()->timestamp,
                );
            }
        }

        return max($currentDispatchableSeconds, $persistedDispatchableSeconds) + self::lockSafetySeconds();
    }

    /**
     * Serialize one stateful instance's complete read-dispatch-write cycle.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function synchronized(int $userId, string $instance, Closure $callback): mixed
    {
        $repository = self::repository();

        if (! $repository->getStore() instanceof LockProvider) {
            $configuredStore = config('linker.store') ?: config('cache.default');

            throw new RuntimeException("Linker cache store [{$configuredStore}] does not support atomic locks.");
        }

        return $repository
            ->lock(self::lockName($userId, $instance), self::lockLeaseSeconds($userId, $instance))
            ->block(self::lockWaitSeconds(), $callback);
    }

    public static function newId(): string
    {
        return (string) Str::uuid();
    }

    /**
     * @return array{alias: string, state: array, rev: int, created_at: int, renewed_at: int, expires_at: int, absolute_expires_at: int}|null
     */
    public static function read(int $userId, string $instance): ?array
    {
        $record = self::repository()->get(self::key($userId, $instance));

        if (! is_array($record)) {
            return null;
        }

        [$record, $changed] = self::normalize($record);

        if (self::isExpired($record)) {
            self::forget($userId, $instance);

            return null;
        }

        if ($changed) {
            self::persistRecord($userId, $instance, $record);
        }

        return $record;
    }

    public static function create(int $userId, string $instance, string $alias, array $state, int $rev): bool
    {
        $record = self::newRecord($alias, $state, $rev);

        return self::repository()->add(
            self::key($userId, $instance),
            $record,
            Carbon::createFromTimestamp($record['expires_at']),
        );
    }

    public static function update(int $userId, string $instance, string $alias, array $state, int $rev): bool
    {
        $stored = self::repository()->get(self::key($userId, $instance));

        if (! is_array($stored)) {
            return false;
        }

        [$record] = self::normalize($stored);

        if (self::isExpired($record)) {
            self::forget($userId, $instance);

            return false;
        }

        $record['alias'] = $alias;
        $record['state'] = $state;
        $record['rev'] = $rev;
        $record = self::renewRecord($record);

        return self::persistRecord($userId, $instance, $record);
    }

    /**
     * 驗證失敗代表使用者仍在操作。只延長生命週期，不碰狀態或 revision。
     *
     * @return array{alias: string, state: array, rev: int, created_at: int, renewed_at: int, expires_at: int, absolute_expires_at: int}|null
     */
    public static function renew(int $userId, string $instance): ?array
    {
        $record = self::read($userId, $instance);

        if ($record === null) {
            return null;
        }

        $renewed = self::renewRecord($record);

        if ($renewed !== $record) {
            self::persistRecord($userId, $instance, $renewed);
        }

        return $renewed;
    }

    public static function forget(int $userId, string $instance): void
    {
        self::repository()->forget(self::key($userId, $instance));
    }

    /**
     * @return array{alias: string, state: array, rev: int, created_at: int, renewed_at: int, expires_at: int, absolute_expires_at: int}
     */
    protected static function newRecord(string $alias, array $state, int $rev): array
    {
        $now = now()->timestamp;
        $absoluteExpiry = now()->addMinutes(self::maxLifetimeMinutes())->timestamp;

        return [
            'alias' => $alias,
            'state' => $state,
            'rev' => $rev,
            'created_at' => $now,
            'renewed_at' => $now,
            'expires_at' => min(now()->addMinutes(self::idleMinutes())->timestamp, $absoluteExpiry),
            'absolute_expires_at' => $absoluteExpiry,
        ];
    }

    /**
     * @param  array<string, mixed>  $record
     * @return array{0: array{alias: string, state: array, rev: int, created_at: int, renewed_at: int, expires_at: int, absolute_expires_at: int}, 1: bool}
     */
    protected static function normalize(array $record): array
    {
        $normalized = $record;
        $now = now()->timestamp;
        $createdAt = self::timestamp($record['created_at'] ?? null, $now);
        $absoluteExpiry = self::timestamp(
            $record['absolute_expires_at'] ?? null,
            Carbon::createFromTimestamp($createdAt)->addMinutes(self::maxLifetimeMinutes())->timestamp,
        );

        $normalized['alias'] = (string) ($record['alias'] ?? '');
        $normalized['state'] = is_array($record['state'] ?? null) ? $record['state'] : [];
        $normalized['rev'] = (int) ($record['rev'] ?? 0);
        $normalized['created_at'] = $createdAt;
        $normalized['renewed_at'] = self::timestamp($record['renewed_at'] ?? null, $createdAt);
        $normalized['expires_at'] = self::timestamp(
            $record['expires_at'] ?? null,
            min(now()->addMinutes(self::idleMinutes())->timestamp, $absoluteExpiry),
        );
        $normalized['absolute_expires_at'] = $absoluteExpiry;

        return [$normalized, $normalized !== $record];
    }

    protected static function timestamp(mixed $value, int $fallback): int
    {
        return is_numeric($value) ? (int) $value : $fallback;
    }

    /** @param array{expires_at: int, absolute_expires_at: int} $record */
    protected static function isExpired(array $record): bool
    {
        $now = now()->timestamp;

        return $now >= $record['expires_at'] || $now >= $record['absolute_expires_at'];
    }

    /**
     * @template T of array{renewed_at: int, expires_at: int, absolute_expires_at: int}
     *
     * @param  T  $record
     * @return T
     */
    protected static function renewRecord(array $record): array
    {
        $now = now()->timestamp;

        if ($now - $record['renewed_at'] < self::renewIntervalSeconds()) {
            return $record;
        }

        $record['renewed_at'] = $now;
        $record['expires_at'] = min(
            now()->addMinutes(self::idleMinutes())->timestamp,
            $record['absolute_expires_at'],
        );

        return $record;
    }

    /**
     * @param  array{expires_at: int}  $record
     */
    protected static function persistRecord(int $userId, string $instance, array $record): bool
    {
        return self::repository()->put(
            self::key($userId, $instance),
            $record,
            Carbon::createFromTimestamp($record['expires_at']),
        );
    }
}
