<?php

namespace App\Models;

use Database\Factories\WarehouseStockFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

#[Fillable(['warehouse_id', 'inventory_product_id', 'batch_number', 'quantity', 'reserved_quantity', 'expires_at'])]
/**
 * @property int $id
 * @property int $warehouse_id
 * @property int $inventory_product_id
 * @property int $quantity
 * @property int $reserved_quantity
 * @property Carbon|null $expires_at
 * @property string|null $batch_number
 */
class WarehouseStock extends Model
{
    /** @use HasFactory<WarehouseStockFactory> */
    use HasFactory;

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return BelongsTo<InventoryProduct, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(InventoryProduct::class, 'inventory_product_id');
    }

    public function transferItems(): HasMany
    {
        return $this->hasMany(StockTransferItem::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function availableQuantity(): int
    {
        return max(0, $this->quantity - $this->reserved_quantity);
    }

    protected function casts(): array
    {
        return [
            'expires_at' => 'date',
            'quantity' => 'integer',
            'reserved_quantity' => 'integer',
        ];
    }
}
