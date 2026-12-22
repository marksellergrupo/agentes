<?php

namespace App\Policies;

use App\Domain\Clients\Models\Client;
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

    /** No /admin, a equipa cria empresas; as empresas também se registam sozinhas no portal. */
    public function create(User $user): bool
    {
        return $user->isStaff();
    }

    /** Perfil da empresa: a equipa com acesso ou o administrador da própria empresa. */
    public function update(User $user, Client $client): bool
    {
        return ($user->isStaff() && $user->canAccessClient($client->id)) || $user->canManageCompany($client->id);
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
