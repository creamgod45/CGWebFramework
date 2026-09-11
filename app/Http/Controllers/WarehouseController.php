<?php

namespace App\Http\Controllers;

use App\Models\InventoryProduct;
use App\Models\MaterialRequest;
use App\Models\ProductionOrder;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\Warehouse\InventoryService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class WarehouseController extends Controller
{
    public function index(): View
    {
        $products = InventoryProduct::query()->where('active', true)
            ->withSum('stocks', 'quantity')->withSum('stocks', 'reserved_quantity')->get();

        return view('pages.warehouse.index', [
            'warehouseCount' => Warehouse::query()->where('active', true)->count(),
            'skuCount' => $products->count(),
            'availableQuantity' => $products->sum(fn (InventoryProduct $product): int => (int) $product->stocks_sum_quantity - (int) $product->stocks_sum_reserved_quantity),
            'lowStockCount' => $products->filter(fn (InventoryProduct $product): bool => $product->minimum_stock > 0 && (int) $product->stocks_sum_quantity < $product->minimum_stock)->count(),
            'pendingRequestCount' => MaterialRequest::query()->whereIn('status', ['submitted', 'approved'])->count(),
            'activeProductionCount' => ProductionOrder::query()->whereIn('status', ['released', 'in_progress'])->count(),
            'recentMovements' => StockMovement::query()->with(['warehouse', 'product', 'creator'])->latest('occurred_at')->limit(8)->get(),
            'urgentOrders' => ProductionOrder::query()->with(['product', 'warehouse'])
                ->whereIn('status', ['draft', 'released', 'in_progress'])->orderBy('due_date')->limit(6)->get(),
        ]);
    }

    public function inventory(Request $request): View
    {
        $filters = $request->validate([
            'warehouse' => ['nullable', 'integer', 'exists:warehouses,id'],
            'q' => ['nullable', 'string', 'max:80'],
        ]);

        $stocks = WarehouseStock::query()->with(['warehouse', 'product'])
            ->when($filters['warehouse'] ?? null, fn ($query, $warehouse) => $query->where('warehouse_id', $warehouse))
            ->when($filters['q'] ?? null, function ($query, $search): void {
                $escaped = addcslashes($search, '%_\\');
                $query->whereHas('product', fn ($product) => $product
                    ->where(fn ($match) => $match->where('sku', 'like', "%{$escaped}%")
                        ->orWhere('name', 'like', "%{$escaped}%")));
            })
            ->orderBy('warehouse_id')->orderBy('inventory_product_id')->orderBy('expires_at')
            ->paginate(30)->withQueryString();

        return view('pages.warehouse.inventory', [
            'stocks' => $stocks,
            'warehouses' => Warehouse::query()->where('active', true)->orderBy('name')->get(),
            'products' => InventoryProduct::query()->where('active', true)->orderBy('sku')->get(),
            'filters' => $filters,
        ]);
    }

    public function receive(Request $request, InventoryService $inventory): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'inventory_product_id' => ['required', 'integer', 'exists:inventory_products,id'],
            'batch_number' => ['required', 'string', 'max:48'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000000'],
            'expires_at' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $inventory->receive(
            Warehouse::query()->findOrFail($data['warehouse_id']),
            InventoryProduct::query()->findOrFail($data['inventory_product_id']),
            (int) $data['quantity'], trim($data['batch_number']), $data['expires_at'] ?? null,
            $request->user(), (string) ($data['note'] ?? ''),
        );

        return back()->with('success', '入庫完成，庫存異動已記錄。');
    }

    public function adjust(Request $request, WarehouseStock $stock, InventoryService $inventory): RedirectResponse
    {
        $data = $request->validate([
            'new_quantity' => ['required', 'integer', 'min:0', 'max:100000000'],
            'note' => ['required', 'string', 'max:500'],
        ]);
        $inventory->adjustTo($stock, (int) $data['new_quantity'], $request->user(), $data['note']);

        return back()->with('success', '盤點調整完成。');
    }

    public function movements(Request $request): View
    {
        $filters = $request->validate([
            'warehouse' => ['nullable', 'integer', 'exists:warehouses,id'],
            'product' => ['nullable', 'integer', 'exists:inventory_products,id'],
            'type' => ['nullable', 'string', 'max:32'],
        ]);

        $movements = StockMovement::query()->with(['warehouse', 'product', 'creator'])
            ->when($filters['warehouse'] ?? null, fn ($query, $value) => $query->where('warehouse_id', $value))
            ->when($filters['product'] ?? null, fn ($query, $value) => $query->where('inventory_product_id', $value))
            ->when($filters['type'] ?? null, fn ($query, $value) => $query->where('type', $value))
            ->latest('occurred_at')->paginate(40)->withQueryString();

        return view('pages.warehouse.movements', [
            'movements' => $movements,
            'warehouses' => Warehouse::query()->orderBy('name')->get(),
            'products' => InventoryProduct::query()->orderBy('sku')->get(),
            'filters' => $filters,
        ]);
    }
}
