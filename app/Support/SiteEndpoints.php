<?php

namespace App\Support;

use RuntimeException;

/**
 * 網站專屬、穩定的端點前綴與 meta 名稱。
 *
 * 從 APP_KEY 搭配「用途字串」衍生（HMAC-SHA256 取前段），同一把 key 永遠得到
 * 同一個值，不同 key 得到不同值；多台伺服器只要 APP_KEY 一致就一致，
 * 路由快取、config 快取也不受影響。
 *
 * 這只是降低通用掃描腳本盲掃命中率的措施，不是授權機制：
 * 登入、CSRF、一次性 token、限流、簽章全部照舊。
 */
class SiteEndpoints
{
    public const PURPOSE_PREFIX = 'cg:endpoint-prefix:v1';

    public const PURPOSE_META = 'cg:endpoint-meta:v1';

    /** 路由前綴（不含開頭斜線） */
    public static function prefix(?string $key = null): string
    {
        return self::derive(self::PURPOSE_PREFIX, $key);
    }

    /** 合併端點設定的 <meta name> */
    public static function metaName(?string $key = null): string
    {
        return 'm-'.self::derive(self::PURPOSE_META, $key);
    }

    /**
     * 單一 JSON meta 的內容。欄位用短代碼：
     * r = render、t = render token、l = linker。
     */
    public static function metaPayload(): string
    {
        return json_encode([
            'r' => route('renderBlade'),
            't' => route('renderBlade.token'),
            'l' => route('linker.call'),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    protected static function derive(string $purpose, ?string $key): string
    {
        $key ??= (string) config('app.key');

        if ($key === '') {
            throw new RuntimeException('APP_KEY 未設定，無法衍生網站專屬端點前綴。');
        }

        return substr(hash_hmac('sha256', $purpose, $key), 0, 16);
    }
}
