<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

#[Fillable(['name', 'email', 'phone', 'address', 'city', 'state', 'country', 'zip_code', 'avatar'])]
class Customer extends Model
{
    protected $table = 'customer';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** 頭像網址；沒上傳過回 null，讓 view 自己決定 placeholder */
    public function avatarUrl(): ?string
    {
        return $this->avatar ? Storage::disk('public')->url($this->avatar) : null;
    }

    /** 給前端 customerEdit 事件用的資料，只帶表單欄位 */
    public function toFormArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'address' => $this->address,
            'city' => $this->city,
            'state' => $this->state,
            'country' => $this->country,
            'zip_code' => $this->zip_code,
        ];
    }
}
