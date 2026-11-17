<?php

namespace App\Http\Controllers;

use App\Models\InventoryProduct;
use App\Models\ProductionOrder;
use App\Models\Warehouse;
use App\Services\Warehouse\ProductionService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductionOrderController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->validate(['status' => ['nullable', Rule::in(ProductionOrder::STATUSES)]])['status'] ?? null;

        return view('pages.warehouse.production-orders.index', [
            'orders' => ProductionOrder::query()->with(['product', 'warehouse', 'creator'])
                ->when($status, fn ($query) => $query->where('status', $status))
                ->orderByRaw("case when status in ('released', 'in_progress') then 0 else 1 end")
                ->orderBy('due_date')->paginate(25)->withQueryString(),
            'status' => $status,
        ]);
    }

    public function create(): View
    {
        return view('pages.warehouse.production-orders.create', [
            'warehouses' => Warehouse::query()->where('active', true)->orderBy('name')->get(),
            'products' => InventoryProduct::query()->where('active', true)->where('type', 'finished_good')
                ->whereHas('bomItems')->orderBy('sku')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:inventory_products,id'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'planned_quantity' => ['required', 'integer', 'min:1', 'max:10000000'],
            'planned_start_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:planned_start_date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $product = InventoryProduct::query()->findOrFail((int) $data['product_id']);

        if ($product->type !== 'finished_good') {
            throw ValidationException::withMessages(['product_id' => '製令品項必須是成品。']);
        }

        $order = ProductionOrder::query()->create($data + [
            'number' => 'MO-'.now()->format('ymd').'-'.Str::upper(Str::random(5)),
            'created_by' => $request->user()->id,
            'status' => 'draft',
            'completed_quantity' => 0,
        ]);

        return redirect()->route('warehouse.production-orders.show', $order)->with('success', '製令草稿已建立。');
    }

    public function show(ProductionOrder $productionOrder): View
    {
        return view('pages.warehouse.production-orders.show', [
            'order' => $productionOrder->load(['product.bomItems.material', 'warehouse', 'creator', 'materials.product']),
        ]);
    }

    public function release(ProductionOrder $productionOrder, ProductionService $service): RedirectResponse
    {
        $service->release($productionOrder);

        return back()->with('success', '製令已發放，BOM 需求已凍結。');
    }

    public function start(Request $request, ProductionOrder $productionOrder, ProductionService $service): RedirectResponse
    {
        $service->start($productionOrder, $request->user());

        return back()->with('success', '製令已開工，物料已依 FEFO 扣庫。');
    }

    public function complete(Request $request, ProductionOrder $productionOrder, ProductionService $service): RedirectResponse
    {
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1'],
            'batch_number' => ['nullable', 'string', 'max:48'],
        ]);
        $service->complete($productionOrder, $request->user(), (int) $data['quantity'], $data['batch_number'] ?? null);

        return back()->with('success', '完工數量已入庫。');
    }

    public function cancel(ProductionOrder $productionOrder, ProductionService $service): RedirectResponse
    {
        $service->cancel($productionOrder);

        return back()->with('success', '製令已取消。');
    }
}
