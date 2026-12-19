<?php

namespace App\Policies;

use App\Models\Parcel;
use App\Models\User;

class ParcelPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === 'admin';
    }

    public function view(User $user, Parcel $parcel): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Parcel $parcel): bool
    {
        return $this->view($user, $parcel) && $parcel->isEditable();
    }

    public function cancel(User $user, Parcel $parcel): bool
    {
        return $this->update($user, $parcel);
    }

    public function ready(User $user, Parcel $parcel): bool
    {
        return $this->view($user, $parcel) && $parcel->status === Parcel::PENDING;
    }

    public function assignLocker(User $user, Parcel $parcel): bool
    {
        return $this->view($user, $parcel) && $parcel->isEditable();
    }
}
