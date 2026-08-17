<?php

namespace App\Providers;

use App\Http\ViewComposers\CustomerViewComposer;
use App\Http\ViewComposers\MenuViewComposer;
use App\Http\ViewComposers\UploadViewComposer;
use App\Http\ViewComposers\UserViewComposer;
use App\Support\TranslationExporter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // 單例：cache 內容在單次請求 / 單次指令內只讀一次
        $this->app->singleton(TranslationExporter::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // 掛進 optimize / optimize:clear
        $this->optimizes(
            optimize: 'lang:cache',
            clear: 'lang:clear',
            key: 'lang',
        );

        View::composers([
            // Composer 類別 => 對應的 View (可以是字串或陣列)
            //\App\View\Composers\AdminComposer::class => ['admin.index', 'admin.settings'],
            //\App\View\Composers\UserComposer::class => 'user.*',
            CustomerViewComposer::class => 'pages.customer.index',
            UserViewComposer::class => '*',
            MenuViewComposer::class => ['components.layout.menu-bar', 'layouts.base-ui-layout'], // 萬用字元
            UploadViewComposer::class => ['pages.file.index'],
        ]);
    }
}
