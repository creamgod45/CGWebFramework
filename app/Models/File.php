<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** @property-read string|null $url */
class File extends Model
{
    protected $table = 'file';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * 對外網址。走 Storage facade，磁碟換成 S3 之類的也不用改呼叫端。
     *
     * 存取用 $file->url。
     */
    protected function url(): Attribute
    {
        return Attribute::get(function (): ?string {
            if (blank($this->path) || blank($this->disk)) {
                return null;
            }

            return Storage::disk($this->disk)->url($this->path);
        });
    }

    /** 給人看的大小，size 欄位是字串型別的 bytes */
    protected function humanSize(): Attribute
    {
        return Attribute::get(function (): string {
            $bytes = (float) $this->size;
            $units = ['B', 'KB', 'MB', 'GB', 'TB'];
            $unit = 0;

            while ($bytes >= 1024 && $unit < count($units) - 1) {
                $bytes /= 1024;
                $unit++;
            }

            return ($unit === 0 ? (int) $bytes : round($bytes, 1)).' '.$units[$unit];
        });
    }

    public function exists(): bool
    {
        return filled($this->path) && Storage::disk($this->disk)->exists($this->path);
    }

    /**
     * FileDropBuilder::existing() 吃的格式。
     *
     * name 用 original_name（使用者看得懂的顯示名稱），
     * 不是 filename —— 那是隨機字串。
     */
    public function toFileDropArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->original_name ?: $this->filename,
            'size' => (int) $this->size,
            'mime' => $this->mime_type,
            'url' => $this->url,
        ];
    }
}
