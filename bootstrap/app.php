<?php

use App\Http\Middleware\CompressHtmlResponse;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands()
    ->withMiddleware(function (Middleware $middleware): void {
        // 前方代理（ingress、Cloudflare）以 HTTPS 進來時，讓 Laravel 知道原本是 HTTPS，
        // 產生的網址與 secure cookie 才正確。只信 X-Forwarded-Proto，跟原本 nginx
        // 依這個標頭設 HTTPS=on 的範圍一樣；X-Forwarded-For / Host 不信任
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_PROTO);

        // append：確保排在 StartSession 之後才讀得到 session
        $middleware->web(append: [
            SetLocale::class,

            // 壓掉整頁回應的 HTML 縮排。放最後 —— 它要處理的是
            // 前面所有中介層都跑完之後的最終內容
            CompressHtmlResponse::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
