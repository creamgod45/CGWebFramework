<?php

namespace App\Http\ViewComposers;

use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class UserViewComposer
{
    public function compose(View $view): void
    {
        $view->with('user', Auth::user());
        $view->with('hasLogin', Auth::check());
    }
}
