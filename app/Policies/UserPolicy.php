<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(object $actor): bool
    {
        return ! empty($actor->verified) && ($actor->role ?? null) === User::ROLE_ADMIN;
    }

    /**
     * Admins may manage member accounts only — never themselves or another admin.
     */
    public function manage(object $actor, object $target): bool
    {
        if (! $this->viewAny($actor)) {
            return false;
        }

        if ((int) ($actor->id ?? 0) === (int) ($target->id ?? 0)) {
            return false;
        }

        return ($target->role ?? null) !== User::ROLE_ADMIN;
    }
}
