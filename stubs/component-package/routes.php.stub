<?php

use Cg\ComponentFramework\Http\Controllers\LinkerController;
use Cg\ComponentFramework\Http\Controllers\RenderBladeController;
use Cg\ComponentFramework\Http\Controllers\RenderTokenController;
use Cg\ComponentFramework\Http\Controllers\StatelessLinkerController;
use Cg\ComponentFramework\Http\Middleware\CaptureLinkerDumps;
use Cg\ComponentFramework\Support\Linker\StatelessLinkerToken;
use Cg\ComponentFramework\Support\SiteEndpoints;
use Illuminate\Support\Facades\Route;

/*
 * renderBlade 與 Linker 的端點。前端從 <html data-cg-endpoints> 指到的 meta 讀網址
 * （見 SiteEndpoints::metaPayload()），所以路徑可以帶網站專屬的前綴。
 *
 * 前綴從 APP_KEY 衍生，只是降低盲掃命中率；授權照舊由一次性 token、CSRF、
 * 登入（Linker 端點要求已登入）與元件上的 #[Authorize] / policy 負責。
 */
Route::middleware('web')->group(function () {
    $prefix = SiteEndpoints::prefix();

    // POST：會消耗並輪替 session 內的一次性 token，不是冪等操作
    Route::post("/{$prefix}/render", [RenderBladeController::class, 'renderBlade'])->name('renderBlade');

    // 上一頁還原的頁面手上是用過的 token，先換一個新的（resources/js/renderToken.js）
    Route::post("/{$prefix}/render/token", RenderTokenController::class)
        ->middleware('throttle:60,1')
        ->name('renderBlade.token');

    // Linker：整個機制只有這兩條路由。新增業務不開新路由，而是在元件上加一個 #[Computable]
    Route::post("/{$prefix}/linker", LinkerController::class)
        ->middleware(['throttle:120,1', CaptureLinkerDumps::class])
        ->name('linker.call');

    Route::post("/{$prefix}/linker/stateless/{alias}/call", StatelessLinkerController::class)
        ->middleware(['throttle:120,1', CaptureLinkerDumps::class])
        ->name(StatelessLinkerToken::ROUTE_NAME);
});
