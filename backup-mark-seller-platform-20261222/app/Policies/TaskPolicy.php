<?php

namespace App\Policies;

use App\Domain\Tasks\Enums\DeliverableStatus;
use App\Domain\Tasks\Enums\TaskStatus;
use App\Domain\Tasks\Models\Task;
use App\Models\User;

class TaskPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    public function view(User $user, Task $task): bool
    {
        return $user->canAccessClient($task->client_id);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    /** Os pedidos não se editam depois de criados: pede-se alterações ou cria-se outro. */
    public function update(User $user, Task $task): bool
    {
        return false;
    }

    public function delete(User $user, Task $task): bool
    {
        return $user->isDireccao() && $task->isRoot()
            && in_array($task->status, [TaskStatus::Falhou, TaskStatus::Rejeitada, TaskStatus::Pendente], true);
    }

    /**
     * Aprovar, rejeitar ou pedir alterações: só pessoas com papel de aprovação,
     * com acesso ao cliente, e só em tarefas raiz com uma entrega pendente.
     * (Os agentes não têm utilizador, por isso nunca aprovam o próprio trabalho.)
     */
    public function decide(User $user, Task $task): bool
    {
        return $user->canApprove()
            && $user->canAccessClient($task->client_id)
            && $task->isRoot()
            && $task->status === TaskStatus::AguardaAprovacao
            && $task->deliverables()->where('status', DeliverableStatus::Pendente)->exists();
    }

    public function retry(User $user, Task $task): bool
    {
        return $user->canAccessClient($task->client_id)
            && $task->isRoot()
            && in_array($task->status, [TaskStatus::Falhou, TaskStatus::Rejeitada], true);
    }
}
