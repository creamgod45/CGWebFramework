<?php

use Illuminate\Support\Facades\Route;

require __DIR__.'/auth.php';

Route::get('/', function () {
    return view('welcome');
})->name('welcome');

//Route::get('/render-demo', [\App\Http\Controllers\RenderDemoController::class, 'index'])->name('render.demo');

/*
 * 計算機 demo：狀態存放區 + 宣告式綁定 + 授權邊界的實測頁。
 * 只是給開發者看的，跟著 render-demo 一樣不放到正式環境。
 */
Route::get('/calculator-demo', [\App\Http\Controllers\CalculatorDemoController::class, 'index'])->name('calculator.demo');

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

    /*
     * FileDrop：分塊上傳。每個端點都要帶 uploadId + token（FileDropToken 發的），
     * chunk 另外用 offset 對照暫存檔長度擋掉亂序與重放。
     */
    Route::prefix('file-drop')->name('filedrop.')->group(function () {
        $controller = \App\Http\Controllers\FileDropController::class;

        Route::post('init', [$controller, 'fileDropInit'])->name('init');
        Route::post('chunk', [$controller, 'fileDropChunk'])->name('chunk');
        Route::post('complete', [$controller, 'fileDropComplete'])->name('complete');
        Route::post('abort', [$controller, 'fileDropAbort'])->name('abort');
        Route::post('remove', [$controller, 'fileDropRemove'])->name('remove');
        Route::get('status', [$controller, 'fileDropStatus'])->name('status');
    });

    /*
     * Linker：整個機制只有這一條路由。
     * 新增業務不開新路由，而是在元件上加一個 #[Computable]。
     *
     * 高頻通道，所以不共用 render-blade 的一次性 token 池（只有 16 個，
     * 會立刻 419）：這裡走標準 CSRF，重放保護靠實例的 rev。
     */
    Route::post('linker/call', \App\Http\Controllers\LinkerController::class)
        ->middleware('throttle:120,1')
        ->name('linker.call');

    Route::prefix('ticket')->group(function () {
        Route::get('/index', [\App\Http\Controllers\TicketController::class, 'index'])->name('ticket.index');
        Route::get('/view/{ticket}', [\App\Http\Controllers\TicketController::class, 'view'])->name('ticket.view');
    });

    Route::prefix('customer')->group(function () {
        Route::get('/index', [\App\Http\Controllers\CustomerController::class, 'index'])->name('customer.index');
        Route::get('/view/{customer}', [\App\Http\Controllers\CustomerController::class, 'view'])->name('customer.view');
        Route::post('/create', [\App\Http\Controllers\CustomerController::class, 'create'])->name('customer.create');
        // update / delete 都會改變狀態，必須是 POST；GET 會被瀏覽器預抓或被 <img> 觸發
        Route::post('/update/{customer}', [\App\Http\Controllers\CustomerController::class, 'update'])->name('customer.update');
        Route::post('/delete/{customer}', [\App\Http\Controllers\CustomerController::class, 'delete'])->name('customer.delete');
    });

    /*
     * 問題單。使用者端與管理端是兩條路由、兩個 controller、兩個 Linker 元件 ——
     * 兩邊看得到的資料範圍與可用動作都不同，混在一起就會變成到處 if。
     *
     * 只有 GET：所有寫入都走 linker 的單一端點，不需要每個動作一條路由。
     * 這就是「省掉 Route / Controller / Resource」的實際兌現。
     */
    Route::prefix('issue')->group(function () {
        Route::get('/index', [\App\Http\Controllers\IssueController::class, 'index'])->name('issue.index');
        Route::get('/view/{issue}', [\App\Http\Controllers\IssueController::class, 'view'])->name('issue.view');
    });

    /*
     * 管理端。路由名稱刻意不放在 issue.* 底下 —— MenuViewComposer 會把
     * issue.* 的無參數 GET 自動變成子選單，那樣每個使用者都會看到
     * 「管理」入口（點進去才被擋）。換個前綴就不會被掃到。
     *
     * 授權在 controller 與每個 Linker 方法各擋一次。
     */
    Route::get('admin/issue', [\App\Http\Controllers\IssueAdminController::class, 'index'])->name('admin.issue.index');

    /*
     * Notebook 小筆記。
     *
     * 讀取走 GET，會改變狀態的一律 POST —— GET 會被瀏覽器預抓、被 <img> 觸發，
     * 封存/刪除掛在 GET 上等於送人 CSRF。
     */
    Route::prefix('note')->group(function () {
        Route::get('/index', [\App\Http\Controllers\NoteController::class, 'index'])->name('note.index');
        Route::get('/view/{note}', [\App\Http\Controllers\NoteController::class, 'view'])->name('note.view');
        Route::post('/create', [\App\Http\Controllers\NoteController::class, 'create'])->name('note.create');
        Route::post('/update/{note}', [\App\Http\Controllers\NoteController::class, 'update'])->name('note.update');
        Route::post('/archive/{note}', [\App\Http\Controllers\NoteController::class, 'archive'])->name('note.archive');
        Route::post('/delete/{note}', [\App\Http\Controllers\NoteController::class, 'delete'])->name('note.delete');
    });

    Route::prefix('file')->group(function () {
        Route::get('/index', [\App\Http\Controllers\UploadController::class, 'index'])->name('file.index');
        Route::get('/view/{file}', [\App\Http\Controllers\UploadController::class, 'view'])->name('file.view');
        // 建立由 FileDrop 的 /file-drop/complete 負責，這裡沒有 create。
        // update / delete 會改變狀態，必須是 POST
        Route::post('/update/{file}', [\App\Http\Controllers\UploadController::class, 'update'])->name('file.update');
        Route::post('/delete/{file}', [\App\Http\Controllers\UploadController::class, 'delete'])->name('file.delete');
    });

    Route::prefix('test')->group(function () {
        Route::get('index', [\App\Http\Controllers\TestController::class, 'index'])->name("test.index");
    });
});