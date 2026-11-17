<?php

namespace App\Http\Controllers;

use App\Models\InventoryProduct;
use App\Models\MaterialRequest;
use App\Models\ProductionOrder;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\Warehouse\InventoryService;
use App\Traits\CanRenderCallSafely;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * 倉儲頁面的載入分兩段：
 *
 *   1. GET 頁面 —— 只回骨架（導覽、標題、佔位區塊），**不碰任何倉儲資料表**。
 *      瀏覽器第一時間就能畫出版面。
 *   2. 骨架裡的 @renderAuto 容器 —— 頁面載入後發一趟 /render-blade，
 *      由 renderCallSafely() 查 DB 並回傳資料片段。
 *
 * 每頁只有**一個** @renderAuto 容器：同頁的自動容器共用 meta 上同一個
 * 一次性 token，併發送出時只有第一個保證成功。所以一頁的資料一次拿完，
 * 之後的篩選 / 入庫 / 盤點走 WarehouseLinker，只重畫內層的 results。
 *
 * receive() / adjust() 保留給一般表單 POST（沒有 JS 或外部呼叫）；
 * 有 JS 時由 WarehouseLinker 接手，兩邊共用同一份驗證規則。
 */
class WarehouseController extends Controller
{
    // 讓 /render-blade 可以呼叫這個 controller 取資料片段
    use CanRenderCallSafely;

    public const RECEIVE_RULES = [
        'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
        'inventory_product_id' => ['required', 'integer', 'exists:inventory_products,id'],
        'batch_number' => ['required', 'string', 'max:48'],
        'quantity' => ['required', 'integer', 'min:1', 'max:100000000'],
        'expires_at' => ['nullable', 'date'],
        'note' => ['nullable', 'string', 'max:500'],
    ];

    public const ADJUST_RULES = [
        'new_quantity' => ['required', 'integer', 'min:0', 'max:100000000'],
        'note' => ['required', 'string', 'max:500'],
    ];

    public function index(): View
    {
        return view('pages.warehouse.index');
    }

    public function inventory(Request $request): View
    {
        return view('pages.warehouse.inventory', [
            'filters' => $this->inventoryFilters($request->query()),
        ]);
    }

    public function movements(Request $request): View
    {
        return view('pages.warehouse.movements', [
            'filters' => $this->movementFilters($request->query()),
        ]);
    }

    /**
     * render-blade 的進入點：骨架之後的資料片段。
     *
     * 外層模式（dashboard / inventory / movements）是頁面載入後那一趟，
     * 內含篩選列與結果；*-results 只有結果，給 linker 篩選 / 寫入後重畫。
     *
     * params 是不可信輸入，一律經過 *Filters() 挑鍵與轉型。
     */
    public function renderCallSafely(array $params = [], string $method = 'components'): View
    {
        // /render-blade 是公開路由，授權由 controller 自己負責
        abort_unless(auth()->check(), 403);

        return match ((string) ($params['mode'] ?? '')) {
            'dashboard' => view('partials.warehouse.dashboard', $this->dashboardData()),
            'inventory' => $this->inventoryView('partials.warehouse.inventory', $params, withOptions: true),
            'inventory-results' => $this->inventoryView('partials.warehouse.inventory-results', $params),
            'movements' => $this->movementsView('partials.warehouse.movements', $params, withOptions: true),
            'movements-results' => $this->movementsView('partials.warehouse.movements-results', $params),
            default => abort(404),
        };
    }

    public function receive(Request $request, InventoryService $inventory): RedirectResponse
    {
        $data = $request->validate(self::RECEIVE_RULES);

        $inventory->receive(
            Warehouse::query()->findOrFail((int) $data['warehouse_id']),
            InventoryProduct::query()->findOrFail((int) $data['inventory_product_id']),
            (int) $data['quantity'], trim($data['batch_number']), $data['expires_at'] ?? null,
            $request->user(), (string) ($data['note'] ?? ''),
        );

        return back()->with('success', '入庫完成，庫存異動已記錄。');
    }

    public function adjust(Request $request, WarehouseStock $stock, InventoryService $inventory): RedirectResponse
    {
        $data = $request->validate(self::ADJUST_RULES);
        $inventory->adjustTo($stock, (int) $data['new_quantity'], $request->user(), $data['note']);

        return back()->with('success', '盤點調整完成。');
    }

    /* 資料 -------------------------------------------------------------- */

    protected function dashboardData(): array
    {
        $products = InventoryProduct::query()->where('active', true)
            ->withSum('stocks', 'quantity')->withSum('stocks', 'reserved_quantity')->get();

        return [
            'warehouseCount' => Warehouse::query()->where('active', true)->count(),
            'skuCount' => $products->count(),
            'availableQuantity' => $products->sum(fn (InventoryProduct $product): int => (int) $product->getAttribute('stocks_sum_quantity') - (int) $product->getAttribute('stocks_sum_reserved_quantity')),
            'lowStockCount' => $products->filter(fn (InventoryProduct $product): bool => $product->minimum_stock > 0 && (int) $product->getAttribute('stocks_sum_quantity') < $product->minimum_stock)->count(),
            'pendingRequestCount' => MaterialRequest::query()->whereIn('status', ['submitted', 'approved'])->count(),
            'activeProductionCount' => ProductionOrder::query()->whereIn('status', ['released', 'in_progress'])->count(),
            'recentMovements' => StockMovement::query()->with(['warehouse', 'product', 'creator'])->latest('occurred_at')->limit(8)->get(),
            'urgentOrders' => ProductionOrder::query()->with(['product', 'warehouse'])
                ->whereIn('status', ['draft', 'released', 'in_progress'])->orderBy('due_date')->limit(6)->get(),
        ];
    }

    protected function inventoryView(string $view, array $params, bool $withOptions = false): View
    {
        $filters = $this->inventoryFilters($params);
        $this->bridgeFilters($filters);

        return view($view, [
            'filters' => $filters,
            'stocks' => $this->inventoryStocks($filters),
        ] + ($withOptions ? [
            'warehouses' => Warehouse::query()->where('active', true)->orderBy('name')->get(),
            'products' => InventoryProduct::query()->where('active', true)->orderBy('sku')->get(),
        ] : []));
    }

    protected function movementsView(string $view, array $params, bool $withOptions = false): View
    {
        $filters = $this->movementFilters($params);
        $this->bridgeFilters($filters);

        return view($view, [
            'filters' => $filters,
            'movements' => $this->movementRecords($filters),
        ] + ($withOptions ? [
            'warehouses' => Warehouse::query()->orderBy('name')->get(),
            'products' => InventoryProduct::query()->orderBy('sku')->get(),
        ] : []));
    }

    protected function inventoryStocks(array $filters): LengthAwarePaginator
    {
        return WarehouseStock::query()->with(['warehouse', 'product'])
            ->when($filters['warehouse'] ?? null, fn ($query, $warehouse) => $query->where('warehouse_id', $warehouse))
            ->when($filters['q'] ?? null, function ($query, $search): void {
                $escaped = addcslashes($search, '%_\\');
                $query->whereHas('product', fn ($product) => $product
                    ->where(fn ($match) => $match->where('sku', 'like', "%{$escaped}%")
                        ->orWhere('name', 'like', "%{$escaped}%")));
            })
            ->orderBy('warehouse_id')->orderBy('inventory_product_id')->orderBy('expires_at')
            ->paginate(30);
    }

    protected function movementRecords(array $filters): LengthAwarePaginator
    {
        return StockMovement::query()->with(['warehouse', 'product', 'creator'])
            ->when($filters['warehouse'] ?? null, fn ($query, $value) => $query->where('warehouse_id', $value))
            ->when($filters['product'] ?? null, fn ($query, $value) => $query->where('inventory_product_id', $value))
            ->when($filters['type'] ?? null, fn ($query, $value) => $query->where('type', $value))
            ->latest('occurred_at')->paginate(40);
    }

    /* 篩選條件 ---------------------------------------------------------- */

    /**
     * 骨架頁的 query string 與 render-blade 的 params 共用同一支。
     *
     * 只做轉型與挑鍵、不查 DB（原本的 exists 規則會讓骨架先打一次資料庫）。
     * 不存在的倉庫 id 只會得到空結果；linker 的 #[Validate] 仍會擋 exists。
     */
    protected function inventoryFilters(array $input): array
    {
        return array_filter([
            'warehouse' => $this->positiveInt($input['warehouse'] ?? null),
            'q' => mb_substr(trim((string) ($input['q'] ?? '')), 0, 80),
        ], fn ($value) => $value !== null && $value !== '');
    }

    protected function movementFilters(array $input): array
    {
        $type = (string) ($input['type'] ?? '');

        return array_filter([
            'warehouse' => $this->positiveInt($input['warehouse'] ?? null),
            'product' => $this->positiveInt($input['product'] ?? null),
            'type' => array_key_exists($type, StockMovement::TYPES) ? $type : null,
        ], fn ($value) => $value !== null);
    }

    protected function positiveInt(mixed $value): ?int
    {
        $value = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $value === false ? null : $value;
    }

    /**
     * 篩選條件搬進 query string。
     *
     * 分頁模板（components.pagination.render-blade）的連結帶的是
     * request()->query()；render-blade 是 POST，沒有 query，不搬的話
     * 第二頁的連結會把篩選條件丟掉。
     */
    protected function bridgeFilters(array $filters): void
    {
        request()->query->add(array_map('strval', $filters));
    }
}
