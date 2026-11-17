<?php

namespace App\Models;

use App\Enums\IssueCategory;
use App\Enums\IssueProduct;
use App\Enums\IssueStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Issue extends Model
{
    protected $table = 'issue';

    /**
     * user_id / status / code / closed_at 刻意不在這裡：
     * 開單者、狀態、單號、關單時間都不該被表單欄位決定。
     * 狀態走 transitionTo()，那裡有轉移規則。
     */
    protected $fillable = ['customer_id', 'product', 'category', 'subject', 'description', 'user_id', 'user_name', 'changes', 'note', 'body', 'internal'];

    protected $casts = [
        'product' => IssueProduct::class,
        'category' => IssueCategory::class,
        'status' => IssueStatus::class,
        'closed_at' => 'datetime',
    ];

    /* 關聯 -------------------------------------------------------------- */

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** 處理者：這張單現在歸誰，只有一個 */
    /** @return BelongsTo<User, $this> */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handler_id');
    }

    /**
     * 接手者：有誰參與過，會累積。
     * 跟 handler 是兩件事 —— 轉單之後前一個人仍然查得到自己處理過什麼。
     */
    /** @return BelongsToMany<User, $this> */
    public function assignees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'pivot_issue_assignee', 'issue_id', 'user_id')
            ->withPivot('created_at');
    }

    /** 附件：走既有的 file 表，中間表只存關聯 */
    public function files(): BelongsToMany
    {
        return $this->belongsToMany(File::class, 'pivot_issue_file', 'issue_id', 'file_id')
            ->withPivot('created_at');
    }

    /**
     * 往返訊息，舊的在前 —— 對話從上往下讀。
     *
     * 排序帶 id 的理由跟編輯紀錄一樣：同一秒內兩則訊息的順序要穩定。
     */
    /** @return HasMany<IssueComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(IssueComment::class)
            ->orderBy('created_at')
            ->orderBy('id');
    }

    /**
     * 編輯紀錄，最新的在前。
     *
     * 排序要帶 id：created_at 是秒級精度，同一秒內存兩次（改完馬上再改、
     * 或一次操作連帶寫兩筆）就會順序不定 —— 畫面上的「最新一筆」會跳來跳去。
     * id 遞增是穩定的第二排序鍵。
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(IssueRevision::class)
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /* 查詢範圍 ---------------------------------------------------------- */

    /** 使用者端：只看得到自己開的單 */
    public function scopeReportedBy(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    /** 我負責或我接手過的 */
    public function scopeInvolving(Builder $query, int $userId): Builder
    {
        return $query->where(function (Builder $q) use ($userId) {
            $q->where('handler_id', $userId)
                ->orWhereHas('assignees', fn (Builder $a) => $a->whereKey($userId));
        });
    }

    public function scopeStatus(Builder $query, ?string $status): Builder
    {
        return $status ? $query->where('status', $status) : $query;
    }

    public function scopeProduct(Builder $query, ?string $product): Builder
    {
        return $product ? $query->where('product', $product) : $query;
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

    /* 行為 -------------------------------------------------------------- */

    /**
     * 單號。用資料表目前的最大 id + 1 而不是 count()：
     * 刪除過的單不該讓號碼重複。併發下可能撞號，所以 code 有 unique，
     * 撞到就重試（見 IssueService::create）。
     */
    public static function nextCode(): string
    {
        $next = ((int) DB::table('issue')->max('id')) + 1;

        return 'ISS-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
    }

    /**
     * 狀態轉移。**規則只在伺服器**，前端送什麼都要過這一關。
     *
     * @param  bool  $asHandler  以處理者身分（管理端）還是開單者身分（使用者端）
     */
    public function canTransitionTo(IssueStatus $target, bool $asHandler): bool
    {
        $allowed = $asHandler
            ? $this->status->allowedForHandler()
            : $this->status->allowedForReporter();

        return in_array($target, $allowed, true);
    }

    public function isClosed(): bool
    {
        return $this->status->isTerminal();
    }

    public function excerpt(int $length = 120): string
    {
        return Str::limit(
            preg_replace('/\s+/u', ' ', (string) $this->description) ?? '',
            $length
        );
    }
}
