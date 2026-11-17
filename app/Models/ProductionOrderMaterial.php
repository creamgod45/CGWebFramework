<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'production_order_id', 'inventory_product_id', 'quantity_per_unit',
    'scrap_rate', 'required_quantity', 'consumed_quantity',
])]
class ProductionOrderMaterial extends Model
{
    public function order(): BelongsTo
    {
        return $this->belongsTo(ProductionOrder::class, 'production_order_id');
    }

    /** @return BelongsTo<InventoryProduct, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(InventoryProduct::class, 'inventory_product_id');
    }

    protected function casts(): array
    {
        return [
            'quantity_per_unit' => 'decimal:4',
            'scrap_rate' => 'decimal:2',
            'required_quantity' => 'integer',
            'consumed_quantity' => 'integer',
        ];
    }
}
