<?php

namespace Tests\Fixtures\Table;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TableCustomer extends Model
{
    protected $table = 'table_customers';

    protected $guarded = [];

    public $timestamps = false;

    public function orders(): HasMany
    {
        return $this->hasMany(TableOrder::class, 'customer_id');
    }
}
