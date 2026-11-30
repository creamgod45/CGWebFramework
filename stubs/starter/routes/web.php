<?php

use Illuminate\Support\Facades\Route;

// 歡迎頁：官方文件入口。開始做自己的網站時可以換掉（見 README「移除歡迎頁」）
Route::view('/', 'welcome')->name('welcome');
