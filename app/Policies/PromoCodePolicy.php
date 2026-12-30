<?php

namespace App\Policies;

use App\Models\User;

class PromoCodePolicy
{
    private function isMasterAdmin(object $actor): bool
    {
        return ! empty($actor->verified)
            && ($actor->role ?? null) === User::ROLE_ADMIN
            && ! empty($actor->master_admin);
    }

    public function viewAny(object $actor): bool
    {
        return $this->isMasterAdmin($actor);
    }

    public function create(object $actor): bool
    {
        return $this->isMasterAdmin($actor);
    }

    public function toggle(object $actor): bool
    {
        return $this->isMasterAdmin($actor);
    }

    public function update(object $actor): bool
    {
        return $this->isMasterAdmin($actor);
    }
}
