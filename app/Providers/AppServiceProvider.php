<?php

namespace App\Providers;

use App\Http\ViewComposers\CustomerViewComposer;
use App\Http\ViewComposers\MenuViewComposer;
use App\Http\ViewComposers\NoteViewComposer;
use App\Http\ViewComposers\UploadViewComposer;
use App\Http\ViewComposers\UserViewComposer;
use App\Support\TranslationExporter;
use Illuminate\Support\Facades\Blade;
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

        $this->registerBladeDirectives();

        View::composers([
            // Composer 類別 => 對應的 View (可以是字串或陣列)
            //\App\View\Composers\AdminComposer::class => ['admin.index', 'admin.settings'],
            //\App\View\Composers\UserComposer::class => 'user.*',
            UserViewComposer::class => '*',
            MenuViewComposer::class => ['components.layout.menu-bar', 'layouts.base-ui-layout'], // 萬用字元
            UploadViewComposer::class => ['pages.file.index', 'partials.file.list'],
            // list partial 也要綁：render-blade 直接渲染它時不會經過 pages.customer.index
            CustomerViewComposer::class => ['pages.customer.index', 'partials.customer.list'],
            // 同理：render-blade 直接渲染 partial 時不會經過 pages.note.index
            NoteViewComposer::class => ['pages.note.index', 'partials.note.list', 'partials.note.results'],
        ]);
    }

    /**
     * CGEvent / renderBlade 的屬性 directive。
     *
     *   <a href="..." @renderBlade(CustomerController::class, 'page', ['id' => $c->id])>
     *   <div id="x" @renderAuto(CustomerController::class, 'components', ['id' => 3, 'mode' => 'detail'])>
     *   <button @cgEvent('customerDelete', ['url' => $url, 'notify-target' => '#host'])>
     *
     * 直接把參數原封不動轉給 RenderAttributes，所以具名參數也能用：
     *   @renderBlade(CustomerController::class, params: ['id' => 3])
     */
    protected function registerBladeDirectives(): void
    {
        /*
         * 授權邊界。renderBlade 與狀態都不掛 window，頁面唯一的入口是屬性，
         * 所以「哪一塊 DOM 被允許做什麼」也寫在模板上：
         *
         *   <section @renderObject('customerPanel', ['render', 'state:write'])>
         */
        Blade::directive(
            'renderObject',
            fn (string $expression) => "<?php echo \\App\\Support\\RenderAttributes::object({$expression}); ?>"
        );

        Blade::directive(
            'renderBlade',
            fn (string $expression) => "<?php echo \\App\\Support\\RenderAttributes::render({$expression}); ?>"
        );

        Blade::directive(
            'renderAuto',
            fn (string $expression) => "<?php echo \\App\\Support\\RenderAttributes::auto({$expression}); ?>"
        );

        /*
         * 與 renderAuto 相對：伺服器端就地渲染，省掉瀏覽器的第二趟請求。
         * 這個 directive 輸出的是「內容」而不是屬性，所以要放在標籤之間，
         * 不是放在開始標籤裡面。
         *
         *   <div id="detail">
         *       @renderInline(CustomerController::class, ['id' => 3, 'mode' => 'detail'])
         *   </div>
         */
        Blade::directive(
            'renderInline',
            fn (string $expression) => "<?php echo \\App\\Support\\RenderAttributes::inline({$expression}); ?>"
        );

        Blade::directive(
            'cgEvent',
            fn (string $expression) => "<?php echo \\App\\Support\\RenderAttributes::on({$expression}); ?>"
        );

        /*
         * 快速定義上傳元件：
         *   @fileDrop('attachments', fn ($d) => $d->multiple(5)->layout('grid')->manual())
         *
         * 等同 <x-forms.file-drop :builder="..." />，但少一層元件解析。
         */
        Blade::directive('fileDrop', function (string $expression) {
            return "<?php echo view('components.forms.file-drop', ["
                ."'builder' => \\App\\Support\\FileDrop\\FileDropBuilder::make({$expression}),"
                ."'attributes' => new \\Illuminate\\View\\ComponentAttributeBag,"
                ."])->render(); ?>";
        });
    }
}
