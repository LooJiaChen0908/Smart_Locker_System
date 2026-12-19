<?php

namespace App\Policies;

use App\Models\Locker;
use App\Models\User;

class LockerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === 'admin';
    }

    public function view(User $user, Locker $locker): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function updateStatus(User $user, Locker $locker): bool
    {
        return $this->view($user, $locker);
    }

    public function assign(User $user, Locker $locker): bool
    {
        return $this->view($user, $locker);
    }
}
