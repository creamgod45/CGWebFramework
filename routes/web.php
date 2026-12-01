<?php

use App\Http\Controllers\BudgetController;
use App\Http\Controllers\CalculatorDemoController;
use App\Http\Controllers\ComponentCatalogController;
use App\Http\Controllers\ComponentProductDemoController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DomTransportBenchmarkController;
use App\Http\Controllers\DomTransportPosController;
use App\Http\Controllers\FileDropController;
use App\Http\Controllers\IssueAdminController;
use App\Http\Controllers\IssueController;
use App\Http\Controllers\LinkerController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\MaterialRequestController;
use App\Http\Controllers\NoteController;
use App\Http\Controllers\ProductionOrderController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RenderBladeController;
use App\Http\Controllers\RenderDemoController;
use App\Http\Controllers\RenderTokenController;
use App\Http\Controllers\ShopDemoController;
use App\Http\Controllers\TableDemoController;
use App\Http\Controllers\StatelessLinkerController;
use App\Http\Controllers\TestController;
use App\Http\Controllers\TestWarehouseTransferController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\UploadController;
use App\Http\Controllers\WarehouseCatalogController;
use App\Http\Controllers\WarehouseController;
use App\Http\Middleware\CaptureLinkerDumps;
use App\Http\Middleware\CompressHtmlResponse;
use App\Notifications\QueuedVerifyEmail;
use App\Support\Linker\StatelessLinkerToken;
use App\Support\SiteEndpoints;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

require __DIR__.'/auth.php';

Route::get('/', function () {
    return view('welcome');
})->name('welcome');

Route::get('/render-demo', [RenderDemoController::class, 'index'])->name('render.demo');

/*
 * 計算機 demo：狀態存放區 + 宣告式綁定 + 授權邊界的實測頁。
 * 只是給開發者看的，跟著 render-demo 一樣不放到正式環境。
 */
Route::get('/calculator-demo', [CalculatorDemoController::class, 'index'])->name('calculator.demo');

// 完整 Component → Schema → Page → Cluster 開發展示；正式環境預設回傳 404。
Route::get('/component-catalog', ComponentCatalogController::class)->name('component-catalog');

// Chart（amCharts 5）元件示範頁；只在非正式環境開放。
Route::get('/chart-demo', function () {
    abort_unless(app()->environment('local', 'testing') || config('app.debug'), 404);

    return view('test.chart');
})->name('chart.demo');

// 由 Component → Schema → Page → Cluster 組成的完整商品頁 demo。
Route::get('/component-product-demo', ComponentProductDemoController::class)->name('component-product-demo');

// Table 進階功能示範（篩選、分組、彙總、公式、欄位群組、轉置…）。
Route::get('/table-demo', TableDemoController::class)->name('table-demo');

Route::prefix('shop-demo')->name('shop-demo.')->controller(ShopDemoController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/products/{slug}', 'product')->name('product');
    Route::get('/cart', 'cart')->name('cart');
    Route::post('/cart/{slug}/add', 'add')->name('cart.add');
    Route::post('/cart/{slug}', 'update')->name('cart.update');
    Route::get('/checkout', 'checkout')->name('checkout');
    Route::post('/checkout', 'placeOrder')->name('place-order');
    Route::get('/complete', 'complete')->name('complete');
});

// POST：會消耗並輪替 session 內的一次性 token，不是冪等操作
// 端點路徑含網站專屬 hash 前綴（App\Support\SiteEndpoints），舊的固定路徑已移除
$endpointPrefix = SiteEndpoints::prefix();

Route::post("/{$endpointPrefix}/render", [RenderBladeController::class, 'renderBlade'])->name('renderBlade');

// 上一頁還原的頁面手上是用過的 token，先換一個新的（resources/js/renderToken.js）
Route::post("/{$endpointPrefix}/render/token", RenderTokenController::class)
    ->middleware('throttle:60,1')
    ->name('renderBlade.token');

Route::get('locale/{locale}', LocaleController::class)->name('locale.switch');

Route::middleware('auth')->group(function () use ($endpointPrefix) {
    Route::get('profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::post('profile', [ProfileController::class, 'update'])->name('profile.update');

    /*
     * 驗證信預覽：直接把真實的 notification 渲染成 HTML。
     * 不寄出、不進 queue，看到的內容與實際信件完全一致（含可用的簽章連結）。
     * 因為連結可用，只在非正式環境開放。
     */
    Route::get('demo-email-invite', function (Request $request) {
        abort_unless(app()->environment('local', 'testing') || config('app.debug'), 404);

        return (new QueuedVerifyEmail)
            ->toMail($request->user())
            ->render();
    })->name('demo.email.invite');

    /*
     * FileDrop：分塊上傳。每個端點都要帶 uploadId + token（FileDropToken 發的），
     * chunk 另外用 offset 對照暫存檔長度擋掉亂序與重放。
     */
    Route::prefix('file-drop')->name('filedrop.')->group(function () {
        $controller = FileDropController::class;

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
    Route::post("/{$endpointPrefix}/linker", LinkerController::class)
        ->middleware(['throttle:120,1', CaptureLinkerDumps::class])
        ->name('linker.call');

    Route::post("/{$endpointPrefix}/linker/stateless/{alias}/call", StatelessLinkerController::class)
        ->middleware(['throttle:120,1', CaptureLinkerDumps::class])
        ->name(StatelessLinkerToken::ROUTE_NAME);

    Route::prefix('ticket')->group(function () {
        Route::get('/index', [TicketController::class, 'index'])->name('ticket.index');
        Route::get('/view/{ticket}', [TicketController::class, 'view'])->name('ticket.view');
    });

    Route::prefix('customer')->group(function () {
        Route::get('/index', [CustomerController::class, 'index'])->name('customer.index');
        Route::get('/view/{customer}', [CustomerController::class, 'view'])->name('customer.view');
        Route::post('/create', [CustomerController::class, 'create'])->name('customer.create');
        // update / delete 都會改變狀態，必須是 POST；GET 會被瀏覽器預抓或被 <img> 觸發
        Route::post('/update/{customer}', [CustomerController::class, 'update'])->name('customer.update');
        Route::post('/delete/{customer}', [CustomerController::class, 'delete'])->name('customer.delete');
    });

    /*
     * 問題單。使用者端與管理端是兩條路由、兩個 controller、兩個 Linker 元件 ——
     * 兩邊看得到的資料範圍與可用動作都不同，混在一起就會變成到處 if。
     *
     * 只有 GET：所有寫入都走 linker 的單一端點，不需要每個動作一條路由。
     * 這就是「省掉 Route / Controller / Resource」的實際兌現。
     */
    Route::prefix('issue')->group(function () {
        Route::get('/index', [IssueController::class, 'index'])->name('issue.index');
        Route::get('/view/{issue}', [IssueController::class, 'view'])->name('issue.view');
    });

    /*
     * 管理端。路由名稱刻意不放在 issue.* 底下 —— MenuViewComposer 會把
     * issue.* 的無參數 GET 自動變成子選單，那樣每個使用者都會看到
     * 「管理」入口（點進去才被擋）。換個前綴就不會被掃到。
     *
     * 授權在 controller 與每個 Linker 方法各擋一次。
     */
    Route::get('admin/issue', [IssueAdminController::class, 'index'])->name('admin.issue.index');

    /*
     * Notebook 小筆記。
     *
     * 讀取走 GET，會改變狀態的一律 POST —— GET 會被瀏覽器預抓、被 <img> 觸發，
     * 封存/刪除掛在 GET 上等於送人 CSRF。
     */
    Route::prefix('note')->group(function () {
        Route::get('/index', [NoteController::class, 'index'])->name('note.index');
        Route::get('/view/{note}', [NoteController::class, 'view'])->name('note.view');
        Route::post('/create', [NoteController::class, 'create'])->name('note.create');
        Route::post('/update/{note}', [NoteController::class, 'update'])->name('note.update');
        Route::post('/archive/{note}', [NoteController::class, 'archive'])->name('note.archive');
        Route::post('/delete/{note}', [NoteController::class, 'delete'])->name('note.delete');
    });

    Route::prefix('file')->group(function () {
        Route::get('/index', [UploadController::class, 'index'])->name('file.index');
        Route::get('/view/{file}', [UploadController::class, 'view'])->name('file.view');
        // 建立由 FileDrop 的 /file-drop/complete 負責，這裡沒有 create。
        // update / delete 會改變狀態，必須是 POST
        Route::post('/update/{file}', [UploadController::class, 'update'])->name('file.update');
        Route::post('/delete/{file}', [UploadController::class, 'delete'])->name('file.delete');
    });

    Route::prefix('test')->group(function () {
        Route::get('index', [TestController::class, 'index'])->name('test.index');
        Route::get('stateless-transfer', [TestWarehouseTransferController::class, 'index'])
            ->name('test.stateless-transfer');
        Route::get('dom-transport-benchmark', DomTransportBenchmarkController::class)
            ->withoutMiddleware(CompressHtmlResponse::class)
            ->name('test.dom-transport-benchmark');
        Route::get('dom-transport-pos', [DomTransportPosController::class, 'index'])
            ->name('test.dom-transport-pos');
        Route::get('dom-transport-pos/stream', [DomTransportPosController::class, 'stream'])
            ->withoutMiddleware(CompressHtmlResponse::class)
            ->name('test.dom-transport-pos.stream');
    });

    Route::prefix('budget')->group(function () {
        Route::get('/index', [BudgetController::class, 'index'])->name('budget.index');
    });

    Route::redirect('warehouse/index', '/warehouse');

    Route::prefix('warehouse')->name('warehouse.')->group(function () {
        Route::get('/', [WarehouseController::class, 'index'])->name('index');
        Route::get('inventory', [WarehouseController::class, 'inventory'])->name('inventory');
        Route::post('inventory/receive', [WarehouseController::class, 'receive'])->name('inventory.receive');
        Route::post('inventory/{stock}/adjust', [WarehouseController::class, 'adjust'])->name('inventory.adjust');
        Route::get('movements', [WarehouseController::class, 'movements'])->name('movements');

        Route::get('catalog', [WarehouseCatalogController::class, 'index'])->name('catalog');
        Route::post('catalog/warehouses', [WarehouseCatalogController::class, 'storeWarehouse'])->name('catalog.warehouses.store');
        Route::post('catalog/products', [WarehouseCatalogController::class, 'storeProduct'])->name('catalog.products.store');
        Route::post('catalog/products/{product}/bom', [WarehouseCatalogController::class, 'updateBom'])->name('catalog.bom.update');

        Route::get('material-requests', [MaterialRequestController::class, 'index'])->name('material-requests.index');
        Route::get('material-requests/create', [MaterialRequestController::class, 'create'])->name('material-requests.create');
        Route::post('material-requests', [MaterialRequestController::class, 'store'])->name('material-requests.store');
        Route::get('material-requests/{materialRequest}', [MaterialRequestController::class, 'show'])->name('material-requests.show');
        Route::post('material-requests/{materialRequest}/submit', [MaterialRequestController::class, 'submit'])->name('material-requests.submit');
        Route::post('material-requests/{materialRequest}/approve', [MaterialRequestController::class, 'approve'])->name('material-requests.approve');
        Route::post('material-requests/{materialRequest}/issue', [MaterialRequestController::class, 'issue'])->name('material-requests.issue');
        Route::post('material-requests/{materialRequest}/reject', [MaterialRequestController::class, 'reject'])->name('material-requests.reject');
        Route::post('material-requests/{materialRequest}/cancel', [MaterialRequestController::class, 'cancel'])->name('material-requests.cancel');

        Route::get('production-orders', [ProductionOrderController::class, 'index'])->name('production-orders.index');
        Route::get('production-orders/create', [ProductionOrderController::class, 'create'])->name('production-orders.create');
        Route::post('production-orders', [ProductionOrderController::class, 'store'])->name('production-orders.store');
        Route::get('production-orders/{productionOrder}', [ProductionOrderController::class, 'show'])->name('production-orders.show');
        Route::post('production-orders/{productionOrder}/release', [ProductionOrderController::class, 'release'])->name('production-orders.release');
        Route::post('production-orders/{productionOrder}/start', [ProductionOrderController::class, 'start'])->name('production-orders.start');
        Route::post('production-orders/{productionOrder}/complete', [ProductionOrderController::class, 'complete'])->name('production-orders.complete');
        Route::post('production-orders/{productionOrder}/cancel', [ProductionOrderController::class, 'cancel'])->name('production-orders.cancel');
    });
});
