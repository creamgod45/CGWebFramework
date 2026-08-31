<?php

namespace App\Policies;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class TicketPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * 開單者與被指派的處理者才看得到。
     *
     * 這裡不能回 true —— /render-blade 是公開路由，mode=detail 收的是
     * 前端送來的 id，唯一擋住「換個號碼看別人的單」的就是這個判斷。
     */
    public function view(User $user, Ticket $ticket): bool
    {
        return $this->owns($user, $ticket);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Ticket $ticket): bool
    {
        return $this->owns($user, $ticket);
    }

    public function delete(User $user, Ticket $ticket): bool
    {
        return $ticket->user_id === $user->id;
    }

    public function restore(User $user, Ticket $ticket): bool
    {
        return $ticket->user_id === $user->id;
    }

    public function forceDelete(User $user, Ticket $ticket): bool
    {
        return false;
    }

    protected function owns(User $user, Ticket $ticket): bool
    {
        return $ticket->user_id === $user->id || $ticket->assign_user_id === $user->id;
    }
}
