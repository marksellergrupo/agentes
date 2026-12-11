<?php

namespace App\Policies;

use App\Models\User;

/** Gestão de utilizadores, papéis e atribuição de clientes: só a direcção. */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isDireccao();
    }

    public function view(User $user, User $model): bool
    {
        return $user->isDireccao();
    }

    public function create(User $user): bool
    {
        return $user->isDireccao();
    }

    public function update(User $user, User $model): bool
    {
        return $user->isDireccao();
    }

    public function delete(User $user, User $model): bool
    {
        return $user->isDireccao() && $user->id !== $model->id;
    }
}
