<?php

namespace Cg\ComponentFramework\Support\Linker;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * Stateless Linker transport capability.
 *
 * Authentication, CSRF, component mode, referer, and method authorization remain
 * separate request checks. This signature only binds transport scope and lifetime.
 */
final class StatelessLinkerToken
{
    public const ROUTE_NAME = 'linker.stateless.call';

    public static function issue(string $alias, int $userId): string
    {
        $absoluteExpiresAt = now()->addMinutes(self::maxLifetimeMinutes())->getTimestamp();

        return self::signedUrl($alias, $userId, $absoluteExpiresAt);
    }

    public static function renew(string $alias, int $userId, int $absoluteExpiresAt): ?string
    {
        if ($absoluteExpiresAt <= now()->getTimestamp()) {
            return null;
        }

        return self::signedUrl($alias, $userId, $absoluteExpiresAt);
    }

    protected static function signedUrl(string $alias, int $userId, int $absoluteExpiresAt): string
    {
        $expiresAt = min(
            now()->addMinutes(self::idleMinutes())->getTimestamp(),
            $absoluteExpiresAt,
        );

        return URL::temporarySignedRoute(
            self::ROUTE_NAME,
            Carbon::createFromTimestamp($expiresAt),
            [
                'alias' => $alias,
                'user' => $userId,
                'absolute_expires_at' => $absoluteExpiresAt,
            ],
        );
    }

    protected static function idleMinutes(): int
    {
        return max(1, (int) config('linker.stateless.idle_minutes', 30));
    }

    protected static function maxLifetimeMinutes(): int
    {
        return max(1, (int) config('linker.stateless.max_lifetime_minutes', 480));
    }
}
