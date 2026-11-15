<?php

namespace App\Support\Issue;

use App\Enums\IssueStatus;
use App\Models\File as FileModel;
use App\Models\Issue;
use App\Models\IssueComment;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * 問題單的業務規則。
 *
 * 為什麼不寫在 Linker 元件裡：使用者端與管理端是兩個元件，但「怎麼算一次
 * 合法的更新」只有一份。規則放在元件裡的話，第二個元件就會複製貼上，
 * 然後兩邊慢慢長歪。
 *
 * 這一層也是唯一寫 issue_revision 的地方 —— 編輯紀錄不能靠呼叫端記得寫。
 */
class IssueService
{
    /**
     * 建單。
     *
     * code 用「目前最大 id + 1」算，併發下可能撞號，撞到就重算重試。
     * 用 unique 索引接住而不是先 SELECT 再 INSERT：後者在併發下一樣會撞，
     * 只是把窗口變小而已。
     */
    public function create(User $reporter, array $data, array $fileIds = []): Issue
    {
        return DB::transaction(function () use ($reporter, $data, $fileIds) {
            $issue = new Issue($data);
            $issue->user_id = $reporter->id;
            $issue->status = IssueStatus::Open;

            for ($attempt = 0; $attempt < 3; $attempt++) {
                $issue->code = Issue::nextCode();

                try {
                    $issue->save();
                    break;
                } catch (UniqueConstraintViolationException $e) {
                    if ($attempt === 2) {
                        throw $e;
                    }
                }
            }

            $this->syncFiles($issue, $fileIds, $reporter);

            $issue->revisions()->create([
                'user_id' => $reporter->id,
                'user_name' => $reporter->name,
                'changes' => ['status' => ['from' => '', 'to' => IssueStatus::Open->value]],
                'note' => __('issue.revision.created'),
            ]);

            return $issue;
        });
    }

    /**
     * 更新內容，並把改動寫進編輯紀錄。
     *
     * 只記**真的變了**的欄位：把整份表單存成一筆紀錄的話，紀錄會被
     * 「按了儲存但什麼都沒改」洗版，之後沒人想看。
     */
    public function update(Issue $issue, User $editor, array $data, ?array $fileIds = null): Issue
    {
        return DB::transaction(function () use ($issue, $editor, $data, $fileIds) {
            $issue->fill($data);

            $changes = [];

            foreach ($issue->getDirty() as $field => $to) {
                $changes[$field] = [
                    'from' => $this->readable($issue->getOriginal($field)),
                    'to' => $this->readable($to),
                ];
            }

            $issue->save();

            if ($fileIds !== null) {
                $added = $this->syncFiles($issue, $fileIds, $editor);

                if ($added > 0) {
                    $changes['files'] = ['from' => '', 'to' => (string) $added];
                }
            }

            if ($changes !== []) {
                $this->revise($issue, $editor, $changes);
            }

            return $issue;
        });
    }

    /**
     * 狀態轉移。
     *
     * 合法性由 Issue::canTransitionTo() 決定，而**規則只在伺服器**：
     * 前端送 closed 也要先過這一關。回傳 false 代表這個轉移不合法，
     * 呼叫端負責翻成 service kind 的失敗回應。
     */
    public function transition(Issue $issue, User $actor, IssueStatus $target, bool $asHandler): bool
    {
        if (! $issue->canTransitionTo($target, $asHandler)) {
            return false;
        }

        return DB::transaction(function () use ($issue, $actor, $target) {
            $from = $issue->status;

            $issue->status = $target;
            $issue->closed_at = $target->isTerminal() ? now() : null;
            $issue->save();

            $this->revise($issue, $actor, [
                'status' => ['from' => $from->label(), 'to' => $target->label()],
            ]);

            return true;
        });
    }

    /**
     * 指派處理者。
     *
     * 換人時**前一個處理者會被留進接手者**，所以「誰處理過這張單」查得到 ——
     * 這是 handler 與 assignees 分開的實際理由。
     */
    public function assignHandler(Issue $issue, User $actor, ?User $handler): void
    {
        DB::transaction(function () use ($issue, $actor, $handler) {
            $previous = $issue->handler;

            $issue->handler_id = $handler?->id;

            // 剛接手就自動從 Open 推進到處理中，少一個手動步驟
            if ($handler && $issue->status === IssueStatus::Open) {
                $issue->status = IssueStatus::InProgress;
            }

            $issue->save();

            foreach (array_filter([$previous, $handler]) as $user) {
                $issue->assignees()->syncWithoutDetaching([$user->id]);
            }

            $this->revise($issue, $actor, [
                'handler' => [
                    'from' => $previous?->name ?? '',
                    'to' => $handler?->name ?? '',
                ],
            ]);
        });
    }

    /**
     * 留言。
     *
     * 順手推進狀態，因為那是使用者真正想表達的意思：
     *   處理端回覆待處理的單   → 處理中（有人接手了）
     *   開單者回覆等待回覆的單 → 處理中（客戶把資料補上了，球回到我方）
     *
     * 不推進的情況也很多（已處理、已結案），所以用 match 而不是一串 if。
     * 狀態變更照樣寫進編輯紀錄 —— 留言與異動是兩條時間軸，各記各的。
     */
    public function comment(Issue $issue, User $author, string $body, bool $internal = false): IssueComment
    {
        return DB::transaction(function () use ($issue, $author, $body, $internal) {
            $comment = $issue->comments()->make([
                'body' => $body,
                'internal' => $internal,
            ]);

            // user_id / user_name 不在 $fillable：作者不該被表單欄位決定
            $comment->user_id = $author->id;
            $comment->user_name = $author->name;
            $comment->save();

            // 內部備註不推進狀態：那是同事之間的討論，對外沒有進展
            if (! $internal) {
                $this->advanceAfterComment($issue, $author);
            }

            return $comment;
        });
    }

    /** 留言之後的狀態推進。看的是「誰在說話」，不是「誰有權限」 */
    protected function advanceAfterComment(Issue $issue, User $author): void
    {
        $fromHandler = $issue->handler_id === $author->id
            || $issue->assignees()->whereKey($author->id)->exists();

        $target = match (true) {
            $fromHandler && $issue->status === IssueStatus::Open => IssueStatus::InProgress,
            ! $fromHandler && $issue->status === IssueStatus::Pending => IssueStatus::InProgress,
            default => null,
        };

        if ($target === null) {
            return;
        }

        $from = $issue->status;

        $issue->status = $target;
        $issue->save();

        $this->revise($issue, $author, [
            'status' => ['from' => $from->label(), 'to' => $target->label()],
        ], __('issue.revision.by_comment'));
    }

    /** 加接手者。已經在裡面就不重複，也不寫紀錄 */
    public function addAssignees(Issue $issue, User $actor, array $userIds): int
    {
        $existing = $issue->assignees()->pluck('users.id')->all();
        $fresh = array_values(array_diff(array_map('intval', $userIds), $existing));

        if ($fresh === []) {
            return 0;
        }

        DB::transaction(function () use ($issue, $actor, $fresh) {
            $issue->assignees()->syncWithoutDetaching($fresh);

            $names = User::whereKey($fresh)->pluck('name')->implode('、');

            $this->revise($issue, $actor, ['assignees' => ['from' => '', 'to' => $names]]);
        });

        return count($fresh);
    }

    /* ------------------------------------------------------------------ */

    /**
     * 掛附件。
     *
     * file id 是前端送來的，**不可信**：必須是這個人自己上傳的。
     * 這裡不搬檔案（不像頭像那樣 claim），因為附件的生命週期就跟著 file 表走，
     * 單被刪掉時 pivot cascade，檔案本身仍歸使用者所有。
     *
     * @return int 這次新掛上去的數量
     */
    protected function syncFiles(Issue $issue, array $fileIds, User $owner): int
    {
        $ids = collect($fileIds)->map('intval')->filter()->unique();

        if ($ids->isEmpty()) {
            return 0;
        }

        // 只收自己的檔案。別人的 id 直接被這一句濾掉，不用丟例外
        $owned = FileModel::whereKey($ids)->where('user_id', $owner->id)->pluck('id');

        if ($owned->isEmpty()) {
            return 0;
        }

        $before = $issue->files()->count();
        $issue->files()->syncWithoutDetaching($owned->all());

        return $issue->files()->count() - $before;
    }

    protected function revise(Issue $issue, User $actor, array $changes, ?string $note = null): void
    {
        $issue->revisions()->create([
            'user_id' => $actor->id,
            'user_name' => $actor->name,
            'changes' => $changes,
            'note' => $note,
        ]);
    }

    /** enum 存進紀錄要用看得懂的字，不是 case 名稱 */
    protected function readable(mixed $value): string
    {
        if ($value instanceof \BackedEnum) {
            return method_exists($value, 'label') ? $value->label() : (string) $value->value;
        }

        return Str::limit((string) $value, 120);
    }
}
