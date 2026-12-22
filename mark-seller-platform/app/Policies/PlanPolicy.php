<?php

namespace App\Policies;

use App\Domain\Billing\Models\Plan;
use App\Models\User;

/** Pacotes: só a direcção os cria e altera. Um pacote com empresas não se apaga (desactiva-se). */
class PlanPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    public function view(User $user, Plan $plan): bool
    {
        return $user->isStaff();
    }

    public function create(User $user): bool
    {
        return $user->isDireccao();
    }

    public function update(User $user, Plan $plan): bool
    {
        return $user->isDireccao();
    }

    public function delete(User $user, Plan $plan): bool
    {
        return $user->isDireccao() && ! $plan->subscriptions()->exists();
    }
}
