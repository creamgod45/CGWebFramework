<?php

namespace App\Models;

use App\Observers\TicketObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

#[ObservedBy([TicketObserver::class])]
class Ticket extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'code',
        'title',
        'description',
        'product',
        'category',
        'status',
        'user_id',
        'enable',
        'assign_user_id',
        'closed_at',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assign_user_id');
    }

    protected function casts(): array
    {
        return [
            'enable' => 'boolean',
        ];
    }

    /**
     * 關鍵字：單號、主旨、內容。
     * LIKE 的萬用字元要逃逸，否則使用者輸入 % 就是全表掃描。
     */
    public function scopeMatching(Builder $query, ?string $keyword): Builder
    {
        $keyword = trim((string) $keyword);

        if ($keyword === '') {
            return $query;
        }

        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $keyword);

        return $query->where(function (Builder $q) use ($escaped) {
            $q->where('code', 'like', '%'.$escaped.'%')
                ->orWhere('subject', 'like', '%'.$escaped.'%')
                ->orWhere('description', 'like', '%'.$escaped.'%');
        });
    }

    /** 使用者端：只看得到自己開的單 */
    public function scopeReportedBy(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    public function scopeStatus(Builder $query, ?string $status): Builder
    {
        return $status ? $query->where('status', $status) : $query;
    }

    public function scopeProduct(Builder $query, ?string $product): Builder
    {
        return $product ? $query->where('product', $product) : $query;
    }

    public static function nextCode(): string
    {
        $next = ((int) DB::table('tickets')->max('id')) + 1;

        return 'TICKET-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
    }
}
