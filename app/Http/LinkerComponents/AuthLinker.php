<?php

namespace App\Http\LinkerComponents;

use App\Http\Controllers\DashboardController;
use Cg\ComponentFramework\Attributes\Linker\Computable;
use Cg\ComponentFramework\Attributes\Linker\Validate;
use Cg\ComponentFramework\Http\LinkerComponents\LinkerComponent;
use Cg\ComponentFramework\Support\Linker\LinkerMode;
use Cg\ComponentFramework\Support\Linker\LinkerResponse;
use Illuminate\Support\Facades\Auth;

/**
 * auth 的業務方法。
 *
 * 三條規則，違反了症狀都是「功能不會動」而不是「安全漏洞」：
 *
 *   1. 沒標 #[Computable] 的方法**前端叫不到**
 *   2. 沒標 #[Validate] 的方法**收不到任何參數**（$args 會是空陣列）
 *   3. 這一支不回 HTML、不碰 DOM —— 要換一塊畫面就回 render.fragment
 *
 * 別名已經註冊在 LinkerServiceProvider。模板這樣掛：
 *
 *   <div @linker('auth') @renderObject('authPanel', ['render', 'state:read', 'state:write'])>
 *       <button data-linker-call="example" data-linker-args="keyword">送出</button>
 *   </div>
 */
class AuthLinker extends LinkerComponent
{
    public static string $alias = 'auth';

    public static function mode(): LinkerMode
    {
        return LinkerMode::Stateless;
    }

    /**
     * 第一次掛載（伺服器渲染頁面時）。在這裡準備初始狀態。
     *
     * 狀態只在伺服器，前端拿到的只有一個不透明的 instance id ——
     * 但它**撐不過重新整理**（uuid 隨 DOM 一起丟掉）。要續填請寫資料庫，
     * 見 docs/Linker/decision-wizard-state.md。
     */
    public function mount(array $params = []): void
    {
        //
    }

    /**
     * 這個元件只准從哪幾頁被呼叫。回空陣列 = 不設限。
     *
     * 斜線開頭比路徑（吃萬用字元），其餘比路由名稱：
     *
     *   return ['/auth/*'];
     *   return ['auth.index', 'auth.view'];
     *
     * **這不是授權機制。** 瀏覽器不讓頁面偽造 Referer，所以擋得住
     * 「別的網站嵌你的端點」；但 curl 想寫什麼 Referer 就寫什麼。
     * 真正的把關是 #[Computable]、#[Authorize] 與 policy。
     *
     * @return array<int, string>
     */
    public function allowsRefererUrls(): array
    {
        return [
            'login'
        ];
    }

    #[Computable]
    #[Validate(['username' => 'required|email', 'password' => 'required|string'])]
    public function login(array $args): LinkerResponse
    {

        if(Auth::attempt(['username' => $args['username'], 'password' => $args['password']])) {

            return $this->ok([])
                ->call('render.page', [
                    'name' => DashboardController::class
                ]);
        }
        return $this->service(__('auth.failed'), []);
    }
}
