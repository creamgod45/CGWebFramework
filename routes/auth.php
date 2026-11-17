<?php

use App\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

Route::get('logout', [AuthController::class, 'logout'])->name('logout');

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthController::class, 'login'])->name('login');
    Route::post('login', [AuthController::class, 'logging'])->name('logging')
        ->middleware(app()->isProduction() ? 'throttle:6,1' : 'throttle:60,1');
    Route::get('register', [AuthController::class, 'register'])->name('register');
    Route::post('register', [AuthController::class, 'registering'])->name('registering')
        ->middleware(app()->isProduction() ? 'throttle:1,10' : 'throttle:20,1');
});

Route::middleware('auth')->group(function () {
    // 提示頁：未驗證時被 verified 中介層導到這裡
    Route::get('email/verify', [AuthController::class, 'verifyNotice'])
        ->name('verification.notice');

    // 信件裡的連結。signed 中介層負責驗簽，缺這條路由的話
    // VerifyEmail 在組網址時就會丟 RouteNotFoundException
    Route::get('email/verify/{id}/{hash}', [AuthController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    // callout 動作按鈕的目標：示範帶 url 的動作會以 POST + CSRF 送出
    Route::post('verification/send', [AuthController::class, 'resendVerification'])
        ->middleware('throttle:3,1')
        ->name('verification.send');
});
