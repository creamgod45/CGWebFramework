<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class File extends Model
{
    protected $table = 'file';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
