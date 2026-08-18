<?php

namespace App\Http\Controllers;

use App\Http\Requests\RenderBladeRequest;
use App\Support\MenuContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;

/**
 * 依需求即時渲染 Blade 片段。
 *
 * 兩道關卡：
 *   1. name 必須是用了 CanRenderCallSafely 的 Controller（ViewControllerCallableRule）
 *      — 白名單是「能力」而不是路徑，杜絕任意 view 渲染
 *   2. key 是存在 session 的一次性 token（ValidatorRenderBladeCSRF）
 *      — 獨立於 Laravel CSRF，用完即換
 */
class RenderBladeController extends Controller
{
    /** session 欄位名 */
    public static function key(): string
    {
        return Session::getName().'_render_before';
    }

    /** 目前的 token，沒有就開一個 */
    public static function token(): string
    {
        $token = Session::get(self::key());

        return is_string($token) && $token !== '' ? $token : self::regen();
    }

    /** 頁面渲染前呼叫，確保 token 存在 */
    public static function renderBefore(): string
    {
        return self::token();
    }

    /** 換一組新 token */
    public static function regen(): string
    {
        $value = Str::random(64);

        Session::put(self::key(), $value);

        return $value;
    }

    /** 定值比對，避免比對耗時洩漏 token 內容 */
    public static function validateValue($value): bool
    {
        $expected = Session::get(self::key());

        if (! is_string($expected) || ! is_string($value) || $expected === '') {
            return false;
        }

        return hash_equals($expected, $value);
    }

    public function renderBlade(RenderBladeRequest $request): JsonResponse
    {
        $validated = $request->validated();

        // 讓片段知道自己代表哪一頁。實際處理請求的路由是 renderBlade，
        // 不設的話選單的 isActive 一律算成 false
        MenuContext::fromUrl($validated['url'] ?? null);

        /** @var object $controller */
        $controller = app($validated['name']);

        $view = $controller->renderCallSafely(
            $validated['params'] ?? [],
            $validated['method'],
        );

        return response()->json([
            'method' => $validated['method'],
            'name' => $validated['name'],
            'target' => $validated['target'] ?? null,
            'html' => $view->render(),
            // 一次性：用掉就換，回傳新的讓前端接手
            'key' => self::regen(),
        ]);
    }
}
