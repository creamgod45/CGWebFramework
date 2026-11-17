<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'material_request_id', 'inventory_product_id', 'requested_quantity',
    'approved_quantity', 'issued_quantity', 'note',
])]
/**
 * @property int $id
 * @property int $requested_quantity
 * @property int $approved_quantity
 * @property int $issued_quantity
 */
class MaterialRequestItem extends Model
{
    public function request(): BelongsTo
    {
        return $this->belongsTo(MaterialRequest::class, 'material_request_id');
    }

    /** @return BelongsTo<InventoryProduct, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(InventoryProduct::class, 'inventory_product_id');
    }

    protected function casts(): array
    {
        return [
            'requested_quantity' => 'integer',
            'approved_quantity' => 'integer',
            'issued_quantity' => 'integer',
        ];
    }
}
