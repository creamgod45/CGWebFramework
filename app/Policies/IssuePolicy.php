<?php

namespace App\Policies;

use App\Models\Issue;
use App\Models\User;

/**
 * 問題單的授權。
 *
 * 三種身分，權限不同：
 *   開單者   —— 看得到、能補內容、能確認關單
 *   處理者   —— 看得到、能改狀態、能轉單
 *   管理員   —— 全部
 *
 * 「是不是管理員」集中在 isAdmin()，改判斷方式只要動這一支。
 */
class IssuePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    /** 管理端列表：只有管理員 */
    public function viewAdmin(User $user): bool
    {
        return $this->isAdmin($user);
    }

    public function view(User $user, Issue $issue): bool
    {
        return $this->involved($user, $issue) || $this->isAdmin($user);
    }

    public function create(User $user): bool
    {
        return true;
    }

    /** 開單者可以改內容，但關單之後不行；管理員不受限 */
    public function update(User $user, Issue $issue): bool
    {
        if ($this->isAdmin($user)) {
            return true;
        }

        return $issue->user_id === $user->id && ! $issue->isClosed();
    }

    /** 改狀態：開單者只能走 allowedForReporter，處理者與管理員走 allowedForHandler */
    public function transition(User $user, Issue $issue): bool
    {
        return $this->involved($user, $issue) || $this->isAdmin($user);
    }

    /**
     * 留言：跟這張單有關的人都可以（開單者、處理者、接手者）＋管理員。
     * 已結案的單不能再留言 —— 要繼續談就重開。
     */
    public function comment(User $user, Issue $issue): bool
    {
        if ($issue->isClosed()) {
            return false;
        }

        return $this->involved($user, $issue) || $this->isAdmin($user);
    }

    /**
     * 內部備註：只有處理端看得到，開單者看不到。
     *
     * 「接手者」也算處理端 —— 他們是被拉進來幫忙的同事，不是客戶。
     * 但開單者就算同時是接手者也看得到（那是同一個人的情況，無所謂）。
     */
    public function viewInternal(User $user, Issue $issue): bool
    {
        if ($this->isAdmin($user)) {
            return true;
        }

        return $issue->handler_id === $user->id
            || $issue->assignees()->whereKey($user->id)->exists();
    }

    /** 指派處理者 / 接手者：只有管理員與現任處理者 */
    public function assign(User $user, Issue $issue): bool
    {
        return $this->isAdmin($user) || $issue->handler_id === $user->id;
    }

    public function delete(User $user, Issue $issue): bool
    {
        return $this->isAdmin($user);
    }

    /* ------------------------------------------------------------------ */

    protected function involved(User $user, Issue $issue): bool
    {
        return $issue->user_id === $user->id
            || $issue->handler_id === $user->id
            || $issue->assignees()->whereKey($user->id)->exists();
    }

    /**
     * 管理員判斷。
     *
     * spatie/laravel-permission 有裝，但 User 不一定 use HasRoles ——
     * 所以先看有沒有那支方法再呼叫，沒有就退回 config 的白名單。
     * 這樣不管專案用哪一種角色機制都接得上，也不會在還沒設定角色時直接壞掉。
     */
    protected function isAdmin(User $user): bool
    {
        if (method_exists($user, 'hasRole')) {
            return (bool) $user->hasRole(config('issue.admin_role', 'admin'));
        }

        return in_array($user->id, (array) config('issue.admin_ids', []), true);
    }
}
