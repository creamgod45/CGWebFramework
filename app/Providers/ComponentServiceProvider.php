<?php

namespace App\Providers;

use App\Component\Catalog\BuiltinComponents;
use App\Component\Catalog\ComponentCatalog;
use App\Component\Chart\ChartDriverManager;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/** 註冊與 PHP 類別共置的框架 Blade views。 */
class ComponentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ComponentCatalog::class);
        $this->app->alias(ComponentCatalog::class, 'cg.component-catalog');
        $this->app->singleton(ChartDriverManager::class);
    }

    public function boot(): void
    {
        View::addNamespace('cg-component', app_path('Component'));
        View::addNamespace('cg-schema', app_path('Schema'));
        View::addNamespace('cg-page', app_path('Page'));
        View::addNamespace('cg-cluster', app_path('Cluster'));

        $catalog = $this->app->make(ComponentCatalog::class);
        $catalog->registerMany(BuiltinComponents::definitions());
        $catalog->registerMany(config('cg-components.extensions', []));
    }
}
