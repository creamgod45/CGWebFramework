<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * year / mouth 是 change_budget migration 用迴圈加的，靜態分析讀不出來，所以在這裡寫明。
 *
 * @property int $id
 * @property string $year       四位數年份，例如 "2026"
 * @property string $mouth      兩位數月份，例如 "03"
 * @property string $threshold
 * @property string $value
 * @property int $user_id
 */
class Budget extends Model
{
    protected $fillable = [
        'threshold',
        'value',
        'user_id',
        'mouth',
        'year',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
