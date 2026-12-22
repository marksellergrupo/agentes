<?php

namespace App\Policies;

use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Role;
use App\Models\User;

class ClientPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    public function view(User $user, Client $client): bool
    {
        return $user->canAccessClient($client->id);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole([Role::Direccao->value, Role::GestorConta->value]);
    }

    public function update(User $user, Client $client): bool
    {
        return $this->create($user) && $user->canAccessClient($client->id);
    }

    public function delete(User $user, Client $client): bool
    {
        return $user->isDireccao();
    }

    public function restore(User $user, Client $client): bool
    {
        return $user->isDireccao();
    }

    public function forceDelete(User $user, Client $client): bool
    {
        return false;
    }
}
