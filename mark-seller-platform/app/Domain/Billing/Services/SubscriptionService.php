<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Enums\PaymentMethod;
use App\Domain\Billing\Enums\PaymentStatus;
use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\Plan;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Clients\Models\Client;
use App\Domain\Pipelines\PipelineRunner;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Ciclo de vida da assinatura de uma empresa:
 *
 *   registo ──► experimental (pacote grátis ou com dias de experiência)
 *          └──► pendente_pagamento ──(comprovativo)──► Mark Seller confirma ──► activa (período pago)
 *
 * Renovar ou mudar de pacote é sempre um novo pagamento confirmado.
 */
class SubscriptionService
{
    /** Primeira assinatura, ao criar a empresa. */
    public function start(Client $client, Plan $plan): Subscription
    {
        $dias = $plan->isFree() ? $plan->period_days : $plan->trial_days;

        return Subscription::updateOrCreate(['client_id' => $client->id], $dias > 0
            ? [
                'plan_id' => $plan->id,
                'status' => SubscriptionStatus::Experimental,
                'current_period_start' => now(),
                'current_period_end' => now()->addDays($dias),
            ]
            : [
                'plan_id' => $plan->id,
                'status' => SubscriptionStatus::PendentePagamento,
                'current_period_start' => null,
                'current_period_end' => null,
            ]);
    }

    /** A empresa indica que pagou (ou vai pagar) um período de um pacote. */
    public function requestPayment(Client $client, Plan $plan, User $by, PaymentMethod $method, ?string $proofPath = null, ?string $note = null): Payment
    {
        if (! $by->canManageCompany($client->id)) {
            throw new AuthorizationException('Só o administrador da empresa pode tratar da assinatura.');
        }
        if ($plan->isFree() || ! $plan->active) {
            throw new InvalidArgumentException('Este pacote não pode ser pago.');
        }

        return DB::transaction(function () use ($client, $plan, $by, $method, $proofPath, $note) {
            // Um pedido de pagamento em aberto de cada vez: o novo substitui o anterior.
            Payment::withoutGlobalScopes()->where('client_id', $client->id)->where('status', PaymentStatus::Pendente)
                ->update(['status' => PaymentStatus::Rejeitado, 'admin_note' => 'Substituído por um novo pedido de pagamento.', 'decided_at' => now()]);

            $payment = Payment::create([
                'client_id' => $client->id,
                'plan_id' => $plan->id,
                'reference' => 'TMP-'.bin2hex(random_bytes(6)),
                'amount' => $plan->price,
                'currency' => $plan->currency,
                'period_days' => $plan->period_days,
                'method' => $method,
                'status' => PaymentStatus::Pendente,
                'proof_path' => $proofPath,
                'payer_note' => $note,
                'submitted_by' => $by->id,
            ]);
            $payment->update(['reference' => sprintf('MS-%s-%05d', now()->format('Y'), $payment->id)]);

            $subscription = $client->subscription;
            if ($subscription === null) {
                Subscription::create(['client_id' => $client->id, 'plan_id' => $plan->id, 'status' => SubscriptionStatus::PendentePagamento]);
            } elseif (! $subscription->isUsable()) {
                $subscription->update(['plan_id' => $plan->id, 'status' => SubscriptionStatus::PendentePagamento]);
            }

            return $payment;
        });
    }

    /** A Mark Seller confirma o pagamento: o pacote fica activo pelo período pago. */
    public function confirmPayment(Payment $payment, User $by, ?string $note = null): Subscription
    {
        $this->assertCanDecide($payment, $by);

        return DB::transaction(function () use ($payment, $by, $note) {
            $payment->update([
                'status' => PaymentStatus::Confirmado,
                'decided_by' => $by->id,
                'decided_at' => now(),
                'admin_note' => $note,
            ]);

            return $this->activate($payment->client()->withoutGlobalScopes()->firstOrFail(), $payment->plan, $payment->period_days);
        });
    }

    public function rejectPayment(Payment $payment, User $by, string $note): void
    {
        $this->assertCanDecide($payment, $by);

        $payment->update([
            'status' => PaymentStatus::Rejeitado,
            'decided_by' => $by->id,
            'decided_at' => now(),
            'admin_note' => $note,
        ]);
    }

    /**
     * Activa o pacote por N dias. Renovação do mesmo pacote ainda em vigor: soma ao fim do período actual.
     * Mudança de pacote: começa agora.
     */
    public function activate(Client $client, Plan $plan, int $days): Subscription
    {
        $actual = $client->subscription;
        $renovacao = $actual && $actual->isUsable()
            && $actual->plan_id === $plan->id
            && $actual->status === SubscriptionStatus::Activa;

        $subscription = Subscription::updateOrCreate(['client_id' => $client->id], [
            'plan_id' => $plan->id,
            'status' => SubscriptionStatus::Activa,
            'current_period_start' => $renovacao ? $actual->current_period_start : now(),
            'current_period_end' => ($renovacao ? $actual->current_period_end->copy() : now())->addDays($days),
            'cancelled_at' => null,
        ]);

        // Pacote pago confirmado: se a agência ainda não fez o diagnóstico desta empresa, começa agora.
        DB::afterCommit(fn () => rescue(fn () => app(PipelineRunner::class)->startOnboarding($client->fresh())));

        return $subscription;
    }

    /** Marca como expiradas as assinaturas cujo período acabou (corre todos os dias). */
    public function expireOverdue(): int
    {
        return Subscription::query()
            ->whereIn('status', [SubscriptionStatus::Experimental, SubscriptionStatus::Activa])
            ->where('current_period_end', '<=', now())
            ->update(['status' => SubscriptionStatus::Expirada]);
    }

    private function assertCanDecide(Payment $payment, User $by): void
    {
        if (! $by->isStaff()) {
            throw new AuthorizationException('Só a equipa Mark Seller confirma pagamentos.');
        }
        if ($payment->status !== PaymentStatus::Pendente) {
            throw new InvalidArgumentException('Este pagamento já foi tratado.');
        }
    }
}
