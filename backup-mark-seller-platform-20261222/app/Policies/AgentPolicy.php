<?php

namespace App\Policies;

use App\Domain\Agents\Models\Agent;
use App\Models\User;

/** As fichas editam-se nos ficheiros YAML (Git) e entram com `agents:sync`. */
class AgentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    public function view(User $user, Agent $agent): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    /** Só activar/desactivar, e só a direcção. */
    public function update(User $user, Agent $agent): bool
    {
        return $user->isDireccao();
    }

    public function delete(User $user, Agent $agent): bool
    {
        return false;
    }
}
