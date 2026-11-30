<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

class Note extends Model
{
    protected $table = 'note';

    /**
     * user_id 與 archived_at 刻意不在這裡：
     * 擁有權由 controller 指派，封存走專用的動作，都不該被表單欄位決定。
     */
    protected $fillable = ['notebook_id', 'title', 'body', 'pinned'];

    protected $casts = [
        'pinned' => 'boolean',
        'archived_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function notebook(): BelongsTo
    {
        return $this->belongsTo(Notebook::class);
    }

    /**
     * 中間表叫 pivot_note_tag、外鍵叫 note_tag_id —— 兩個都不是 Eloquent 猜得到的
     * （它會猜 note_note_tag / tag_id），所以全部明寫。
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(NoteTag::class, 'pivot_note_tag', 'note_id', 'note_tag_id');
    }

    /* 查詢範圍 ---------------------------------------------------------- */

    public function scopeOwnedBy(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    public function scopeArchived(Builder $query, bool $archived): Builder
    {
        return $archived ? $query->whereNotNull('archived_at') : $query->whereNull('archived_at');
    }

    /**
     * 關鍵字搜尋。
     *
     * 只用 LIKE：這個規模不值得上全文索引，而且 MySQL 的 FULLTEXT 對
     * 中日韓要另外設定 ngram parser，成本比效益高。
     * % 與 _ 要逃逸，否則使用者輸入的 % 會變成「全部符合」。
     */
    public function scopeMatching(Builder $query, ?string $keyword): Builder
    {
        $keyword = trim((string) $keyword);

        if ($keyword === '') {
            return $query;
        }

        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $keyword);

        return $query->where(function (Builder $q) use ($escaped) {
            $q->where('title', 'like', '%'.$escaped.'%')
                ->orWhere('body', 'like', '%'.$escaped.'%');
        });
    }

    /* 顯示用 ------------------------------------------------------------ */

    public function excerpt(int $length = 120): string
    {
        return Str::limit(preg_replace('/\s+/u', ' ', (string) $this->body) ?? '', $length);
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }
}
