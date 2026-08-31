<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 問題單的編輯紀錄。
 *
 * user_name 是**快照**：使用者被刪掉之後 user_id 會變 null，
 * 但「這行是誰改的」不該跟著消失。稽核紀錄要能獨立存在。
 */
class IssueRevision extends Model
{
    protected $table = 'issue_revision';

    public $timestamps = false;

    protected $fillable = ['user_id', 'user_name', 'changes', 'note'];

    protected $casts = [
        'changes' => 'array',
        'created_at' => 'datetime',
    ];

    public function issue(): BelongsTo
    {
        return $this->belongsTo(Issue::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * 「主旨：舊值 → 新值」的可讀清單。
     * 值一律當純文字處理，模板用 {{ }} 輸出。
     *
     * @return array<int, array{field: string, from: string, to: string}>
     */
    public function lines(): array
    {
        return collect($this->changes ?? [])
            ->map(fn (array $change, string $field) => [
                'field' => __('issue.field.'.$field),
                'from' => (string) ($change['from'] ?? ''),
                'to' => (string) ($change['to'] ?? ''),
            ])
            ->values()
            ->all();
    }
}
