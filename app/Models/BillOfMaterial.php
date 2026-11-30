<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['product_id', 'material_id', 'quantity', 'scrap_rate'])]
class BillOfMaterial extends Model
{
    protected $table = 'bills_of_materials';

    /** @return BelongsTo<InventoryProduct, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(InventoryProduct::class, 'product_id');
    }

    /** @return BelongsTo<InventoryProduct, $this> */
    public function material(): BelongsTo
    {
        return $this->belongsTo(InventoryProduct::class, 'material_id');
    }

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'scrap_rate' => 'decimal:2'];
    }
}
