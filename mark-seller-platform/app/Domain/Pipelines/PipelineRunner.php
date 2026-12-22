<?php

namespace App\Domain\Pipelines;

use App\Domain\Agents\Models\Agent;
use App\Domain\Clients\Models\Client;
use App\Domain\Pipelines\Enums\PipelineStatus;
use App\Domain\Pipelines\Enums\StepStatus;
use App\Domain\Pipelines\Models\ClientBrief;
use App\Domain\Pipelines\Models\PipelineRun;
use App\Domain\Pipelines\Models\PipelineStep;
use App\Domain\Tasks\Enums\TaskStatus;
use App\Domain\Tasks\Models\Deliverable;
use App\Domain\Tasks\Models\Task;
use App\Jobs\RunAgentTask;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Motor dos pipelines (config/pipelines.php): a agência a trabalhar sozinha.
 *
 *   start() ─► cria os passos ─► advance() põe na fila os passos cujas dependências já entregaram
 *                                   │ (cada passo = uma tarefa raiz normal, corrida por RunAgentTask)
 *                                   ▼
 *   RunAgentTask termina ─► stepDelivered(): segue sozinho, ou pára no ponto de controlo (modo supervisionado)
 *   aprovação humana     ─► stepApproved() ─► advance() ...  até todos os passos concluírem.
 *
 * Os passos não delegam e não têm efeito externo (não publicam, não enviam, não gastam verba).
 * As tarefas dos passos não contam para o limite de pedidos do pacote, mas contam para o custo.
 */
class PipelineRunner
{
    public const ONBOARDING = 'onboarding';

    /** Tamanho máximo da entrega de cada passo anterior que segue no contexto do passo seguinte. */
    private const MAX_CONTEXTO_POR_PASSO = 12000;

    /**
     * Começa o onboarding da empresa, se ainda não foi feito e o pacote o permitir.
     * Seguro de chamar várias vezes (registo, activação do pacote): só corre uma vez.
     */
    public function startOnboarding(Client $client, ?User $by = null): ?PipelineRun
    {
        if (! config('pipelines.auto_onboarding', true)) {
            return null;
        }

        $jaCorreu = PipelineRun::withoutGlobalScopes()
            ->where('client_id', $client->id)->where('pipeline', self::ONBOARDING)->exists();

        if ($jaCorreu || $this->blockReason($client) !== null) {
            return null;
        }

        return $this->start($client, self::ONBOARDING, $by);
    }

    /** Motivo pelo qual a empresa não pode correr um pipeline agora, ou null. */
    public function blockReason(Client $client): ?string
    {
        $client->loadMissing('subscription.plan');
        $sub = $client->subscription;

        if ($sub === null || ! $sub->isUsable()) {
            return 'O pacote da empresa não está activo. O diagnóstico começa assim que o pacote ficar activo.';
        }

        $tecto = $sub->plan?->monthly_cost_cap_usd;
        if ($tecto !== null && app(\App\Domain\Billing\Services\PlanGuard::class)->costThisMonth($client) >= (float) $tecto) {
            return 'Atingiu o limite de utilização deste mês do pacote.';
        }

        return null;
    }

    /** Há um pipeline deste tipo a decorrer (em execução ou à espera de aprovação)? */
    public function hasActive(Client $client, string $pipeline = self::ONBOARDING): bool
    {
        return PipelineRun::withoutGlobalScopes()
            ->where('client_id', $client->id)->where('pipeline', $pipeline)
            ->whereIn('status', [PipelineStatus::EmExecucao, PipelineStatus::AguardaAprovacao])
            ->exists();
    }

    /** Começa um pipeline (também usado para "refazer o diagnóstico"). */
    public function start(Client $client, string $pipeline, ?User $by = null): PipelineRun
    {
        $def = config("pipelines.{$pipeline}");
        if (! is_array($def) || empty($def['passos'])) {
            throw new InvalidArgumentException("Pipeline desconhecido: {$pipeline}");
        }
        if ($this->hasActive($client, $pipeline)) {
            throw new InvalidArgumentException('Já há um diagnóstico a decorrer para esta empresa.');
        }
        if ($motivo = $this->blockReason($client)) {
            throw new InvalidArgumentException($motivo);
        }

        $run = DB::transaction(function () use ($client, $pipeline, $def, $by) {
            $run = PipelineRun::create([
                'client_id' => $client->id,
                'pipeline' => $pipeline,
                'status' => PipelineStatus::EmExecucao,
                'triggered_by' => $by?->id,
                'started_at' => now(),
            ]);

            foreach (array_values($def['passos']) as $i => $p) {
                $run->steps()->create([
                    'key' => $p['chave'],
                    'agent_code' => $p['agente'],
                    'depends_on' => $p['depende_de'] ?? [],
                    'position' => $i,
                    'checkpoint' => (bool) ($p['checkpoint'] ?? false),
                    'status' => StepStatus::Aguarda,
                ]);
            }

            return $run;
        });

        $this->advance($run);

        return $run->refresh();
    }

    /**
     * Põe na fila os passos prontos (dependências concluídas) e acerta o estado do pipeline.
     * Corre com o pipeline bloqueado, para dois passos que acabam ao mesmo tempo não lançarem o seguinte duas vezes.
     */
    public function advance(PipelineRun $run): void
    {
        $paraCorrer = DB::transaction(function () use ($run) {
            /** @var PipelineRun $run */
            $run = PipelineRun::withoutGlobalScopes()->lockForUpdate()->findOrFail($run->id);
            $passos = $run->steps()->get()->keyBy('key');

            if ($run->status === PipelineStatus::Concluido) {
                return [];
            }

            if ($passos->every(fn (PipelineStep $s) => $s->status->isDone())) {
                $run->update(['status' => PipelineStatus::Concluido, 'finished_at' => now(), 'error' => null]);

                return [];
            }

            $parado = $passos->first(fn (PipelineStep $s) => in_array($s->status, [StepStatus::Falhou, StepStatus::Rejeitado], true));
            if ($parado) {
                $run->update(['status' => PipelineStatus::Parado, 'error' => $run->error ?? "O passo \"{$parado->title()}\" não foi concluído."]);

                return [];
            }

            $prontos = $passos->filter(fn (PipelineStep $s) => $s->status === StepStatus::Aguarda
                && collect($s->depends_on ?? [])->every(fn (string $dep) => $passos->get($dep)?->status->isDone()));

            if ($prontos->isNotEmpty()) {
                $motivo = $this->costReason($run) ?? $this->blockReason($run->client()->withoutGlobalScopes()->firstOrFail());
                if ($motivo !== null) {
                    $run->update(['status' => PipelineStatus::Parado, 'error' => $motivo]);

                    return [];
                }
            }

            $ids = [];
            foreach ($prontos as $passo) {
                $task = $this->createTask($run, $passo, $passos->all());
                $passo->update(['status' => StepStatus::EmExecucao, 'task_id' => $task->id, 'started_at' => now()]);
                $ids[] = $task->id;
            }

            $aguarda = $passos->contains(fn (PipelineStep $s) => $s->status === StepStatus::AguardaAprovacao);
            $run->update(['status' => $aguarda ? PipelineStatus::AguardaAprovacao : PipelineStatus::EmExecucao, 'error' => null]);

            return $ids;
        });

        // Fora da transacção: com a fila síncrona o job corre já e volta a chamar advance().
        foreach ($paraCorrer as $taskId) {
            RunAgentTask::dispatch($taskId);
        }
    }

    // ── Chamadas pelo RunAgentTask e pelas decisões humanas ──

    /** O passo vai (voltar a) correr: primeira vez, repetição depois de falhar ou pedido de alterações. */
    public function stepStarted(Task $task): void
    {
        $passo = $this->stepOf($task);
        if ($passo === null) {
            return;
        }

        $passo->update(['status' => StepStatus::EmExecucao, 'started_at' => now(), 'finished_at' => null]);
        PipelineRun::withoutGlobalScopes()->whereKey($passo->pipeline_run_id)
            ->where('status', '!=', PipelineStatus::Concluido->value)
            ->update(['status' => PipelineStatus::EmExecucao->value, 'error' => null]);
    }

    /** Este passo pára para uma pessoa aprovar antes de seguir? */
    public function needsApproval(Task $task): bool
    {
        $passo = $this->stepOf($task);

        return $passo !== null && $passo->checkpoint
            && $passo->run->client()->withoutGlobalScopes()->value('autonomy') === 'supervisionado';
    }

    /** O agente entregou. Sem ponto de controlo, segue já para os passos seguintes. */
    public function stepDelivered(Task $task, Deliverable $deliverable, bool $aguardaAprovacao): void
    {
        $passo = $this->stepOf($task);
        if ($passo === null) {
            return;
        }

        if ($aguardaAprovacao) {
            $passo->update(['status' => StepStatus::AguardaAprovacao, 'output' => $deliverable->content]);
            $this->advance($passo->run);

            return;
        }

        $this->complete($passo, $task, $deliverable);
    }

    /** Uma pessoa aprovou a entrega do ponto de controlo. */
    public function stepApproved(Task $task, Deliverable $deliverable): void
    {
        if ($passo = $this->stepOf($task)) {
            $this->complete($passo, $task, $deliverable);
        }
    }

    public function stepFailed(Task $task, string $erro): void
    {
        $passo = $this->stepOf($task);
        if ($passo === null) {
            return;
        }

        $passo->update(['status' => StepStatus::Falhou, 'finished_at' => now()]);
        PipelineRun::withoutGlobalScopes()->whereKey($passo->pipeline_run_id)->update([
            'status' => PipelineStatus::Parado->value,
            'error' => Str::limit("O passo \"{$passo->title()}\" falhou: {$erro}", 2000),
        ]);
    }

    public function stepRejected(Task $task): void
    {
        $passo = $this->stepOf($task);
        if ($passo === null) {
            return;
        }

        $passo->update(['status' => StepStatus::Rejeitado, 'finished_at' => now()]);
        PipelineRun::withoutGlobalScopes()->whereKey($passo->pipeline_run_id)->update([
            'status' => PipelineStatus::Parado->value,
            'error' => "A entrega \"{$passo->title()}\" foi rejeitada. Repita o passo para continuar.",
        ]);
    }

    // ── Interno ──

    private function complete(PipelineStep $passo, Task $task, Deliverable $deliverable): void
    {
        DB::transaction(function () use ($passo, $task, $deliverable) {
            $passo->update(['status' => StepStatus::Concluido, 'output' => $deliverable->content, 'finished_at' => now()]);

            if (! empty($passo->definition()['gera_dossie'])) {
                $this->saveBrief($passo, $task, $deliverable->content);
            }
        });

        $this->advance($passo->run);
    }

    private function saveBrief(PipelineStep $passo, Task $task, string $texto): ClientBrief
    {
        $dados = null;
        if (preg_match_all('/```json\s*\n?(.*?)```/si', $texto, $m) && $m[1] !== []) {
            $json = json_decode(trim(end($m[1])), true);
            $dados = is_array($json) ? $json : null;
        }

        $conteudo = trim(preg_replace('/```json\s*.*?```/si', '', $texto));
        $versao = (int) ClientBrief::withoutGlobalScopes()->where('client_id', $task->client_id)->max('version') + 1;

        return ClientBrief::create([
            'client_id' => $task->client_id,
            'version' => $versao,
            'content' => $conteudo,
            'data' => $dados,
            'pipeline_run_id' => $passo->pipeline_run_id,
            'task_id' => $task->id,
        ]);
    }

    /** @param array<string, PipelineStep> $passos */
    private function createTask(PipelineRun $run, PipelineStep $passo, array $passos): Task
    {
        $def = $passo->definition();
        $fluxo = $run->definition();

        $contexto = [];
        foreach ($passo->depends_on ?? [] as $dep) {
            $anterior = $passos[$dep];
            $nome = Agent::where('code', $anterior->agent_code)->value('name');
            $contexto[] = "## {$anterior->title()}, por {$nome} ({$anterior->agent_code})\n"
                .Str::limit((string) $anterior->output, self::MAX_CONTEXTO_POR_PASSO);
        }

        $texto = $contexto === []
            ? 'Este é o primeiro trabalho da agência para esta empresa: parte do briefing (perfil do cliente acima) e da pesquisa.'
            : "# Trabalho já feito pela agência para esta empresa (usa-o como base; mantém a coerência)\n\n".implode("\n\n", $contexto);
        $texto .= "\n\nÉs o passo ".($passo->position + 1).' de '.count($passos)." do trabalho \"{$fluxo['nome']}\". "
            .'Este trabalho corre automaticamente: entrega o resultado completo, sem perguntas.';

        return Task::create([
            'client_id' => $run->client_id,
            'agent_id' => Agent::where('code', $passo->agent_code)->valueOrFail('id'),
            'pipeline_step_id' => $passo->id,
            'requested_by' => $run->triggered_by,
            'level' => 0,
            'title' => Str::limit("{$fluxo['nome']}: {$def['titulo']}", 120),
            'objective' => $def['objectivo'],
            'context' => $texto,
            'expected_deliverable' => $def['entrega'],
            'validation' => 'Pipeline: '.$run->pipeline,
            'status' => TaskStatus::Pendente,
        ]);
    }

    private function costReason(PipelineRun $run): ?string
    {
        $tecto = (float) config('pipelines.max_cost_usd', 8.0);

        return $run->costUsd() >= $tecto
            ? sprintf('Atingido o tecto de custo do diagnóstico (USD %.2f). A Mark Seller tem de rever antes de continuar.', $tecto)
            : null;
    }

    private function stepOf(Task $task): ?PipelineStep
    {
        return $task->pipeline_step_id
            ? PipelineStep::with('run')->find($task->pipeline_step_id)
            : null;
    }
}
