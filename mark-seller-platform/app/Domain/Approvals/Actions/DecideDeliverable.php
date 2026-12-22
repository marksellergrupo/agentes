<?php

namespace App\Domain\Approvals\Actions;

use App\Domain\Approvals\ApprovalDecision;
use App\Domain\Approvals\Events\TaskApproved;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Pipelines\PipelineRunner;
use App\Domain\Tasks\Enums\DeliverableStatus;
use App\Domain\Tasks\Enums\TaskStatus;
use App\Domain\Tasks\Models\Task;
use App\Jobs\RunAgentTask;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

/**
 * Decisão humana sobre a entrega pendente de uma tarefa: aprovar, rejeitar ou pedir alterações.
 * Pedir alterações volta a correr o agente com a versão anterior e os comentários (nova versão).
 */
class DecideDeliverable
{
    public function __construct(private PipelineRunner $pipelines)
    {
    }

    public function handle(User $user, Task $task, ApprovalDecision $decision, ?string $comment = null): Approval
    {
        Gate::forUser($user)->authorize('decide', $task);

        if ($decision === ApprovalDecision::Alteracoes && blank($comment)) {
            throw new InvalidArgumentException('Indique as alterações pretendidas.');
        }

        $deliverable = $task->deliverables()->where('status', DeliverableStatus::Pendente)->firstOrFail();

        $approval = DB::transaction(function () use ($user, $task, $decision, $comment, $deliverable) {
            $approval = Approval::create([
                'task_id' => $task->id,
                'deliverable_id' => $deliverable->id,
                'approver_id' => $user->id,
                'decision' => $decision,
                'comment' => $comment,
            ]);

            match ($decision) {
                ApprovalDecision::Aprovado => [
                    $deliverable->update(['status' => DeliverableStatus::Aprovado]),
                    $task->transitionTo(TaskStatus::Aprovada),
                ],
                ApprovalDecision::Rejeitado => [
                    $deliverable->update(['status' => DeliverableStatus::Rejeitado]),
                    $task->transitionTo(TaskStatus::Rejeitada),
                ],
                ApprovalDecision::Alteracoes => [
                    $deliverable->update(['status' => DeliverableStatus::Substituido]),
                    $task->transitionTo(TaskStatus::Pendente, ['error' => null]),
                ],
            };

            return $approval;
        });

        if ($decision === ApprovalDecision::Aprovado) {
            TaskApproved::dispatch($approval);
            // Ponto de controlo de um pipeline: a aprovação liberta os passos seguintes.
            $this->pipelines->stepApproved($task, $deliverable->refresh());
        }

        if ($decision === ApprovalDecision::Rejeitado) {
            $this->pipelines->stepRejected($task);
        }

        if ($decision === ApprovalDecision::Alteracoes) {
            $feedback = "## Versão anterior (v{$deliverable->version})\n{$deliverable->content}\n\n"
                ."## Alterações pedidas por {$user->name}\n{$comment}";

            RunAgentTask::dispatch($task->id, $feedback);
        }

        return $approval;
    }
}
