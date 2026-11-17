<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// 中斷 / 斷線留下的上傳暫存檔，abort 端點清不到的由這裡兜底
Schedule::command('filedrop:prune')->hourly();
