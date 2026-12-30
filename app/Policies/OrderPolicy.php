<?php

namespace App\Policies;

use App\Models\User;

class OrderPolicy
{
    /**
     * Prevents IDOR: only the order owner or a verified admin may access/resume/reconcile an order.
     */
    public function view(object $actor, object $order): bool
    {
        if (! empty($actor->verified) && ($actor->role ?? null) === User::ROLE_ADMIN) {
            return true;
        }

        return (int) ($actor->id ?? 0) > 0
            && (int) ($actor->id ?? 0) === (int) ($order->user_id ?? -1);
    }

    public function resume(object $actor, object $order): bool
    {
        return (int) ($actor->id ?? 0) > 0
            && (int) ($actor->id ?? 0) === (int) ($order->user_id ?? -1);
    }

    public function reconcile(object $actor, object $order): bool
    {
        return $this->view($actor, $order);
    }
}
