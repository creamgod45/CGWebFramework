<?php

namespace App\Services\Warehouse;

use App\Models\InventoryProduct;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function receive(
        Warehouse $warehouse,
        InventoryProduct $product,
        int $quantity,
        string $batchNumber,
        ?string $expiresAt,
        ?User $user,
        string $note = '',
        ?Model $reference = null,
        string $type = 'receipt',
    ): WarehouseStock {
        if ($quantity < 1) {
            throw ValidationException::withMessages(['quantity' => '入庫數量必須大於 0。']);
        }

        return DB::transaction(function () use ($warehouse, $product, $quantity, $batchNumber, $expiresAt, $user, $note, $reference, $type): WarehouseStock {
            $stock = WarehouseStock::query()
                ->where('warehouse_id', $warehouse->id)
                ->where('inventory_product_id', $product->id)
                ->where('batch_number', $batchNumber)
                ->lockForUpdate()
                ->first();

            if ($stock === null) {
                $stock = WarehouseStock::query()->create([
                    'warehouse_id' => $warehouse->id,
                    'inventory_product_id' => $product->id,
                    'batch_number' => $batchNumber,
                    'quantity' => 0,
                    'reserved_quantity' => 0,
                    'expires_at' => $expiresAt,
                ]);
            } elseif ($expiresAt !== null && ($stock->expires_at === null || Carbon::parse($stock->expires_at)->toDateString() !== $expiresAt)) {
                throw ValidationException::withMessages([
                    'batch_number' => '相同批號已存在，但有效日期不同。',
                ]);
            }

            $stock->increment('quantity', $quantity);
            $stock->refresh();
            $this->record($stock, $quantity, $type, $user, $note, $reference);

            return $stock;
        }, 3);
    }

    /**
     * 依有效日期優先（FEFO）跨批扣庫。
     *
     * @return array<int, array{stock_id:int,batch_number:string,quantity:int}>
     */
    public function issue(
        Warehouse $warehouse,
        InventoryProduct $product,
        int $quantity,
        ?User $user,
        string $note = '',
        ?Model $reference = null,
        string $type = 'issue',
    ): array {
        if ($quantity < 1) {
            throw ValidationException::withMessages(['quantity' => '領料數量必須大於 0。']);
        }

        return DB::transaction(function () use ($warehouse, $product, $quantity, $user, $note, $reference, $type): array {
            $stocks = WarehouseStock::query()
                ->where('warehouse_id', $warehouse->id)
                ->where('inventory_product_id', $product->id)
                ->whereColumn('quantity', '>', 'reserved_quantity')
                ->where(fn ($query) => $query->whereNull('expires_at')->orWhereDate('expires_at', '>=', today()))
                ->orderByRaw('case when expires_at is null then 1 else 0 end')
                ->orderBy('expires_at')
                ->orderBy('created_at')
                ->lockForUpdate()
                ->get();

            $available = $stocks->sum(fn (WarehouseStock $stock): int => $stock->availableQuantity());

            if ($available < $quantity) {
                throw ValidationException::withMessages([
                    'stock' => "{$product->sku} {$product->name} 可用庫存僅 {$available} {$product->unit}，需求為 {$quantity} {$product->unit}。",
                ]);
            }

            $remaining = $quantity;
            $allocations = [];

            foreach ($stocks as $stock) {
                $taken = min($remaining, $stock->availableQuantity());

                if ($taken < 1) {
                    continue;
                }

                $stock->decrement('quantity', $taken);
                $stock->refresh();
                $this->record($stock, -$taken, $type, $user, $note, $reference);
                $allocations[] = [
                    'stock_id' => $stock->id,
                    'batch_number' => $stock->batch_number,
                    'quantity' => $taken,
                ];
                $remaining -= $taken;

                if ($remaining === 0) {
                    break;
                }
            }

            return $allocations;
        }, 3);
    }

    public function adjustTo(WarehouseStock $stock, int $newQuantity, ?User $user, string $note): WarehouseStock
    {
        return DB::transaction(function () use ($stock, $newQuantity, $user, $note): WarehouseStock {
            $locked = WarehouseStock::query()->lockForUpdate()->findOrFail($stock->id);

            if ($newQuantity < $locked->reserved_quantity) {
                throw ValidationException::withMessages([
                    'new_quantity' => "盤點後數量不可低於已保留數量 {$locked->reserved_quantity}。",
                ]);
            }

            $delta = $newQuantity - $locked->quantity;

            if ($delta === 0) {
                throw ValidationException::withMessages(['new_quantity' => '盤點數量與目前庫存相同。']);
            }

            $locked->update(['quantity' => $newQuantity]);
            $this->record($locked, $delta, 'adjustment', $user, $note);

            return $locked->refresh();
        }, 3);
    }

    private function record(
        WarehouseStock $stock,
        int $quantityDelta,
        string $type,
        ?User $user,
        string $note,
        ?Model $reference = null,
    ): StockMovement {
        return StockMovement::query()->create([
            'warehouse_id' => $stock->warehouse_id,
            'inventory_product_id' => $stock->inventory_product_id,
            'warehouse_stock_id' => $stock->id,
            'created_by' => $user?->id,
            'number' => 'MV-'.now()->format('ymdHis').'-'.Str::upper(Str::random(6)),
            'type' => $type,
            'batch_number' => $stock->batch_number,
            'quantity_delta' => $quantityDelta,
            'balance_after' => $stock->quantity,
            'reference_type' => $reference?->getMorphClass(),
            'reference_id' => $reference?->getKey(),
            'note' => filled($note) ? $note : null,
            'occurred_at' => now(),
        ]);
    }
}
