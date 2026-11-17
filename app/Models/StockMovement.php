<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

#[Fillable([
    'warehouse_id', 'inventory_product_id', 'warehouse_stock_id', 'created_by', 'number',
    'type', 'batch_number', 'quantity_delta', 'balance_after', 'reference_type',
    'reference_id', 'note', 'occurred_at',
])]
class StockMovement extends Model
{
    /** 異動類型與顯示名稱。篩選列、驗證規則、列表標籤共用這一份 */
    public const TYPES = [
        'receipt' => '一般入庫',
        'adjustment' => '盤點調整',
        'material_issue' => '申請領料',
        'production_consume' => '製令投料',
        'production_output' => '完工入庫',
        'issue' => '一般出庫',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('庫存異動帳不可修改。'));
        static::deleting(fn () => throw new LogicException('庫存異動帳不可刪除。'));
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(InventoryProduct::class, 'inventory_product_id');
    }

    public function stock(): BelongsTo
    {
        return $this->belongsTo(WarehouseStock::class, 'warehouse_stock_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    protected function casts(): array
    {
        return [
            'quantity_delta' => 'integer',
            'balance_after' => 'integer',
            'occurred_at' => 'datetime',
        ];
    }
}
