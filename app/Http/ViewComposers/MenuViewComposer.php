<?php

namespace App\Http\ViewComposers;

use App\Support\TranslationExporter;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

class MenuViewComposer
{
    public function compose(View $view): void
    {
        $menus_tree = [
            'customer.index' => [
                "url" => route('customer.index'),
                "name" => __('customer.index'),
                "isActive" => Route::is('customer.index'),
                "children" => [
                    'customer.create' => [
                        "url" => route('customer.create'),
                        "name" => __('customer.create'),
                        "isActive" => Route::is('customer.create'),
                        "children" => [],
                    ],
                ],
            ],
            'file.index' => [
                "url" => route('file.index'),
                "name" => __('file.index'),
                "isActive" => Route::is('file.index'),
                "children" => [
                    'file.create' => [
                        "url" => route('file.create'),
                        "name" => __('file.create'),
                        "isActive" => Route::is('file.create'),
                        "children" => [],
                    ],
                ],
            ],
        ];
        $b = Route::is('customer.*') &&
            !Route::is('customer.index') &&
            !Route::is('customer.create');
        $b1 = Route::is('file.*') &&
            !Route::is('file.index') &&
            !Route::is('file.create');
        if ($b || $b1) {
            try {
                $menus_tree[(($b) ? 'customer.index' : 'file.index')]['children'][] = [
                    "url" => route(Route::currentRouteName()),
                    "name" => __(Route::currentRouteName()),
                    "isActive" => Route::is(Route::currentRouteName()),
                    "children" => [],
                ];
            } catch (Exception $exception) {

            }
        }
        if(Auth::check()) {
            $menus_tree['profile'] = [
                "url" => route('profile.show'),
                "name" => __('profile.title'),
                "isActive" => Route::is('profile.*'),
                "children" => [],
            ];
            $menus_tree['logout'] = [
                "url" => route('logout'),
                "name" => __('auth.logout_button'),
                "isActive" => Route::is('logout'),
                "children" => [],
            ];
        } else {
            $menus_tree['login'] = [
                "url" => route('login'),
                "name" => __('view.components.login.button'),
                "isActive" => Route::is('login'),
                "children" => [],
            ];
            $menus_tree['register'] = [
                "url" => route('register'),
                "name" => __('view.components.register.button'),
                "isActive" => Route::is('register'),
                "children" => [],
            ];
        }

        $view->with('menus', $menus_tree);
        $currentRouteName = Route::currentRouteName();
        $view->with('current_menu', $currentRouteName);
        $view->with('menuEnable', session('menu_enable', true));
        $view->with('locales', app(TranslationExporter::class)->locales());
    }
}
