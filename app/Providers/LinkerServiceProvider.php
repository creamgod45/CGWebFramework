<?php

namespace App\Providers;

use App\Component\Card\CardLinker;
use App\Http\LinkerComponents\BudgetLinker;
use App\Http\LinkerComponents\CustomerLinker;
use App\Http\LinkerComponents\IssueAdminLinker;
use App\Http\LinkerComponents\IssueLinker;
use App\Http\LinkerComponents\ShopDemoLinker;
use App\Http\LinkerComponents\TableDemoStatefulLinker;
use App\Http\LinkerComponents\TableDemoStatelessLinker;
use App\Http\LinkerComponents\TestLinker;
use App\Http\LinkerComponents\TicketLinker;
use App\Http\LinkerComponents\WarehouseLinker;
use App\Http\LinkerComponents\WarehouseTransferLinker;
use App\Support\Linker\LinkerAction;
use App\Support\Linker\LinkerBladeComponentAttributes;
use App\Support\Linker\LinkerRegistry;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

/**
 * Linker 的註冊表。
 *
 * **這個檔案就是這套機制的全部攻擊面**，所以它自己一個 provider：
 *
 *   元件別名表 —— 前端能呼叫哪些元件（方法還要另外標 #[Computable]）
 *   動作表     —— 伺服器最多能叫瀏覽器做什麼
 *
 * 兩張表都寫成 array literal，稽核時是兩個看得完的區塊，不是散在
 * AppServiceProvider 幾百行中間的一堆方法呼叫。
 *
 * 動作表要與 resources/js/linker/actions.js **一對一**。少一邊的症狀是
 * 執行期才在 console 看到「沒有註冊的動作」，所以有一支指令在開發期就對：
 *
 *   php artisan linker:list
 *
 * 新增東西不要手寫，讓產生器同時改兩邊：
 *
 *   php artisan make:linker Order
 *   php artisan make:linker-action ui.spinner target:string on:bool?
 */
class LinkerServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->registerComponents();
        $this->registerActions();
        $this->registerBladeDirectives();
    }

    /**
     * 元件別名表。
     *
     * 前端送的是**別名**不是類別名 —— 它連你的命名空間長什麼樣都不知道。
     * 沒列在這裡的元件，前端叫不動。
     */
    protected function registerComponents(): void
    {
        LinkerRegistry::registerMany([
            'card' => CardLinker::class,
            'customer' => CustomerLinker::class,
            'issue' => IssueLinker::class,
            'issueAdmin' => IssueAdminLinker::class,
            'shopDemo' => ShopDemoLinker::class,
            'ticket' => TicketLinker::class,
            'test' => TestLinker::class,
            'warehouse' => WarehouseLinker::class,
            'warehouseTransfer' => WarehouseTransferLinker::class,
            'budget' => BudgetLinker::class,
            'tableDemoStateless' => TableDemoStatelessLinker::class,
            'tableDemoStateful' => TableDemoStatefulLinker::class,
            // make:linker
        ]);
    }

    /**
     * 動作表：伺服器能叫瀏覽器做什麼。
     *
     * 參數規格在這裡，實作在 resources/js/linker/actions.js，兩邊一對一。
     * 型別（string / int / number / bool / array / mixed）在註冊當下就檢查，
     * 打錯字不會等到有人呼叫才發現。後面加 ? 代表可省略。
     *
     * 新增能力要動兩個檔案 —— 這個摩擦力是刻意的：能力清單要小到一個人
     * 看得完。make:linker-action 只是幫你把兩邊寫對，不是幫你繞過它。
     */
    protected function registerActions(): void
    {
        LinkerAction::defineMany([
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
            'ui.test' => ['level' => 'string', 'message' => 'string'],
            'ui.confirm' => [
                'message' => 'string',
                'title' => 'string?',
                'label' => 'string?',
                'target' => 'string?',
                'level' => 'string?',
                'destructive' => 'bool?',
            ],
            // make:linker-action
        ]);
    }

    protected function registerBladeDirectives(): void
    {
        $componentAttributes = new LinkerBladeComponentAttributes;

        Blade::prepareStringsForCompilationUsing($componentAttributes->prepare(...));
        Blade::precompiler($componentAttributes->restore(...));

        /*
         * 掛載點。會真的建立一個伺服器端實例（cache，TTL 見 config/linker.php），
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
         * 同一寫法可直接放進會轉送 $attributes 的 <x-*> 元件；上面的 compiler
         * hooks 會先把它改成元件 parser 認得的 bound data-linker-bind。
         *
         * 單組觸發用純量屬性就好（data-linker-call="…"）。
         */
        Blade::directive(
            'linkerBind',
            fn (string $expression) => "<?php echo \App\Support\Linker\LinkerAttributes::bind({$expression}); ?>"
        );

        /*
         * dom.repeat 的第一頁資料（見 LinkerAttributes::refSeed）：
         *
         *   @linkerRefSeed('budget', $budgetSeed)
         */
        Blade::directive(
            'linkerRefSeed',
            fn (string $expression) => "<?php echo \App\Support\Linker\LinkerAttributes::refSeed({$expression}); ?>"
        );
    }
}
