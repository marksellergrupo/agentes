<?php

namespace App\Domain\Tasks\Actions;

use App\Domain\Agents\Models\Agent;
use App\Domain\Tasks\Enums\TaskStatus;
use App\Domain\Tasks\Models\Task;
use App\Jobs\RunAgentTask;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;

/**
 * Cria um pedido (tarefa raiz) e põe-no na fila.
 * Por omissão entra pelo Director-Geral (01.1), que distribui pelas áreas.
 */
class CreateTask
{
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

        $agentId = $data['agent_id'] ?? Agent::where('code', '01.1')->value('id');

        $task = Task::create([
            'client_id' => $clientId,
            'agent_id' => $agentId,
            'requested_by' => $user->id,
            'level' => 0,
            'title' => filled($data['title'] ?? null) ? $data['title'] : Str::limit($data['objective'], 120),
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
