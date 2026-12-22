<?php

namespace App\Domain\Tasks\Actions;

use App\Domain\Agents\Models\Agent;
use App\Domain\Billing\Services\PlanGuard;
use App\Domain\Clients\Models\Client;
use App\Domain\Tasks\Enums\TaskStatus;
use App\Domain\Tasks\Models\Task;
use App\Jobs\RunAgentTask;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use App\Domain\Workflows\WorkflowRunner;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Cria um pedido (tarefa raiz) e põe-no na fila.
 * Sem agente indicado entra pelo Director-Geral (01.1), que distribui pelas áreas
 * (o formulário do portal escolhe por omissão um agente incluído no pacote).
 *
 * Pedidos feitos por pessoas de uma empresa passam pelas regras do pacote (PlanGuard).
 * A equipa Mark Seller pode criar pedidos em nome de uma empresa sem gastar o pacote.
 */
class CreateTask
{
    public function __construct(private PlanGuard $guard)
    {
    }

    /**
     * @param  array{client_id?: ?int, agent_id?: ?int, title?: ?string, objective: string, context?: ?string,
     *               expected_deliverable?: ?string, due?: ?string, due_date?: mixed, validation?: ?string}  $data
     */
    public function handle(User $user, array $data): Task
    {
        $clientId = isset($data['client_id']) ? (int) $data['client_id'] : null;

        if (! $user->canAccessClient($clientId)) {
            throw new AuthorizationException('Não tem acesso a este cliente.');
        }

        // Fluxo (ex.: post para redes sociais): o responsável é o agente indicado no fluxo.
        if (($data['workflow'] ?? null) === 'livre') {
            $data['workflow'] = null;
        }
        $fluxo = filled($data['workflow'] ?? null) ? WorkflowRunner::get($data['workflow']) : null;
        if (filled($data['workflow'] ?? null) && $fluxo === null) {
            throw new InvalidArgumentException('Fluxo desconhecido: '.$data['workflow']);
        }

        $agent = $fluxo
            ? Agent::with('currentVersion')->where('code', $fluxo['responsavel'])->firstOrFail()
            : Agent::with('currentVersion')->findOrFail($data['agent_id'] ?? Agent::where('code', '01.1')->value('id'));

        if ($clientId !== null && $user->isCompanyMember($clientId)) {
            $empresa = Client::withoutGlobalScopes()->with('subscription.plan')->findOrFail($clientId);
            // Os fluxos estão em todos os pacotes: nos passos ninguém delega, por isso o nível
            // dos agentes não conta. Contam o estado da assinatura e o limite de pedidos.
            $this->guard->assertCanCreateTask($empresa, $fluxo
                ? Agent::with('currentVersion')->where('code', $fluxo['passos'][0]['agente'])->firstOrFail()
                : $agent);
        }

        $task = Task::create([
            'client_id' => $clientId,
            'agent_id' => $agent->id,
            'workflow' => $fluxo ? $data['workflow'] : null,
            'requested_by' => $user->id,
            'level' => 0,
            'title' => filled($data['title'] ?? null) ? $data['title']
                : Str::limit(($fluxo ? $fluxo['nome'].': ' : '').$data['objective'], 120),
            'objective' => $data['objective'],
            'context' => $data['context'] ?? null,
            'expected_deliverable' => $data['expected_deliverable'] ?? null,
            'due' => $data['due'] ?? null,
            'due_date' => $data['due_date'] ?? null,
            'validation' => $data['validation'] ?? null,
            'status' => TaskStatus::Pendente,
        ]);

        RunAgentTask::dispatch($task->id);

        return $task;
    }
}
