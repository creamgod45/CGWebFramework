<?php

namespace App\Providers;

use Cg\ComponentFramework\Support\Linker\LinkerAction;
use Cg\ComponentFramework\Support\Linker\LinkerRegistry;
use Illuminate\Support\ServiceProvider;

/**
 * Linker 的註冊表 —— 這個檔案就是前端能碰到的全部。
 *
 *   元件別名表 —— 前端能呼叫哪些元件（方法還要另外標 #[Computable]）
 *   動作表     —— 伺服器能叫瀏覽器做什麼（內建動作在套件裡，這裡放專案自己加的）
 *
 * 新增東西不要手寫，讓產生器把那一行寫進標記上面：
 *
 *   php artisan make:linker Order
 *   php artisan make:linker-action ui.spinner target:string on:bool?
 *
 * 寫完用 php artisan linker:list 檢查 PHP 與 JS 的動作表是否一對一。
 */
class LinkerServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->registerComponents();
        $this->registerActions();
    }

    /**
     * 元件別名表。前端送的是別名不是類別名；沒列在這裡的元件，前端叫不動。
     */
    protected function registerComponents(): void
    {
        LinkerRegistry::registerMany([
            'auth' => \App\Http\LinkerComponents\AuthLinker::class,
            // make:linker
        ]);
    }

    /**
     * 專案自己的動作。參數規格在這裡，實作在 resources/js/linker/actions.js，兩邊一對一。
     * 型別：string / int / number / bool / array / mixed，後面加 ? 代表可省略。
     */
    protected function registerActions(): void
    {
        LinkerAction::defineMany([
            // make:linker-action
        ]);
    }
}
