<?php

namespace Cg\ComponentFramework\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Throwable;

/**
 * 「這個片段代表哪一頁」。
 *
 * 走 render-blade 時實際處理請求的路由是 renderBlade 本身，
 * Route::is('customer.*') 一律 false —— 選單的 isActive 就會全部不亮。
 *
 * 所以由前端把目標網址一併送來，這裡反解成路由名稱，
 * 選單改用這個 context 判斷而不是當前請求。
 *
 * 沒設定時（一般導頁）自動退回 Route::currentRouteName()，
 * 兩條路徑共用同一份選單程式碼。
 */
class MenuContext
{
    protected static ?string $routeName = null;

    protected static array $parameters = [];

    protected static ?string $url = null;

    /**
     * 從目標網址反解路由。
     *
     * $url 是不可信輸入，但只用來決定選單要亮哪一項 ——
     * 最壞情況是亮錯，不會洩漏資料。仍然只取 path，丟掉 host 與 query。
     */
    public static function fromUrl(?string $url): void
    {
        self::reset();

        if (blank($url)) {
            return;
        }

        $path = parse_url($url, PHP_URL_PATH) ?: '/';

        try {
            // match() 會順便 bind 參數，但值是字串而非模型（沒有跑 route model binding）
            $route = Route::getRoutes()->match(Request::create($path, 'GET'));

            self::$routeName = $route->getName();
            self::$parameters = $route->parameters();
            self::$url = $path;
        } catch (Throwable) {
            // 對不到路由就當作沒設定，退回當前請求
            self::reset();
        }
    }

    public static function reset(): void
    {
        self::$routeName = null;
        self::$parameters = [];
        self::$url = null;
    }

    public static function routeName(): ?string
    {
        return self::$routeName ?? Route::currentRouteName();
    }

    /** 取代 Route::is()：優先看 context，沒有才看當前請求 */
    public static function is(string ...$patterns): bool
    {
        $name = self::routeName();

        return $name !== null && Str::is($patterns, $name);
    }

    /** 路由參數。render-blade 路徑拿到的是字串，一般導頁是綁定後的模型 */
    public static function parameters(): array
    {
        return self::$routeName !== null
            ? self::$parameters
            : (Route::current()?->parameters() ?? []);
    }

    /** 目前這一頁的網址 */
    public static function url(): string
    {
        return self::$url ?? url()->current();
    }
}
