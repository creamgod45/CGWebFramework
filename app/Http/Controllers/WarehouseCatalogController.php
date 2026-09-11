<?php

namespace App\Http\Controllers;

use App\Models\BillOfMaterial;
use App\Models\InventoryProduct;
use App\Models\Warehouse;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WarehouseCatalogController extends Controller
{
    public function index(): View
    {
        return view('pages.warehouse.catalog', [
            'warehouses' => Warehouse::query()->orderBy('code')->get(),
            'products' => InventoryProduct::query()->with('bomItems.material')->orderBy('sku')->get(),
            'materials' => InventoryProduct::query()->whereIn('type', ['material', 'consumable'])
                ->where('active', true)->orderBy('sku')->get(),
        ]);
    }

    public function storeWarehouse(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'alpha_dash:ascii', 'max:16', 'unique:warehouses,code'],
            'name' => ['required', 'string', 'max:128'],
            'city' => ['required', 'string', 'max:64'],
        ]);
        Warehouse::query()->create($data + ['active' => true]);

        return back()->with('success', '倉庫已建立。');
    }

    public function storeProduct(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'sku' => ['required', 'alpha_dash:ascii', 'max:32', 'unique:inventory_products,sku'],
            'name' => ['required', 'string', 'max:160'],
            'category' => ['required', 'string', 'max:64'],
            'type' => ['required', Rule::in(['material', 'finished_good', 'consumable'])],
            'unit' => ['required', 'string', 'max:16'],
            'unit_weight_grams' => ['required', 'integer', 'min:0', 'max:100000000'],
            'minimum_stock' => ['required', 'integer', 'min:0', 'max:100000000'],
        ]);
        InventoryProduct::query()->create($data + ['active' => true]);

        return back()->with('success', '品項已建立。');
    }

    public function updateBom(Request $request, InventoryProduct $product): RedirectResponse
    {
        if ($product->type !== 'finished_good') {
            throw ValidationException::withMessages(['product' => '只有成品可以設定 BOM。']);
        }

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.material_id' => ['nullable', 'integer', 'exists:inventory_products,id'],
            'items.*.quantity' => ['nullable', 'numeric', 'gt:0', 'max:1000000'],
            'items.*.scrap_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);
        $items = collect($data['items'])
            ->filter(fn (array $item): bool => filled($item['material_id'] ?? null))
            ->values();

        if ($items->isEmpty() || $items->contains(fn (array $item): bool => blank($item['quantity'] ?? null))) {
            throw ValidationException::withMessages(['items' => 'BOM 至少需要一項物料與單位用量。']);
        }

        $materialIds = $items->pluck('material_id');

        if ($materialIds->unique()->count() !== $materialIds->count()) {
            throw ValidationException::withMessages(['items' => '同一物料不可重複出現在 BOM。']);
        }

        $validCount = InventoryProduct::query()->whereIn('id', $materialIds)
            ->whereIn('type', ['material', 'consumable'])->count();

        if ($validCount !== $materialIds->unique()->count()) {
            throw ValidationException::withMessages(['items' => 'BOM 僅能使用原料或耗材品項。']);
        }

        DB::transaction(function () use ($product, $items): void {
            $product->bomItems()->delete();
            foreach ($items as $item) {
                BillOfMaterial::query()->create([
                    'product_id' => $product->id,
                    'material_id' => $item['material_id'],
                    'quantity' => $item['quantity'],
                    'scrap_rate' => $item['scrap_rate'] ?? 0,
                ]);
            }
        });

        return back()->with('success', "{$product->sku} 的 BOM 已更新。");
    }
}
