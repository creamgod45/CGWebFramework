<?php

use App\Providers\AppServiceProvider;
use App\Providers\LinkerServiceProvider;

return [
    AppServiceProvider::class,
    // Linker 的兩張註冊表（元件別名 + 動作），自己一個 provider 方便稽核
    LinkerServiceProvider::class,
];
