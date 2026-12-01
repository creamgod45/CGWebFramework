<?php

namespace Cg\ComponentFramework\Http\Controllers;

use Illuminate\Http\JsonResponse;

/**
 * 補發一個 render-blade 一次性 token。
 *
 * 給「上一頁」用：瀏覽器從 HTTP cache 還原的舊 HTML，<meta name="render-token">
 * 早在第一次載入時就被 @renderAuto 用掉了；從 bfcache 還原的頁面，手上的
 * token 也可能已經被其他分頁擠出池子（POOL 只留最近 16 個）。
 * 前端（resources/js/renderToken.js）偵測到歷史導覽時先打這支換新的，
 * 再跑 renderBladeAuto。
 *
 * 跟載入一次整頁一樣只是往池子放一個 token，不放寬任何驗證：
 * 走 web 群組的 CSRF，token 用完照樣作廢，池子大小照舊。
 */
class RenderTokenController extends Controller
{
    public function __invoke(): JsonResponse
    {
        abort_unless((bool) config('app.render_blade'), 404);

        return response()
            ->json(['key' => RenderBladeController::issue()])
            ->header('Cache-Control', 'no-store, private');
    }
}
