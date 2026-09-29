<?php

namespace App\Models;

use Database\Factories\InventoryProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['sku', 'name', 'category', 'unit', 'unit_weight_grams', 'active'])]
class InventoryProduct extends Model
{
    /** @use HasFactory<InventoryProductFactory> */
    use HasFactory;

    public function stocks(): HasMany
    {
        return $this->hasMany(WarehouseStock::class);
    }

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
