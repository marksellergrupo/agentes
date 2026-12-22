<?php

namespace App\Policies;

use App\Domain\Approvals\Models\Approval;
use App\Models\User;

/** O histórico de aprovações é só de leitura: as decisões são imutáveis. */
class ApprovalPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    public function view(User $user, Approval $approval): bool
    {
        return $user->canAccessClient($approval->task?->client_id);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Approval $approval): bool
    {
        return false;
    }

    public function delete(User $user, Approval $approval): bool
    {
        return false;
    }
}
