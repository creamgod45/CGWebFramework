<?php

namespace Tests\Fixtures\Table;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TableOrder extends Model
{
    protected $table = 'table_orders';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['is_paid' => 'boolean', 'status' => TableOrderStatus::class];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(TableCustomer::class, 'customer_id');
    }
}
