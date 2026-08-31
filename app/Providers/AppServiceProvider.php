<?php

namespace App\Providers;

use App\Http\ViewComposers\CustomerViewComposer;
use App\Http\ViewComposers\IssueViewComposer;
use App\Http\ViewComposers\MenuViewComposer;
use App\Http\ViewComposers\NoteViewComposer;
use App\Http\ViewComposers\TicketViewComposer;
use App\Http\ViewComposers\UploadViewComposer;
use App\Http\ViewComposers\UserViewComposer;
use App\Support\TranslationExporter;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Pagination\Paginator;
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
        $this->registerLinker();
        $this->registerPagination();
        $this->registerRealUserMonitoring();

        View::composers([
            // Composer 類別 => 對應的 View (可以是字串或陣列)
            //\App\View\Composers\AdminComposer::class => ['admin.index', 'admin.settings'],
            //\App\View\Composers\UserComposer::class => 'user.*',
            UserViewComposer::class => '*',
            MenuViewComposer::class => ['components.layout.menu-bar', 'layouts.base-ui-layout'], // 萬用字元
            UploadViewComposer::class => ['pages.file.index', 'partials.file.list'],
            // list partial 也要綁：render-blade 直接渲染它時不會經過 pages.customer.index
            CustomerViewComposer::class => ['pages.customer.index', 'partials.customer.list', 'partials.customer.results'],
            // 同理：render-blade 直接渲染 partial 時不會經過 pages.note.index
            NoteViewComposer::class => ['pages.note.index', 'partials.note.list', 'partials.note.results'],
            // 問題單：使用者端與管理端各一個 composer，資料範圍不同
            /*
             * partials.ticket.form 不在清單裡：開單精靈的資料全部來自 enum，
             * 綁上去只會讓每次重畫精靈都多跑一次列表的分頁查詢。
             */
            TicketViewComposer::class => [
                'pages.ticket.index', 'partials.ticket.list', 'partials.ticket.results',
            ],
            IssueViewComposer::class => [
                'pages.issue.index', 'partials.issue.list', 'partials.issue.results', 'partials.issue.form',
            ],
            \App\Http\ViewComposers\IssueAdminViewComposer::class => [
                'pages.admin.issue.index', 'partials.admin.issue.table', 'partials.admin.issue.rows',
            ],
        ]);
    }

    /**
     * OpenObserve RUM：Filament 面板的頁面不走 layouts/*，
     * 所以另外掛在 panel 的 HEAD_END render hook 上。
     * 一般頁面的注入點在 layouts/app 與 layouts/base-ui-layout。
     */
    protected function registerRealUserMonitoring(): void
    {
        if (! config('rum.enabled') || blank(config('rum.client_token'))) {
            return;
        }

        FilamentView::registerRenderHook(
            PanelsRenderHook::HEAD_END,
            fn (): ViewContract => view('observability.rum'),
        );
    }

    /**
     * Linker：元件別名表 + 動作註冊表。
     *
     * 兩張表就是這套機制的全部攻擊面：
     *   - 別名表 = 前端能呼叫哪些元件（方法還要另外標 #[Computable]）
     *   - 動作表 = 伺服器最多能叫瀏覽器做什麼
     * 集中在這裡，稽核時看一個檔案就夠。
     */
    protected function registerLinker(): void
    {
        $registry = \App\Support\Linker\LinkerRegistry::class;

        $registry::register('customer', \App\Http\LinkerComponents\CustomerLinker::class);
        $registry::register('issue', \App\Http\LinkerComponents\IssueLinker::class);
        $registry::register('issueAdmin', \App\Http\LinkerComponents\IssueAdminLinker::class);
        $registry::register('ticket', \App\Http\LinkerComponents\TicketLinker::class);

        // 參數規格要與 resources/js/linker/actions.js 一對一
        $actions = \App\Support\Linker\LinkerAction::class;

        $actions::define('dom.scrollTo', ['target' => 'string']);
        $actions::define('dom.class', ['target' => 'string', 'class' => 'string', 'on' => 'bool?']);
        $actions::define('form.focus', ['target' => 'string']);
        $actions::define('form.reset', ['target' => 'string?']);
        $actions::define('state.set', ['scope' => 'string', 'key' => 'string', 'value' => 'mixed']);
        $actions::define('state.clear', ['scope' => 'string']);
        $actions::define('render.fragment', ['target' => 'string', 'name' => 'string', 'params' => 'array?']);
        $actions::define('render.page', ['name' => 'string', 'params' => 'array?', 'url' => 'string?']);
        $actions::define('ui.toast', ['level' => 'string', 'message' => 'string']);
        $actions::define('ui.confirm', [
            'message' => 'string',
            'title' => 'string?',
            'label' => 'string?',
            'target' => 'string?',
            'level' => 'string?',
            'destructive' => 'bool?',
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
    /**
     * 分頁器的預設模板。
     *
     * 換掉 Laravel 內建那份的兩個理由：
     *   1. 內建的是 Tailwind 的一大包 markup，跟這個專案的元件樣式不一致
     *   2. 內建的 href 是「當前請求的網址 + ?page=N」。片段被 render-blade
     *      重畫時當前請求是 POST /render-blade，連結會變成
     *      /render-blade?page=2 —— 點下去是 GET /render-blade → 405
     *
     * 我們那份用 MenuContext 當基準網址，並且在呼叫端有給 render / target 時
     * 順便接管點擊（只換清單那一塊）。
     *
     * 只設 defaultView：simplePaginate() 沒有 lastPage() / total()，
     * 那份模板餵不進去，留給內建的處理。
     */
    protected function registerPagination(): void
    {
        Paginator::defaultView('components.pagination.render-blade');
    }

    protected function registerBladeDirectives(): void
    {
        /*
         * Linker 掛載點。會真的建立一個伺服器端實例（cache，TTL 30 分鐘），
         * 所以一個容器只能寫一次：
         *
         *   <div class="customer-page" @linker('customer')>
         */
        Blade::directive(
            'linker',
            fn (string $expression) => "<?php echo \App\Support\Linker\LinkerAttributes::mount({$expression}); ?>"
        );

        /*
         * 一個元素掛多組觸發，各自有方法、參數、節流、確認：
         *
         *   <input name="keyword" @linkerBind([
         *       ['on' => 'input', 'call' => 'preview', 'debounce' => 300, 'args' => 'keyword'],
         *       ['on' => 'blur',  'call' => 'commit',  'args' => 'form'],
         *   ])>
         *
         * 單組觸發用純量屬性就好（data-linker-call="…"）。
         */
        Blade::directive(
            'linkerBind',
            fn (string $expression) => "<?php echo \App\Support\Linker\LinkerAttributes::bind({$expression}); ?>"
        );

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
         * 彈出視窗：中心彈出與左右側抽屜。
         *
         *   <div class="cg-modal cg-modal--right" @modal('ticketPreview', 'right')>
         *   <button @modalOpen('ticketPreview')>預覽</button>
         *   <button @modalClose('ticketPreview')>關閉</button>
         *
         * 開關是純客戶端狀態（@modalOpen 展開成 data-state-set），
         * 所以打開視窗不會產生任何請求。視窗與觸發鈕要在同一個
         * @renderObject 裡面 —— key 是照命名空間解析的。
         */
        Blade::directive(
            'modal',
            fn (string $expression) => "<?php echo \\App\\Support\\ModalAttributes::modal({$expression}); ?>"
        );

        Blade::directive(
            'modalOpen',
            fn (string $expression) => "<?php echo \\App\\Support\\ModalAttributes::open({$expression}); ?>"
        );

        Blade::directive(
            'modalClose',
            fn (string $expression) => "<?php echo \\App\\Support\\ModalAttributes::close({$expression}); ?>"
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
