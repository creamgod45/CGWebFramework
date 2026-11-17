<?php

use App\Providers\AppServiceProvider;
use App\Providers\ComponentServiceProvider;
use App\Providers\Filament\AdminPanelProvider;
use App\Providers\LinkerServiceProvider;

return [
    AppServiceProvider::class,
    ComponentServiceProvider::class,
    // Linker 的兩張註冊表（元件別名 + 動作），自己一個 provider 方便稽核
    LinkerServiceProvider::class,
    AdminPanelProvider::class,
];
