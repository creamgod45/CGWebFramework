<?php

namespace App\Http\ViewComposers;

use App\Http\Controllers\BudgetController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\IssueAdminController;
use App\Http\Controllers\IssueController;
use App\Http\Controllers\NoteController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\UploadController;
use App\Models\Issue;
use App\Support\MenuContext;
use App\Support\TranslationExporter;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

class MenuViewComposer
{
    /** 會長出子選單的區塊，key 是路由名稱前綴 */
    protected const GROUPS = ['warehouse', 'customer', 'file', 'note', 'issue', 'ticket', 'budget'];

    /**
     * 可以用 render-blade 換頁的選單項目：路由名稱 => [controller, params]。
     *
     * 只列真的有 CanRenderCallSafely 且提供整頁片段的 controller。
     * 沒列到的（登出、還沒支援的模組）會渲染成一般 <a>，走正常導頁 ——
     * 硬掛上去只會在點擊時拿到 422。
     */
    protected const RENDERABLE = [
        'customer.index' => [
            'controller' => CustomerController::class,
            'params' => ['mode' => 'list'],
        ],
        'file.index' => [
            'controller' => UploadController::class,
            'params' => ['mode' => 'list'],
        ],
        'note.index' => [
            'controller' => NoteController::class,
            'params' => ['mode' => 'list'],
        ],
        'issue.index' => [
            'controller' => IssueController::class,
            'params' => ['mode' => 'list'],
        ],
        'ticket.index' => [
            'controller' => TicketController::class,
            'params' => ['mode' => 'list'],
        ],
        'profile.show' => [
            'controller' => ProfileController::class,
            'params' => ['mode' => 'page'],
        ],
        'budget.index' => [
            'controller' => BudgetController::class,
            'params' => ['mode' => 'page'],
        ],
    ];

    public function compose(View $view): void
    {
        $menus = [];

        foreach (self::GROUPS as $group) {
            $menus[$group.'.index'] = [
                'url' => route($group.'.index'),
                'name' => __($group.'.index'),
                'isActive' => MenuContext::is($group.'.*'),
                'children' => $this->childrenOf($group) + $this->currentAsChild($group),
                'render' => self::RENDERABLE[$group.'.index'] ?? null,
            ];
        }

        $menus += $this->adminMenus();
        $menus += $this->accountMenus();

        $view->with('menus', $menus);
        $view->with('current_menu', MenuContext::routeName());
        $view->with('menuEnable', session('menu_enable', true));
        $view->with('locales', app(TranslationExporter::class)->locales());
    }

    /**
     * 從具名路由表反查某個前綴底下可以放進選單的路由。
     *
     * 排除三種：
     *   - 前綴本身的 index（它是父項）
     *   - 非 GET（POST/DELETE 放進選單點下去是 405）
     *   - 帶必填參數（route() 產不出網址，會丟 UrlGenerationException）
     */
    protected function childrenOf(string $group): array
    {
        $children = [];

        foreach (Route::getRoutes()->getRoutesByName() as $name => $route) {
            if (! str_starts_with($name, $group.'.') || $name === $group.'.index') {
                continue;
            }

            if (! in_array('GET', $route->methods(), true)) {
                continue;
            }

            if ($this->hasRequiredParameters($route)) {
                continue;
            }

            $children[$name] = [
                'url' => route($name),
                'name' => __($name),
                'isActive' => MenuContext::is($name),
                'children' => [],
            ];
        }

        ksort($children);

        return $children;
    }

    /**
     * 把「目前所在的頁面」補成一個子選單項目。
     *
     * 專門處理帶參數的明細頁（例如 customer.view/{customer}）——
     * 那種路由 route() 產不出網址，但人已經在上面了，直接用當前網址即可。
     * 這是「你在這裡」的定位提示，不是永久的導覽項目。
     */
    protected function currentAsChild(string $group): array
    {
        $name = MenuContext::routeName();

        if ($name === null || ! str_starts_with($name, $group.'.') || $name === $group.'.index') {
            return [];
        }

        // 已經被 childrenOf() 探索到就不重複
        $route = Route::getRoutes()->getByName($name);

        if ($route === null || ! $this->hasRequiredParameters($route)) {
            return [];
        }

        return [
            $name => [
                // 走 render-blade 時是目標頁的路徑，一般導頁是當前網址
                'url' => MenuContext::url(),
                'name' => $this->currentChildLabel($name),
                'isActive' => true,
                'children' => [],
            ],
        ];
    }

    /**
     * 子選單標籤：優先用路由綁定模型的 name 欄位，
     * 這樣看到的是「客戶 › 王小明」而不是「客戶 › 檢視」。
     */
    protected function currentChildLabel(string $name): string
    {
        $label = __($name);

        foreach (MenuContext::parameters() as $parameter) {
            if (is_object($parameter) && filled($parameter->name ?? null)) {
                return $label.'：'.$parameter->name;
            }
        }

        return $label;
    }

    /** {param} 是必填，{param?} 不是 */
    protected function hasRequiredParameters(RoutingRoute $route): bool
    {
        return (bool) preg_match('/\{[^}?]+\}/', $route->uri());
    }

    /**
     * 管理端入口。
     *
     * 不是靠 childrenOf() 自動掃出來的 —— 那支會把某個前綴底下所有
     * 無參數的 GET 都變成子選單，**不管使用者有沒有權限**，結果是每個人
     * 都看得到入口、點進去才被擋。難看，也洩漏功能存在。
     *
     * 所以管理端路由不放在 issue.* 底下，而是在這裡手動加，並且先問 policy。
     */
    protected function adminMenus(): array
    {
        if (! Auth::check() || Auth::user()->cannot('viewAdmin', Issue::class)) {
            return [];
        }

        return [
            'admin.issue.index' => [
                'url' => route('admin.issue.index'),
                'name' => __('issue.admin.title'),
                'isActive' => MenuContext::is('admin.issue.*'),
                'children' => [],
                // 走 render-blade 的 page 模式換頁，跟其他選單項目一致
                'render' => [
                    'controller' => IssueAdminController::class,
                    'params' => ['mode' => 'table'],
                ],
            ],
        ];
    }

    protected function accountMenus(): array
    {
        if (Auth::check()) {
            return [
                'profile' => [
                    'url' => route('profile.show'),
                    'name' => __('profile.title'),
                    'isActive' => MenuContext::is('profile.*'),
                    'children' => [],
                    'render' => self::RENDERABLE['profile.show'] ?? null,
                ],
                'logout' => [
                    'url' => route('logout'),
                    'name' => __('auth.logout_button'),
                    'isActive' => MenuContext::is('logout'),
                    'children' => [],
                ],
            ];
        }

        return [
            'login' => [
                'url' => route('login'),
                'name' => __('view.components.login.button'),
                'isActive' => MenuContext::is('login'),
                'children' => [],
            ],
            'register' => [
                'url' => route('register'),
                'name' => __('view.components.register.button'),
                'isActive' => MenuContext::is('register'),
                'children' => [],
            ],
        ];
    }
}
