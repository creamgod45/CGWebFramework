<?php

namespace App\Models;

use Database\Factories\InventoryProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['sku', 'name', 'category', 'type', 'unit', 'unit_weight_grams', 'minimum_stock', 'active'])]
class InventoryProduct extends Model
{
    /** @use HasFactory<InventoryProductFactory> */
    use HasFactory;

    public function stocks(): HasMany
    {
        return $this->hasMany(WarehouseStock::class);
    }

    public function bomItems(): HasMany
    {
        return $this->hasMany(BillOfMaterial::class, 'product_id');
    }

    public function usedInBoms(): HasMany
    {
        return $this->hasMany(BillOfMaterial::class, 'material_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'minimum_stock' => 'integer',
            'unit_weight_grams' => 'integer',
        ];
    }
}
