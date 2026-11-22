<?php

namespace App\Policies;

use App\Models\User;
use App\Modules\Position\Models\Position;

class PositionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('access-admin');
    }

    public function freeze(User $user, Position $position): bool
    {
        return $this->viewAny($user);
    }

    public function unfreeze(User $user, Position $position): bool
    {
        return $this->viewAny($user);
    }

    public function view(User $user, Position $position): bool
    {
        return (int) $user->id === (int) $position->user_id;
    }
}
