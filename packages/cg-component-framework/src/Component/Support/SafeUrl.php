<?php

namespace Cg\ComponentFramework\Component\Support;

final class SafeUrl
{
    /** 一般導覽連結：允許站內相對網址與常見安全 scheme。 */
    public static function link(?string $url): bool
    {
        return self::matches($url, ['http', 'https', 'mailto', 'tel']);
    }

    /** 媒體來源不允許 mailto、tel、data 或 javascript。 */
    public static function media(?string $url): bool
    {
        return self::http($url);
    }

    /** Form submission：只允許站內相對網址與 HTTP(S) endpoint。 */
    public static function form(?string $url): bool
    {
        return self::http($url);
    }

    /** 只允許相對網址與 HTTP(S)，供 action、排序、分頁等站內互動使用。 */
    public static function http(?string $url): bool
    {
        return self::matches($url, ['http', 'https']);
    }

    /** @param array<int, string> $schemes */
    private static function matches(?string $url, array $schemes): bool
    {
        if ($url === null || $url === '') {
            return true;
        }

        // 瀏覽器會先正規化前置空白與反斜線；伺服器若不先拒絕，可能把
        // 看似相對網址的值解讀成另一個 scheme 或 protocol-relative URL。
        if ($url !== trim($url)
            || preg_match('/[\x00-\x20\x7F]/', $url)
            || str_contains($url, '\\')) {
            return false;
        }

        // /path、//cdn.example.com、#anchor、?page=2、相對檔名。
        if (str_starts_with($url, '/')
            || str_starts_with($url, '#')
            || str_starts_with($url, '?')
            || parse_url($url, PHP_URL_SCHEME) === null) {
            return true;
        }

        $scheme = parse_url($url, PHP_URL_SCHEME);

        return is_string($scheme) && in_array(strtolower($scheme), $schemes, true);
    }
}
