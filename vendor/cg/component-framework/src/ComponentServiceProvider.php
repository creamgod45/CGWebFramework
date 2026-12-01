<?php

namespace Cg\ComponentFramework;

use Cg\ComponentFramework\Component\Catalog\BuiltinComponents;
use Cg\ComponentFramework\Component\Catalog\ComponentCatalog;
use Cg\ComponentFramework\Component\Chart\ChartDriverManager;
use Cg\ComponentFramework\Console\Commands\ComponentListCommand;
use Cg\ComponentFramework\Console\Commands\LinkerListCommand;
use Cg\ComponentFramework\Console\Commands\MakeLinkerActionCommand;
use Cg\ComponentFramework\Console\Commands\MakeLinkerCommand;
use Cg\ComponentFramework\Support\Linker\LinkerAction;
use Cg\ComponentFramework\Support\Linker\LinkerBladeComponentAttributes;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

final class ComponentServiceProvider extends ServiceProvider
{
    /**
     * Built-in Linker actions: what the server may ask the browser to do. The
     * browser side lives in resources/js/linker/actions.js of this package;
     * applications add their own in app/Providers/LinkerServiceProvider.php and
     * resources/js/linker/actions.js (php artisan make:linker-action).
     */
    public const BUILTIN_ACTIONS = [
        'dom.scrollTo' => ['target' => 'string'],
        'dom.class' => ['target' => 'string', 'class' => 'string', 'on' => 'bool?'],
        'form.focus' => ['target' => 'string'],
        'form.reset' => ['target' => 'string?'],
        'state.set' => ['scope' => 'string', 'key' => 'string', 'value' => 'mixed'],
        'state.clear' => ['scope' => 'string'],
        'render.fragment' => ['target' => 'string', 'name' => 'string', 'params' => 'array?', 'fresh' => 'bool?'],
        'render.page' => ['name' => 'string', 'params' => 'array?', 'url' => 'string?'],
        'dom.repeat' => ['items' => 'array', 'ref' => 'string?', 'mode' => 'string?'],
        'ui.toast' => ['level' => 'string', 'message' => 'string'],
        'ui.confirm' => [
            'message' => 'string',
            'title' => 'string?',
            'label' => 'string?',
            'target' => 'string?',
            'level' => 'string?',
            'destructive' => 'bool?',
        ],
    ];

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/cg-components.php', 'cg-components');
        $this->mergeConfigFrom(__DIR__.'/../config/linker.php', 'linker');
        $this->app->singleton(ComponentCatalog::class);
        $this->app->alias(ComponentCatalog::class, 'cg.component-catalog');
        $this->app->singleton(ChartDriverManager::class);

        // renderBlade switches read from config('app.*'); a fresh Laravel app has
        // none of them, so supply defaults the application can override.
        foreach (['render_blade' => true, 'render_blade_fingerprint' => true, 'minify_html' => false] as $key => $default) {
            if (! $this->app['config']->has('app.'.$key)) {
                $this->app['config']->set('app.'.$key, $default);
            }
        }
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views/component', 'cg-component');
        $this->loadViewsFrom(__DIR__.'/../resources/views/schema', 'cg-schema');
        $this->loadViewsFrom(__DIR__.'/../resources/views/page', 'cg-page');
        $this->loadViewsFrom(__DIR__.'/../resources/views/cluster', 'cg-cluster');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        $catalog = $this->app->make(ComponentCatalog::class);
        $catalog->registerMany(BuiltinComponents::definitions());
        $catalog->registerMany(config('cg-components.extensions', []));

        LinkerAction::defineMany(self::BUILTIN_ACTIONS);
        $this->registerBladeDirectives();

        if ($this->app->runningInConsole()) {
            $this->commands([
                ComponentListCommand::class,
                LinkerListCommand::class,
                MakeLinkerCommand::class,
                MakeLinkerActionCommand::class,
            ]);

            $this->publishes([
                __DIR__.'/../config/cg-components.php' => config_path('cg-components.php'),
            ], 'cg-component-config');

            $this->publishes([
                __DIR__.'/../config/linker.php' => config_path('linker.php'),
            ], 'cg-linker-config');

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

            // make:linker / make:linker-action prefer a project-level stubs/ copy.
            $this->publishes([
                __DIR__.'/../stubs' => base_path('stubs'),
            ], 'cg-linker-stubs');
        }
    }

    private function registerBladeDirectives(): void
    {
        // Lets @linkerBind([...]) be written inside <x-*> component tags.
        $componentAttributes = new LinkerBladeComponentAttributes;
        Blade::prepareStringsForCompilationUsing($componentAttributes->prepare(...));
        Blade::precompiler($componentAttributes->restore(...));

        $directives = [
            // Authorisation boundary: <section @renderObject('panel', ['render', 'state:write'])>
            'renderObject' => 'RenderAttributes::object',
            'renderBlade' => 'RenderAttributes::render',
            'renderAuto' => 'RenderAttributes::auto',
            // Outputs content, not attributes: place it between tags.
            'renderInline' => 'RenderAttributes::inline',
            'cgEvent' => 'RenderAttributes::on',
            'modal' => 'ModalAttributes::modal',
            'modalOpen' => 'ModalAttributes::open',
            'modalClose' => 'ModalAttributes::close',
            // Mount point; creates a server-side instance, so once per container.
            'linker' => 'Linker\\LinkerAttributes::mount',
            'linkerBind' => 'Linker\\LinkerAttributes::bind',
            'linkerRefSeed' => 'Linker\\LinkerAttributes::refSeed',
        ];

        foreach ($directives as $name => $method) {
            Blade::directive(
                $name,
                fn (string $expression) => "<?php echo \\Cg\\ComponentFramework\\Support\\{$method}({$expression}); ?>"
            );
        }

        /*
         * Endpoint wiring for renderBlade / Linker:
         *
         *   <html lang="…" @cgEndpoints>     tells the browser which meta to read
         *   <head> … @cgRuntime …</head>     render token + endpoint URLs
         */
        Blade::directive('cgEndpoints', fn () => '<?php echo \\Cg\\ComponentFramework\\Support\\SiteEndpoints::htmlAttribute(); ?>');
        Blade::directive('cgRuntime', fn () => '<?php echo \\Cg\\ComponentFramework\\Support\\SiteEndpoints::headTags(); ?>');
    }
}
