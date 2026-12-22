<?php

namespace App\Domain\Orchestration;

use App\Domain\Agents\Services\AgentRegistry;
use App\Domain\Agents\Services\PromptBuilder;
use App\Domain\Tasks\Enums\DeliverableStatus;
use App\Domain\Tasks\Enums\TaskStatus;
use App\Domain\Tasks\Models\Deliverable;
use App\Domain\Tasks\Models\Task;
use App\Domain\Tasks\Models\TaskRun;
use App\Domain\Tasks\Models\ToolCall;
use App\Infrastructure\Llm\LlmClient;
use App\Infrastructure\Llm\TokenBudget;
use Illuminate\Support\Str;
use Throwable;

/**
 * Runtime dos agentes. Executa a tarefa com a ficha em vigor do agente responsável.
 * Coordenadores (Director-Geral e directores de área) recebem a ferramenta delegar_tarefa:
 * cada delegação cria uma subtarefa (modelo de 7 campos), corre o agente destino e devolve
 * a entrega ao coordenador, que consolida.
 *
 *   Director-Geral (nível 0) -> director de área (nível 1) -> especialista (nível 2)
 *
 * Só são entregues ao modelo as ferramentas listadas na ficha (allowed_tools).
 * Nenhuma ferramenta tem efeito externo: tudo fica para validação humana.
 */
class AgentRunner
{
    public const TOOL_DELEGATE = 'delegar_tarefa';

    private TokenBudget $budget;

    public function __construct(
        private AgentRegistry $registry,
        private PromptBuilder $prompts,
        private LlmClient $llm,
    ) {
    }

    /**
     * Corre a tarefa raiz e toda a árvore de delegações.
     *
     * @return array{text: string, run: TaskRun, budget: TokenBudget}
     */
    public function run(Task $task, ?string $feedback = null): array
    {
        $this->registry->forget();
        $this->budget = TokenBudget::fromConfig();

        $message = $this->prompts->taskMessage([
            'objectivo' => $task->objective,
            'contexto' => $task->context,
            'entrega' => $task->expected_deliverable,
            'prazo' => $task->due,
            'validacao' => $task->validation,
        ], $task->client?->perfilParaAgentes(), null, $feedback);

        // Passos de pipeline não delegam: o pipeline já define quem faz o quê (e o custo fica previsível).
        [$text, $run] = $this->runTask($task, $message, podeDelegar: $task->pipeline_step_id === null);

        return ['text' => $text, 'run' => $run, 'budget' => $this->budget];
    }

    /** Começa um pedido novo: limpa a cache das fichas e o orçamento de tokens. */
    public function begin(): TokenBudget
    {
        $this->registry->forget();

        return $this->budget = TokenBudget::fromConfig();
    }

    public function budget(): TokenBudget
    {
        return $this->budget;
    }

    /**
     * Passo de um fluxo: corre um agente como subtarefa do pedido, sem delegar,
     * e devolve a entrega. Usado pelos fluxos (ex.: Design -> Copy -> Redes sociais).
     *
     * @param  array{objectivo: string, contexto?: ?string, entrega?: ?string, prazo?: ?string}  $campos
     * @return array{0: string, 1: Task}
     */
    public function runStep(Task $parent, string $code, array $campos, ?string $feedback = null): array
    {
        $child = Task::create([
            'client_id' => $parent->client_id,
            'parent_task_id' => $parent->id,
            'root_task_id' => $parent->root_task_id ?? $parent->id,
            'agent_id' => $this->registry->agent($code)->id,
            'requested_by' => $parent->requested_by,
            'level' => $parent->level + 1,
            'title' => Str::limit($campos['objectivo'], 120),
            'objective' => $campos['objectivo'],
            'context' => $campos['contexto'] ?? null,
            'expected_deliverable' => $campos['entrega'] ?? null,
            'due' => $campos['prazo'] ?? null,
            'validation' => 'Fluxo: '.$parent->workflow,
            'status' => TaskStatus::Pendente,
        ]);
        $child->setRelation('client', $parent->client);
        $child->transitionTo(TaskStatus::EmExecucao, ['started_at' => now()]);

        $message = $this->prompts->taskMessage($campos, $parent->client?->perfilParaAgentes(), null, $feedback);

        try {
            [$entrega, $run] = $this->runTask($child, $message, podeDelegar: false);
        } catch (Throwable $e) {
            $child->transitionTo(TaskStatus::Falhou, ['error' => Str::limit($e->getMessage(), 2000), 'finished_at' => now()]);

            throw $e;
        }

        Deliverable::create([
            'task_id' => $child->id,
            'task_run_id' => $run->id,
            'content' => $entrega,
            'status' => DeliverableStatus::Interno,
        ]);
        $child->transitionTo(TaskStatus::Concluida, ['finished_at' => now()]);

        return [$entrega, $child];
    }

    /** @return array{0: string, 1: TaskRun} */
    private function runTask(Task $task, string $message, bool $podeDelegar = true): array
    {
        $code = $task->agent->code;
        $agent = $this->registry->agent($code);
        $version = $agent->currentVersion;
        $level = $task->level;

        $subordinates = $podeDelegar && $level < config('agents.max_depth') ? $this->registry->subordinates($code) : [];
        $canDelegate = $subordinates !== [];

        $tools = [];
        if ($canDelegate) {
            $tools[] = $this->delegateTool($subordinates);
        }
        if ($version->allows('web_search')) {
            $tools[] = [
                'type' => 'web_search_20260318',
                'name' => 'web_search',
                'maxUses' => config('agents.web_search_max_uses'),
                'userLocation' => ['type' => 'approximate', 'country' => 'AO', 'city' => 'Luanda'],
            ];
        }

        $model = $version->model ?? config('agents.model');
        // As fichas podem indicar um modelo Claude; o motor Gemini usa sempre um modelo Gemini.
        if ($this->llm->engine() === 'gemini' && ! str_starts_with($model, 'gemini')) {
            $model = config('agents.gemini_model');
        }
        $effort = $canDelegate ? config('agents.effort_coordinator') : config('agents.effort_specialist');
        $system = $this->prompts->system($code, $canDelegate);
        $messages = [['role' => 'user', 'content' => $message]];

        $run = TaskRun::create([
            'task_id' => $task->id,
            'agent_version_id' => $version->id,
            'engine' => $this->llm->engine(),
            'model' => $model,
            'input' => $message,
            'status' => 'em_execucao',
        ]);
        $inicio = hrtime(true);
        $uso = ['api_calls' => 0, 'input_tokens' => 0, 'output_tokens' => 0, 'cache_read_tokens' => 0, 'cache_write_tokens' => 0];

        try {
            $response = null;
            for ($i = 0; $i < config('agents.max_iterations'); $i++) {
                $response = $this->llm->create($model, $system, $messages, $tools, $effort);

                $u = TokenBudget::usageOf($response);
                $this->budget->add($u);
                foreach ($u as $k => $v) {
                    $uso[$k] += $v;
                }

                if ($response->stopReason === 'refusal') {
                    $categoria = $response->stopDetails?->category ?? 'sem categoria';
                    $text = "[O modelo recusou este pedido (categoria: {$categoria}). Reformule o pedido ou trate-o manualmente.]";
                    $this->finishRun($run, $text, 'refusal', $uso, $inicio);

                    return [$text, $run];
                }

                $messages[] = ['role' => 'assistant', 'content' => $response->content];

                // Pesquisa web longa: o servidor pausa e espera que reenviemos para continuar.
                if ($response->stopReason === 'pause_turn') {
                    continue;
                }

                if ($response->stopReason !== 'tool_use') {
                    break;
                }

                $results = [];
                foreach ($response->content as $block) {
                    if ($block->type === 'tool_use') {
                        $results[] = $this->handleTool($task, $run, $block->id, $block->name, (array) $block->input, $subordinates);
                    }
                }
                // Todos os resultados numa única mensagem de utilizador.
                $messages[] = ['role' => 'user', 'content' => $results];
            }

            $text = $this->extractText($response);

            if ($response?->stopReason === 'max_tokens') {
                $text .= "\n\n[Aviso: resposta cortada por atingir o limite de tokens.]";
            } elseif ($response?->stopReason === 'tool_use') {
                $text .= "\n\n[Aviso: atingido o limite de iterações do agente antes de concluir.]";
            }

            $this->finishRun($run, $text, $response?->stopReason, $uso, $inicio);

            return [$text, $run];
        } catch (Throwable $e) {
            $run->update([
                'status' => 'falhou',
                'error' => Str::limit($e->getMessage(), 2000),
                'duration_ms' => (int) ((hrtime(true) - $inicio) / 1_000_000),
            ] + $uso + ['cost_usd' => $this->budget->cost($uso)]);

            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  list<string>  $subordinates
     * @return array<string, mixed>
     */
    private function handleTool(Task $task, TaskRun $run, string $toolUseId, string $name, array $input, array $subordinates): array
    {
        $call = ToolCall::create(['task_run_id' => $run->id, 'tool' => $name, 'parameters' => $input]);

        $erro = function (string $msg) use ($call, $toolUseId) {
            $call->update(['result' => $msg, 'is_error' => true]);

            return ['type' => 'tool_result', 'toolUseID' => $toolUseId, 'content' => $msg, 'isError' => true];
        };

        // Limite de ferramentas: só delegar_tarefa, e só se a ficha o permitir.
        if ($name !== self::TOOL_DELEGATE || $subordinates === []) {
            return $erro("Ferramenta não permitida para este agente: {$name}");
        }

        foreach (['agente_id', 'objectivo', 'contexto', 'entrega', 'prazo'] as $campo) {
            if (! isset($input[$campo]) || ! is_string($input[$campo])) {
                return $erro("Campo em falta ou inválido: {$campo}");
            }
        }

        $destino = $input['agente_id'];
        if (! in_array($destino, $subordinates, true)) {
            return $erro("O agente {$destino} não faz parte da tua equipa. Escolhe um dos agentes listados.");
        }

        if ($motivo = $this->budget->blockDelegationReason()) {
            return $erro($motivo);
        }
        $this->budget->delegations++;

        $child = Task::create([
            'client_id' => $task->client_id,
            'parent_task_id' => $task->id,
            'root_task_id' => $task->root_task_id ?? $task->id,
            'agent_id' => $this->registry->agent($destino)->id,
            'requested_by' => $task->requested_by,
            'level' => $task->level + 1,
            'title' => Str::limit($input['objectivo'], 120),
            'objective' => $input['objectivo'],
            'context' => $input['contexto'],
            'expected_deliverable' => $input['entrega'],
            'due' => $input['prazo'],
            'validation' => 'Coordenador: '.$task->agent->code,
            'status' => TaskStatus::Pendente,
        ]);
        $child->setRelation('client', $task->client);
        $child->transitionTo(TaskStatus::EmExecucao, ['started_at' => now()]);

        $message = $this->prompts->taskMessage([
            'objectivo' => $input['objectivo'],
            'contexto' => $input['contexto'],
            'entrega' => $input['entrega'],
            'prazo' => $input['prazo'],
        ], $task->client?->perfilParaAgentes(), $task->agent->code);

        try {
            [$entrega, $childRun] = $this->runTask($child, $message);
        } catch (Throwable $e) {
            $child->transitionTo(TaskStatus::Falhou, ['error' => Str::limit($e->getMessage(), 2000), 'finished_at' => now()]);
            report($e);

            return $erro("Falha ao executar o agente {$destino}. Conclui sem esta entrega e indica-o.");
        }

        Deliverable::create([
            'task_id' => $child->id,
            'task_run_id' => $childRun->id,
            'content' => $entrega,
            'status' => DeliverableStatus::Interno,
        ]);
        $child->transitionTo(TaskStatus::Concluida, ['finished_at' => now()]);

        $nomeDestino = $this->registry->agent($destino)->name;
        $resultado = "Entrega de {$nomeDestino} ({$destino}):\n\n{$entrega}";
        $call->update(['result' => Str::limit($resultado, 500)]);

        return ['type' => 'tool_result', 'toolUseID' => $toolUseId, 'content' => $resultado];
    }

    /** @param list<string> $subordinates */
    private function delegateTool(array $subordinates): array
    {
        return [
            'name' => self::TOOL_DELEGATE,
            'description' => 'Atribui uma tarefa a um agente da tua equipa e devolve a entrega produzida por ele. '
                .'Usa-a quando a tarefa exige o trabalho especializado desse agente. O agente não vê a tua conversa: '
                .'o campo contexto tem de conter toda a informação necessária (cliente, sector, localização, objectivos, dados, restrições, '
                .'e entregas de outros agentes de que dependa). Podes chamar a ferramenta várias vezes na mesma resposta para tarefas independentes.',
            'strict' => true,
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'agente_id' => [
                        'type' => 'string',
                        'enum' => $subordinates,
                        'description' => 'Código do agente que recebe a tarefa (ex.: 02.5).',
                    ],
                    'objectivo' => ['type' => 'string', 'description' => 'O que se pretende alcançar com esta tarefa.'],
                    'contexto' => ['type' => 'string', 'description' => 'Toda a informação de que o agente precisa: cliente, desafio, dados fornecidos, restrições.'],
                    'entrega' => ['type' => 'string', 'description' => 'O que o agente deve apresentar e em que forma.'],
                    'prazo' => ['type' => 'string', 'description' => 'Prazo pedido, ou "não definido".'],
                ],
                'required' => ['agente_id', 'objectivo', 'contexto', 'entrega', 'prazo'],
                'additionalProperties' => false,
            ],
        ];
    }

    /** @param array<string, int> $uso */
    private function finishRun(TaskRun $run, string $text, ?string $stopReason, array $uso, int $inicio): void
    {
        $run->update([
            'output' => $text,
            'status' => 'concluida',
            'stop_reason' => $stopReason,
            'duration_ms' => (int) ((hrtime(true) - $inicio) / 1_000_000),
            'cost_usd' => $this->budget->cost($uso),
        ] + $uso);
    }

    private function extractText(?object $response): string
    {
        if ($response === null) {
            return '';
        }

        $partes = [];
        foreach ($response->content as $block) {
            if ($block->type === 'text') {
                $partes[] = $block->text;
            }
        }

        return trim(implode('', $partes));
    }
}
