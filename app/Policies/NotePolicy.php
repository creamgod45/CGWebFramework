<?php

namespace App\Policies;

use App\Models\Note;
use App\Models\User;

/**
 * 筆記是私人的：只有擁有者能做任何事。
 * 沒有「公開分享」的概念 —— 要加的話是另一張表（share），不是在這裡放寬。
 */
class NotePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Note $note): bool
    {
        return $note->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Note $note): bool
    {
        return $note->user_id === $user->id;
    }

    public function delete(User $user, Note $note): bool
    {
        return $note->user_id === $user->id;
    }
}
