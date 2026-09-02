<?php

namespace App\Http\Controllers;

use App\Models\StockTransfer;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Traits\CanRenderCallSafely;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class TestWarehouseTransferController extends Controller
{
    use CanRenderCallSafely;

    public function index(): View
    {
        return view('pages.test.stateless-transfer', [
            'warehouses' => $this->warehouses(),
            'requestId' => (string) Str::uuid(),
        ]);
    }

    public function renderCallSafely(array $params = [], string $method = 'components'): View
    {
        abort_unless(auth()->check(), 403);

        return match ((string) ($params['mode'] ?? '')) {
            'destinations' => view('partials.test.warehouse-transfer.destinations', [
                'destinationWarehouses' => $this->warehouses((int) ($params['source_warehouse_id'] ?? 0)),
            ]),
            'products' => view('partials.test.warehouse-transfer.products', [
                'stocks' => $this->productStocks(
                    (int) ($params['source_warehouse_id'] ?? 0),
                    (string) ($params['query'] ?? ''),
                ),
            ]),
            'selected-stock' => view('partials.test.warehouse-transfer.selected-stock', [
                'stock' => $this->stock((int) ($params['warehouse_stock_id'] ?? 0)),
            ]),
            'receipt' => view('partials.test.warehouse-transfer.receipt', [
                'transfer' => $this->transfer((int) ($params['transfer_id'] ?? 0)),
            ]),
            default => abort(404),
        };
    }

    private function warehouses(int $exceptId = 0): Collection
    {
        return Warehouse::query()
            ->where('active', true)
            ->when($exceptId > 0, fn ($query) => $query->whereKeyNot($exceptId))
            ->orderBy('name')
            ->get();
    }

    private function productStocks(int $warehouseId, string $query): Collection
    {
        $query = trim($query);

        if ($warehouseId < 1 || mb_strlen($query) < 2) {
            return collect();
        }

        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query);

        return WarehouseStock::query()
            ->with('product')
            ->where('warehouse_id', $warehouseId)
            ->whereColumn('quantity', '>', 'reserved_quantity')
            ->whereHas('product', fn ($productQuery) => $productQuery
                ->where('active', true)
                ->where(fn ($match) => $match
                    ->where('sku', 'like', "%{$escaped}%")
                    ->orWhere('name', 'like', "%{$escaped}%")))
            ->orderBy('expires_at')
            ->limit(8)
            ->get();
    }

    private function stock(int $stockId): ?WarehouseStock
    {
        return WarehouseStock::query()
            ->with(['warehouse', 'product'])
            ->find($stockId);
    }

    private function transfer(int $transferId): StockTransfer
    {
        return StockTransfer::query()
            ->with(['sourceWarehouse', 'destinationWarehouse', 'items'])
            ->where('requested_by', auth()->id())
            ->findOrFail($transferId);
    }
}
