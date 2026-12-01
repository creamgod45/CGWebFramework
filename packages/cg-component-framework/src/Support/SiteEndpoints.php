<?php

namespace Cg\ComponentFramework\Support;

use Cg\ComponentFramework\Http\Controllers\RenderBladeController;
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
        // 路由快取是在沒有 key 的環境建出來的話，前綴會是佔位值：直接報錯，不要默默上線
        if (! str_starts_with(route('renderBlade', absolute: false), '/'.self::prefix().'/')) {
            throw new RuntimeException('路由前綴與目前 APP_KEY 不符：請在設定 APP_KEY 之後重建路由快取。');
        }

        return json_encode([
            'r' => route('renderBlade'),
            't' => route('renderBlade.token'),
            'l' => route('linker.call'),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /**
     * <html> 上的屬性（含開頭空白）：告訴前端要讀哪一個 meta。
     * renderBlade 關閉時不輸出 —— 前端讀不到設定就不會去打端點。
     */
    public static function htmlAttribute(): string
    {
        if (! config('app.render_blade')) {
            return '';
        }

        return ' data-cg-endpoints="'.e(self::metaName()).'"';
    }

    /**
     * <head> 裡的兩個 meta：一次性 render token 與端點網址。
     * 與 layouts/base-ui-layout.blade.php 手寫的那兩行相同，給套件使用者一行搞定。
     */
    public static function headTags(): string
    {
        if (! config('app.render_blade')) {
            return '';
        }

        return '<meta name="render-token" content="'.e(RenderBladeController::renderBefore()).'">'."\n"
            .'<meta name="'.e(self::metaName()).'" content="'.e(self::metaPayload()).'">';
    }

    protected static function derive(string $purpose, ?string $key): string
    {
        $key ??= (string) config('app.key');

        if ($key === '') {
            // 映像建置（package:discover）與 entrypoint 的 key:generate 都是在
            // 還沒有 APP_KEY 時載入路由；這些 console 情境不會對外服務，用佔位值放行。
            if (app()->runningInConsole()) {
                return str_repeat('0', 16);
            }

            throw new RuntimeException('APP_KEY 未設定，無法衍生網站專屬端點前綴。');
        }

        return substr(hash_hmac('sha256', $purpose, $key), 0, 16);
    }
}
