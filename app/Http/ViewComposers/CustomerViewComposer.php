<?php

namespace App\Http\ViewComposers;

use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class CustomerViewComposer
{
    public function compose(View $view): void
    {
        // 走關聯再分頁，拿到的才是「這個使用者的客戶」。
        // 原本寫 Auth::user()->with('customers')->paginate() —— with() 會從 Model
        // 開一個新的 User 查詢，分頁出來的是全部 user，不是 customer。
        $view->with(
            'customers',
            Auth::user()->customers()->latest('id')->paginate(20)
        );
    }
}
