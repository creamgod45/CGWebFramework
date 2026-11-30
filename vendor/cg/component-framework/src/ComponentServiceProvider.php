<?php

namespace Cg\ComponentFramework;

use Cg\ComponentFramework\Component\Catalog\BuiltinComponents;
use Cg\ComponentFramework\Component\Catalog\ComponentCatalog;
use Cg\ComponentFramework\Component\Chart\ChartDriverManager;
use Cg\ComponentFramework\Console\Commands\ComponentListCommand;
use Illuminate\Support\ServiceProvider;

final class ComponentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/cg-components.php', 'cg-components');
        $this->app->singleton(ComponentCatalog::class);
        $this->app->alias(ComponentCatalog::class, 'cg.component-catalog');
        $this->app->singleton(ChartDriverManager::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views/component', 'cg-component');
        $this->loadViewsFrom(__DIR__.'/../resources/views/schema', 'cg-schema');
        $this->loadViewsFrom(__DIR__.'/../resources/views/page', 'cg-page');
        $this->loadViewsFrom(__DIR__.'/../resources/views/cluster', 'cg-cluster');

        $catalog = $this->app->make(ComponentCatalog::class);
        $catalog->registerMany(BuiltinComponents::definitions());
        $catalog->registerMany(config('cg-components.extensions', []));

        if ($this->app->runningInConsole()) {
            $this->commands([ComponentListCommand::class]);

            $this->publishes([
                __DIR__.'/../config/cg-components.php' => config_path('cg-components.php'),
            ], 'cg-component-config');

            $this->publishes([
                __DIR__.'/../resources/views/component' => resource_path('views/vendor/cg-component'),
                __DIR__.'/../resources/views/schema' => resource_path('views/vendor/cg-schema'),
                __DIR__.'/../resources/views/page' => resource_path('views/vendor/cg-page'),
                __DIR__.'/../resources/views/cluster' => resource_path('views/vendor/cg-cluster'),
            ], 'cg-component-views');

            // Linker messages use the application's `linker.*` keys; publish to customise.
            $this->publishes([
                __DIR__.'/../lang' => lang_path(),
            ], 'cg-component-lang');
        }
    }
}
