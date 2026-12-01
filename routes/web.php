<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

includeFile('auth.php', __DIR__);

// 歡迎頁：官方文件入口。開始做自己的網站時可以換掉（見 README「移除歡迎頁」）
Route::view('/', 'welcome')->name('welcome');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard/{page?}', [DashboardController::class, 'index'])->name('dashboard');
});
