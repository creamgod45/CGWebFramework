<?php

namespace App\Policies;

use App\Models\User;
use Auth;
use Illuminate\Auth\Access\HandlesAuthorization;

class TestLinkerPolicy
{
    use HandlesAuthorization;

    public function example(User $user): bool
    {
        return Auth::check();
    }

    public function pow(User $user): bool
    {
        return Auth::check();
    }

    public function loadTestSpec1(User $user): bool
    {
        return Auth::check();
    }
}
