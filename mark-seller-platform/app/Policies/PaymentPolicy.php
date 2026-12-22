<?php

namespace App\Policies;

use App\Domain\Billing\Models\Payment;
use App\Models\User;

/** Pagamentos: criam-se pelo SubscriptionService; a equipa confirma ou rejeita; nunca se apagam. */
class PaymentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    public function view(User $user, Payment $payment): bool
    {
        return ($user->isStaff() && $user->canAccessClient($payment->client_id)) || $user->canManageCompany($payment->client_id);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Payment $payment): bool
    {
        return false;
    }

    public function delete(User $user, Payment $payment): bool
    {
        return false;
    }
}
