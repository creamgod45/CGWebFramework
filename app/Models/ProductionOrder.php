<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'number', 'product_id', 'warehouse_id', 'created_by', 'status', 'planned_quantity',
    'completed_quantity', 'planned_start_date', 'due_date', 'released_at', 'started_at',
    'completed_at', 'notes',
])]
/**
 * @property int $planned_quantity
 * @property int $completed_quantity
 */
class ProductionOrder extends Model
{
    public const STATUSES = ['draft', 'released', 'in_progress', 'completed', 'cancelled'];

    /** @return BelongsTo<InventoryProduct, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(InventoryProduct::class, 'product_id');
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<ProductionOrderMaterial, $this> */
    public function materials(): HasMany
    {
        return $this->hasMany(ProductionOrderMaterial::class);
    }

    protected function casts(): array
    {
        return [
            'planned_quantity' => 'integer',
            'completed_quantity' => 'integer',
            'planned_start_date' => 'date',
            'due_date' => 'date',
            'released_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }
}
