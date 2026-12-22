<?php

namespace App\Jobs;

use App\Domain\Orchestration\AgentRunner;
use App\Domain\Pipelines\PipelineRunner;
use App\Domain\Tasks\Enums\DeliverableStatus;
use App\Domain\Tasks\Enums\TaskStatus;
use App\Domain\Tasks\Events\DeliverableReady;
use App\Domain\Tasks\Models\Deliverable;
use App\Domain\Tasks\Models\Task;
use App\Domain\Workflows\WorkflowRunner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

/**
 * Corre um pedido (tarefa raiz) e toda a árvore de delegações, na fila.
 *
 * Uma só tentativa: repetir automaticamente refaria todas as chamadas ao modelo e
 * duplicaria o custo. Se falhar, a tarefa fica "Falhou" e a equipa repete-a no painel.
 */
class RunAgentTask implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout;

    public function __construct(public int $taskId, public ?string $feedback = null)
    {
        $this->timeout = (int) config('agents.job_timeout', 1800);
    }

    public function handle(AgentRunner $runner, WorkflowRunner $fluxos, PipelineRunner $pipelines): void
    {
        $task = Task::withoutGlobalScopes()->with(['agent', 'client'])->findOrFail($this->taskId);

        if ($task->status !== TaskStatus::Pendente) {
            return; // já foi tratada (ex.: job duplicado)
        }

        $task->transitionTo(TaskStatus::EmExecucao, ['started_at' => now(), 'error' => null]);
        $pipelines->stepStarted($task);

        try {
            // Fluxo (agentes em sequência) ou pedido livre / passo de pipeline (o agente responsável trabalha).
            $resultado = $task->workflow
                ? $fluxos->run($task, $this->feedback)
                : $runner->run($task, $this->feedback);
        } catch (Throwable $e) {
            $erro = Str::limit($e->getMessage(), 2000);
            $task->refresh()->transitionTo(TaskStatus::Falhou, [
                'error' => $erro,
                'finished_at' => now(),
            ]);
            $pipelines->stepFailed($task, $erro);
            report($e);

            return;
        }

        $budget = $resultado['budget'];
        $totais = [
            'finished_at' => now(),
            'api_calls' => $task->api_calls + $budget->apiCalls,
            'input_tokens' => $task->input_tokens + $budget->inputTokens + $budget->cacheRead + $budget->cacheWrite,
            'output_tokens' => $task->output_tokens + $budget->outputTokens,
            'cost_usd' => (float) $task->cost_usd + $budget->cost(),
        ];

        // Passo de pipeline sem ponto de controlo: a entrega segue sozinha para os passos seguintes.
        if ($task->pipeline_step_id !== null && ! $pipelines->needsApproval($task)) {
            $deliverable = Deliverable::create([
                'task_id' => $task->id,
                'task_run_id' => $resultado['run']->id,
                'content' => $resultado['text'],
                'version' => (int) Deliverable::withoutGlobalScopes()->where('task_id', $task->id)->max('version') + 1,
                'status' => DeliverableStatus::Automatico,
            ]);
            $task->refresh()->transitionTo(TaskStatus::Concluida, $totais);
            $pipelines->stepDelivered($task, $deliverable, aguardaAprovacao: false);

            return;
        }

        // Versões anteriores ainda pendentes ficam substituídas pela nova.
        Deliverable::withoutGlobalScopes()
            ->where('task_id', $task->id)
            ->where('status', DeliverableStatus::Pendente)
            ->update(['status' => DeliverableStatus::Substituido]);

        $deliverable = Deliverable::create([
            'task_id' => $task->id,
            'task_run_id' => $resultado['run']->id,
            'content' => $resultado['text'],
            'version' => (int) Deliverable::withoutGlobalScopes()->where('task_id', $task->id)->max('version') + 1,
            'status' => DeliverableStatus::Pendente,
        ]);

        $task->refresh()->transitionTo(TaskStatus::AguardaAprovacao, $totais);
        $pipelines->stepDelivered($task, $deliverable, aguardaAprovacao: true);

        DeliverableReady::dispatch($deliverable);
    }
}
