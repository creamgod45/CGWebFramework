<?php

return [
    App\Providers\AppServiceProvider::class,
    App\Providers\ComponentServiceProvider::class,
    // Linker 的兩張註冊表（元件別名 + 動作），自己一個 provider 方便稽核
    App\Providers\LinkerServiceProvider::class,
    App\Providers\Filament\AdminPanelProvider::class,
];
