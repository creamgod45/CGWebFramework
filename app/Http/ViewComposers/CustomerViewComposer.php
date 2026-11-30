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
        // 關鍵字從 query string 讀。render-blade 走的是 POST params，
        // 由 CustomerController::bridgeFilters() 搬進來 —— 兩條路徑共用同一個來源
        $keyword = trim((string) request()->query('keyword', ''));

        $view->with([
            'customers' => Auth::user()->customers()
                ->when($keyword !== '', function ($query) use ($keyword) {
                    // LIKE 的萬用字元要逃逸，否則使用者輸入 % 就是全表掃描
                    $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $keyword);

                    $query->where(fn ($q) => $q->where('name', 'like', "%{$escaped}%")
                        ->orWhere('email', 'like', "%{$escaped}%"));
                })
                ->latest('id')
                ->paginate(20)
                ->withQueryString(),
            'customerKeyword' => $keyword,
        ]);
    }
}
