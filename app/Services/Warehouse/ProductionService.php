<?php

namespace App\Services\Warehouse;

use App\Models\ProductionOrder;
use App\Models\User;
use App\Models\WarehouseStock;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductionService
{
    public function __construct(private readonly InventoryService $inventory) {}

    public function release(ProductionOrder $order): ProductionOrder
    {
        return DB::transaction(function () use ($order): ProductionOrder {
            $locked = $this->lock($order);
            $this->expect($locked, ['draft'], '只有草稿製令可以發放。');
            $locked->load('product.bomItems.material');

            if ($locked->product->bomItems->isEmpty()) {
                throw ValidationException::withMessages(['bom' => '成品尚未設定 BOM，無法發放製令。']);
            }

            $locked->materials()->delete();

            foreach ($locked->product->bomItems as $bom) {
                $required = (int) ceil((float) $bom->quantity * $locked->planned_quantity * (1 + ((float) $bom->scrap_rate / 100)));
                $available = WarehouseStock::query()
                    ->where('warehouse_id', $locked->warehouse_id)
                    ->where('inventory_product_id', $bom->material_id)
                    ->where(fn ($query) => $query->whereNull('expires_at')->orWhereDate('expires_at', '>=', today()))
                    ->selectRaw('coalesce(sum(quantity - reserved_quantity), 0) as available')
                    ->value('available');

                if ((int) $available < $required) {
                    throw ValidationException::withMessages([
                        'stock' => "{$bom->material->sku} {$bom->material->name} 可用庫存僅 {$available} {$bom->material->unit}，製令需求 {$required} {$bom->material->unit}。",
                    ]);
                }

                $locked->materials()->create([
                    'inventory_product_id' => $bom->material_id,
                    'quantity_per_unit' => $bom->quantity,
                    'scrap_rate' => $bom->scrap_rate,
                    'required_quantity' => $required,
                    'consumed_quantity' => 0,
                ]);
            }

            $locked->update(['status' => 'released', 'released_at' => now()]);

            return $locked->refresh();
        }, 3);
    }

    public function start(ProductionOrder $order, User $user): ProductionOrder
    {
        return DB::transaction(function () use ($order, $user): ProductionOrder {
            $locked = $this->lock($order);
            $this->expect($locked, ['released'], '只有已發放製令可以開工。');
            $locked->load(['warehouse', 'materials.product']);

            foreach ($locked->materials as $material) {
                $this->inventory->issue(
                    $locked->warehouse,
                    $material->product,
                    $material->required_quantity,
                    $user,
                    "製令 {$locked->number} 投料",
                    $locked,
                    'production_consume',
                );
                $material->update(['consumed_quantity' => $material->required_quantity]);
            }

            $locked->update(['status' => 'in_progress', 'started_at' => now()]);

            return $locked->refresh();
        }, 3);
    }

    public function complete(ProductionOrder $order, User $user, int $quantity, ?string $batchNumber = null): ProductionOrder
    {
        return DB::transaction(function () use ($order, $user, $quantity, $batchNumber): ProductionOrder {
            $locked = $this->lock($order);
            $this->expect($locked, ['in_progress'], '只有生產中的製令可以報工入庫。');
            $remaining = $locked->planned_quantity - $locked->completed_quantity;

            if ($quantity < 1 || $quantity > $remaining) {
                throw ValidationException::withMessages([
                    'quantity' => "完工數量必須介於 1 與剩餘數量 {$remaining} 之間。",
                ]);
            }

            $locked->load(['warehouse', 'product']);
            $batch = filled($batchNumber) ? trim((string) $batchNumber) : 'WO-'.$locked->number;

            $this->inventory->receive(
                $locked->warehouse,
                $locked->product,
                $quantity,
                $batch,
                null,
                $user,
                "製令 {$locked->number} 完工入庫",
                $locked,
                'production_output',
            );

            $completed = $locked->completed_quantity + $quantity;
            $locked->update([
                'completed_quantity' => $completed,
                'status' => $completed >= $locked->planned_quantity ? 'completed' : 'in_progress',
                'completed_at' => $completed >= $locked->planned_quantity ? now() : null,
            ]);

            return $locked->refresh();
        }, 3);
    }

    public function cancel(ProductionOrder $order): ProductionOrder
    {
        return DB::transaction(function () use ($order): ProductionOrder {
            $locked = $this->lock($order);
            $this->expect($locked, ['draft', 'released'], '已開工或已完成的製令不可取消。');
            $locked->update(['status' => 'cancelled']);

            return $locked->refresh();
        }, 3);
    }

    private function lock(ProductionOrder $order): ProductionOrder
    {
        return ProductionOrder::query()->lockForUpdate()->findOrFail($order->id);
    }

    private function expect(ProductionOrder $order, array $statuses, string $message): void
    {
        if (! in_array($order->status, $statuses, true)) {
            throw ValidationException::withMessages(['status' => $message]);
        }
    }
}
