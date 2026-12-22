<?php

namespace App\Domain\Billing\Services;

use App\Domain\Agents\Models\Agent;
use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Models\Plan;
use App\Domain\Billing\PlanLimitException;
use App\Domain\Clients\CompanyRole;
use App\Domain\Clients\Models\Client;
use App\Domain\Tasks\Enums\TaskStatus;
use App\Domain\Tasks\Models\Task;

/**
 * Regras do pacote de cada empresa: se pode fazer pedidos, quantos, com que agentes e quantas pessoas.
 * É o único sítio onde estas regras vivem; o painel, a API e a página dos agentes passam todos por aqui.
 *
 * O uso conta por mês de calendário. Pedidos que falharam não contam.
 */
class PlanGuard
{
    /** Lança PlanLimitException com uma mensagem clara se a empresa não puder fazer este pedido. */
    public function assertCanCreateTask(Client $client, Agent $agent): void
    {
        $subscription = $client->subscription;
        $plan = $subscription?->plan;

        if ($subscription === null || $plan === null) {
            throw new PlanLimitException('A empresa ainda não tem um pacote. Escolha um pacote na página Assinatura.');
        }

        if (! $subscription->isUsable()) {
            throw new PlanLimitException(match ($subscription->effectiveStatus()) {
                SubscriptionStatus::PendentePagamento => 'A assinatura está a aguardar pagamento. Envie o comprovativo na página Assinatura; assim que for confirmado pode fazer pedidos.',
                SubscriptionStatus::Cancelada => 'A assinatura foi cancelada. Escolha um pacote na página Assinatura.',
                default => 'O período do seu pacote terminou. Renove na página Assinatura para continuar a fazer pedidos.',
            });
        }

        if (! $plan->includesAgent($agent)) {
            $nivel = Plan::tierOf($agent);
            $sugestao = Plan::available()->get()->first(fn (Plan $p) => $p->agent_tier->rank() >= $nivel->rank());
            throw new PlanLimitException("O {$agent->name} não está incluído no pacote {$plan->name}."
                .($sugestao ? " Está disponível a partir do pacote {$sugestao->name}." : ''));
        }

        $usados = $this->requestsThisMonth($client);
        if ($plan->monthly_requests !== null && $usados >= $plan->monthly_requests) {
            throw new PlanLimitException("Atingiu o limite de {$plan->monthly_requests} pedidos deste mês do pacote {$plan->name}. "
                .'Pode mudar para um pacote maior na página Assinatura.');
        }

        if ($plan->monthly_cost_cap_usd !== null && $this->costThisMonth($client) >= (float) $plan->monthly_cost_cap_usd) {
            throw new PlanLimitException('Atingiu o limite de utilização deste mês. Contacte a Mark Seller para aumentar o seu pacote.');
        }
    }

    public function assertCanAddMember(Client $client): void
    {
        $plan = $client->subscription?->plan;
        $max = $plan?->max_users ?? 1;

        if ($this->membersCount($client) >= $max) {
            throw new PlanLimitException("O pacote {$plan?->name} permite {$max} ".($max === 1 ? 'utilizador' : 'utilizadores')
                .'. Mude para um pacote maior para adicionar mais pessoas.');
        }
    }

    /** Ids dos agentes activos que o pacote da empresa inclui (para o catálogo). */
    public function allowedAgentIds(Client $client): array
    {
        $plan = $client->subscription?->plan;
        if ($plan === null) {
            return [];
        }

        return Agent::with('currentVersion')->where('active', true)->get()
            ->filter(fn (Agent $a) => $plan->includesAgent($a))
            ->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    public function requestsThisMonth(Client $client): int
    {
        return Task::withoutGlobalScopes()
            ->where('client_id', $client->id)
            ->whereNull('parent_task_id')
            ->whereNull('pipeline_step_id') // o trabalho automático da agência não gasta os pedidos do pacote
            ->where('created_at', '>=', now()->startOfMonth())
            ->where('status', '!=', TaskStatus::Falhou)
            ->count();
    }

    public function costThisMonth(Client $client): float
    {
        return (float) Task::withoutGlobalScopes()
            ->where('client_id', $client->id)
            ->whereNull('parent_task_id')
            ->where('created_at', '>=', now()->startOfMonth())
            ->sum('cost_usd');
    }

    public function membersCount(Client $client): int
    {
        return $client->users()->wherePivotIn('role', CompanyRole::daEmpresa())->count();
    }

    /**
     * Resumo de utilização para mostrar à empresa.
     *
     * @return array{pacote: ?string, estado: ?SubscriptionStatus, termina: ?\Illuminate\Support\Carbon, dias: ?int,
     *               pedidos: int, limite_pedidos: ?int, utilizadores: int, limite_utilizadores: int, pode_pedir: bool}
     */
    public function summary(Client $client): array
    {
        $sub = $client->subscription;
        $plan = $sub?->plan;

        return [
            'pacote' => $plan?->name,
            'estado' => $sub?->effectiveStatus(),
            'termina' => $sub?->current_period_end,
            'dias' => $sub?->daysLeft(),
            'pedidos' => $this->requestsThisMonth($client),
            'limite_pedidos' => $plan?->monthly_requests,
            'utilizadores' => $this->membersCount($client),
            'limite_utilizadores' => $plan?->max_users ?? 1,
            'pode_pedir' => (bool) $sub?->isUsable(),
        ];
    }
}
