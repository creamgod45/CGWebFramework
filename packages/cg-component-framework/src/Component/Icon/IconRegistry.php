<?php

namespace Cg\ComponentFramework\Component\Icon;

use InvalidArgumentException;

/**
 * SVG 能力白名單。Icon 只接受名稱，不讓業務資料直接塞任意 SVG markup。
 */
final class IconRegistry
{
    /** @var array<string, array{viewBox: string, paths: array<int, string>}> */
    private static array $custom = [];

    /** @var array<string, array{viewBox: string, paths: array<int, string>}> */
    private const BUILT_INS = [
        'check' => [
            'viewBox' => '0 0 24 24',
            'paths' => ['M5 12.5l4 4L19 6.5'],
        ],
        'chevron-down' => [
            'viewBox' => '0 0 24 24',
            'paths' => ['m6 9 6 6 6-6'],
        ],
        'chevron-right' => [
            'viewBox' => '0 0 24 24',
            'paths' => ['m9 18 6-6-6-6'],
        ],
        'copy' => [
            'viewBox' => '0 0 24 24',
            'paths' => ['M9 9h10v10H9z', 'M5 15V5h10'],
        ],
        'grip' => [
            'viewBox' => '0 0 24 24',
            'paths' => ['M9 6h.01', 'M15 6h.01', 'M9 12h.01', 'M15 12h.01', 'M9 18h.01', 'M15 18h.01'],
        ],
        'search' => [
            'viewBox' => '0 0 24 24',
            'paths' => ['m21 21-4.35-4.35', 'M19 11a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z'],
        ],
        'menu' => [
            'viewBox' => '0 0 24 24',
            'paths' => ['M4 6h16', 'M4 12h16', 'M4 18h16'],
        ],
        'info' => [
            'viewBox' => '0 0 24 24',
            'paths' => ['M12 16v-4', 'M12 8h.01', 'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z'],
        ],
        'warning' => [
            'viewBox' => '0 0 24 24',
            'paths' => ['M12 9v4', 'M12 17h.01', 'M10.3 3.7 2.6 17a2 2 0 0 0 1.7 3h15.4a2 2 0 0 0 1.7-3L13.7 3.7a2 2 0 0 0-3.4 0Z'],
        ],
        'x' => [
            'viewBox' => '0 0 24 24',
            'paths' => ['M6 6l12 12', 'M18 6 6 18'],
        ],
        'user' => [
            'viewBox' => '0 0 24 24',
            'paths' => ['M20 21a8 8 0 0 0-16 0', 'M12 13a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z'],
        ],
        'image' => [
            'viewBox' => '0 0 24 24',
            'paths' => ['M4 5h16v14H4z', 'm4 16 4-4 3 3 3-3 6 6', 'M15.5 9h.01'],
        ],
        'file' => [
            'viewBox' => '0 0 24 24',
            'paths' => ['M6 2h8l4 4v16H6z', 'M14 2v5h5'],
        ],
        'download' => [
            'viewBox' => '0 0 24 24',
            'paths' => ['M12 3v12', 'm7 10 5 5 5-5', 'M5 21h14'],
        ],
        'audio' => [
            'viewBox' => '0 0 24 24',
            'paths' => ['M9 18V5l10-2v13', 'M9 18a3 3 0 1 1-3-3h3', 'M19 16a3 3 0 1 1-3-3h3'],
        ],
    ];

    /** @param string|array<array-key, mixed> $paths */
    public static function register(string $name, string|array $paths, string $viewBox = '0 0 24 24'): void
    {
        self::assertName($name);
        $paths = array_values(array_filter((array) $paths, fn ($path) => is_string($path) && $path !== ''));

        if ($paths === []) {
            throw new InvalidArgumentException("Icon [{$name}] 至少需要一條 SVG path。");
        }

        if (! preg_match('/^-?\d+(?:\.\d+)?(?:\s+-?\d+(?:\.\d+)?){3}$/', trim($viewBox))) {
            throw new InvalidArgumentException("Icon [{$name}] 的 viewBox 不合法。");
        }

        self::$custom[$name] = compact('viewBox', 'paths');
    }

    /** @return array{viewBox: string, paths: array<int, string>} */
    public static function get(string $name): array
    {
        self::assertName($name);
        $definition = self::$custom[$name] ?? self::BUILT_INS[$name] ?? null;

        if ($definition === null) {
            throw new InvalidArgumentException(
                "沒有註冊的 Icon [{$name}]；可用：".implode(', ', self::names()).'。'
            );
        }

        return $definition;
    }

    /** @return array<int, string> */
    public static function names(): array
    {
        return array_values(array_unique(array_merge(array_keys(self::BUILT_INS), array_keys(self::$custom))));
    }

    public static function flushCustom(): void
    {
        self::$custom = [];
    }

    private static function assertName(string $name): void
    {
        if (! preg_match('/^[a-z][a-z0-9-]*$/', $name)) {
            throw new InvalidArgumentException("Icon 名稱要用 kebab-case：[{$name}]。");
        }
    }
}
