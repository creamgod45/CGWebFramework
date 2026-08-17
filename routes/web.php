<?php

use Illuminate\Support\Facades\Route;

require __DIR__.'/auth.php';

Route::get('/', function () {
    return view('welcome');
})->name('welcome');

//Route::get('/render-demo', [\App\Http\Controllers\RenderDemoController::class, 'index'])->name('render.demo');

// POST：會消耗並輪替 session 內的一次性 token，不是冪等操作
Route::post('/render-blade', [\App\Http\Controllers\RenderBladeController::class, 'renderBlade'])->name('renderBlade');

Route::get('locale/{locale}', \App\Http\Controllers\LocaleController::class)->name('locale.switch');

Route::middleware('auth')->group(function () {
    Route::get('profile', [\App\Http\Controllers\ProfileController::class, 'show'])->name('profile.show');
    Route::post('profile', [\App\Http\Controllers\ProfileController::class, 'update'])->name('profile.update');

    /*
     * 驗證信預覽：直接把真實的 notification 渲染成 HTML。
     * 不寄出、不進 queue，看到的內容與實際信件完全一致（含可用的簽章連結）。
     * 因為連結可用，只在非正式環境開放。
     */
    Route::get('demo-email-invite', function (\Illuminate\Http\Request $request) {
        abort_unless(app()->environment('local', 'testing') || config('app.debug'), 404);

        return (new \App\Notifications\QueuedVerifyEmail)
            ->toMail($request->user())
            ->render();
    })->name('demo.email.invite');

    Route::prefix('customer')->group(function () {
        Route::get('/index', [\App\Http\Controllers\CustomerController::class, 'index'])->name('customer.index');
        Route::post('/create', [\App\Http\Controllers\CustomerController::class, 'create'])->name('customer.create');
        Route::get('/update/{customer}', [\App\Http\Controllers\CustomerController::class, 'update'])->name('customer.update');
        Route::get('/delete/{customer}', [\App\Http\Controllers\CustomerController::class, 'delete'])->name('customer.delete');
    });

    Route::prefix('file')->group(function () {
        Route::get('/index', [\App\Http\Controllers\UploadController::class, 'index'])->name('file.index');
        Route::post('/create', [\App\Http\Controllers\UploadController::class, 'create'])->name('file.create');
        Route::get('/update/{file}', [\App\Http\Controllers\UploadController::class, 'update'])->name('file.update');
        Route::get('/delete/{file}', [\App\Http\Controllers\UploadController::class, 'delete'])->name('file.delete');
    });
});