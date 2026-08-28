<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 問題單的往返訊息。
 *
 * user_name 是快照，理由跟 IssueRevision 一樣：人被刪掉之後
 * 「這句話是誰說的」不該跟著消失。
 */
class IssueComment extends Model
{
    protected $table = 'issue_comment';

    protected $fillable = ['body', 'internal'];

    protected $casts = ['internal' => 'boolean'];

    public function issue(): BelongsTo
    {
        return $this->belongsTo(Issue::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * 這個人看得到的訊息。
     *
     * 過濾放在查詢層而不是模板的 if：模板漏一個判斷就是內部備註外洩，
     * 而查詢層漏掉的話是「什麼都看不到」—— 前者悄悄出事，後者馬上被發現。
     */
    public function scopeVisibleTo(Builder $query, bool $canSeeInternal): Builder
    {
        return $canSeeInternal ? $query : $query->where('internal', false);
    }
}
