<?php

namespace App\Domain\Tasks\Actions;

use App\Domain\Tasks\Enums\TaskStatus;
use App\Domain\Tasks\Models\Task;
use App\Jobs\RunAgentTask;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** Volta a pôr na fila uma tarefa que falhou ou foi rejeitada. */
class RetryTask
{
    public function handle(User $user, Task $task): void
    {
        Gate::forUser($user)->authorize('retry', $task);

        $task->transitionTo(TaskStatus::Pendente, ['error' => null]);

        RunAgentTask::dispatch($task->id);
    }
}
