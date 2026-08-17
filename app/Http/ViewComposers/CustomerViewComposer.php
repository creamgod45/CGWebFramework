<?php

namespace App\Http\ViewComposers;

use App\Models\Customer;
use App\Models\User;
use Illuminate\View\View;

class CustomerViewComposer
{
    public function compose(View $view): void
    {
        $view->with('customers', User::with('customers')->get());
        // $view->with('foo', 'bar');
    }
}
