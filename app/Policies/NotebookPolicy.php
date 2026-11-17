<?php

namespace App\Policies;

use App\Models\Notebook;
use App\Models\User;

class NotebookPolicy
{
    public function view(User $user, Notebook $notebook): bool
    {
        return $notebook->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Notebook $notebook): bool
    {
        return $notebook->user_id === $user->id;
    }

    public function delete(User $user, Notebook $notebook): bool
    {
        return $notebook->user_id === $user->id;
    }
}
