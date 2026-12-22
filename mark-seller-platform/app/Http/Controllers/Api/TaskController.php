<?php

namespace App\Http\Controllers\Api;

use App\Domain\Agents\Models\Agent;
use App\Domain\Approvals\Actions\DecideDeliverable;
use App\Domain\Approvals\ApprovalDecision;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Billing\PlanLimitException;
use App\Domain\Tasks\Actions\CreateTask;
use App\Domain\Tasks\Actions\RetryTask;
use App\Domain\Tasks\Enums\TaskStatus;
use App\Domain\Tasks\Models\Task;
use App\Filament\App\Resources\Tasks\TaskResource as PortalTaskResource;
use App\Filament\Resources\Tasks\TaskResource;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Pedidos aos agentes. Os pedidos correm na fila: a página cria o pedido e
 * consulta GET /api/pedidos/{id} até o estado deixar de ser "pendente"/"em_execucao".
 */
class TaskController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $tarefas = Task::query()
            ->whereNull('parent_task_id')
            ->with(['agent', 'client'])
            ->withCount('descendants')
            ->latest('id')
            ->limit((int) min($request->integer('limite', 50), 200))
            ->get();

        return response()->json([
            'execucoes' => $tarefas->map(fn (Task $t) => [
                'id' => $t->id,
                'agente' => $t->agent->code,
                'nome' => $t->agent->name,
                'titulo' => $t->title,
                'pedido' => Str::limit($t->objective, 160),
                'cliente' => $t->client?->name,
                'estado' => $t->status->value,
                'estado_nome' => $t->status->getLabel(),
                'delegacoes' => $t->descendants_count,
                'data' => $t->created_at?->toIso8601String(),
            ]),
        ]);
    }

    public function store(Request $request, CreateTask $criar): JsonResponse
    {
        $dados = $request->validate([
            'agente' => ['required_without:fluxo', 'nullable', 'string', Rule::exists('agents', 'code')->where('active', true)],
            'fluxo' => ['nullable', 'string', Rule::in(array_keys(config('workflows', [])))],
            'pedido' => ['required', 'string', 'max:20000'],
            'cliente_id' => ['nullable', 'integer'],
            'titulo' => ['nullable', 'string', 'max:120'],
            'entrega' => ['nullable', 'string', 'max:2000'],
            'prazo' => ['nullable', 'string', 'max:255'],
        ]);

        Gate::authorize('create', Task::class);

        $primeiraLinha = trim(strtok($dados['pedido'], "\n") ?: $dados['pedido']);

        try {
            $task = $criar->handle($request->user(), [
                'client_id' => $dados['cliente_id'] ?? null,
                'agent_id' => filled($dados['agente'] ?? null) ? Agent::where('code', $dados['agente'])->value('id') : null,
                'workflow' => $dados['fluxo'] ?? null,
                'title' => $dados['titulo'] ?? Str::limit($primeiraLinha, 117),
                'objective' => $dados['pedido'],
                'expected_deliverable' => $dados['entrega'] ?? null,
                'due' => $dados['prazo'] ?? null,
            ]);
        } catch (PlanLimitException $e) {
            // Limite do pacote da empresa: a página mostra a mensagem tal como está.
            return response()->json(['message' => $e->getMessage(), 'limite_pacote' => true], 422);
        }

        return response()->json($this->detalhe($task->refresh()), 201);
    }

    public function show(Task $pedido): JsonResponse
    {
        Gate::authorize('view', $pedido);

        return response()->json($this->detalhe($pedido));
    }

    public function decide(Request $request, Task $pedido, DecideDeliverable $decidir): JsonResponse
    {
        $dados = $request->validate([
            'decisao' => ['required', Rule::enum(ApprovalDecision::class)],
            'comentario' => ['nullable', 'string', 'max:5000'],
        ]);

        try {
            $decidir->handle($request->user(), $pedido, ApprovalDecision::from($dados['decisao']), $dados['comentario'] ?? null);
        } catch (InvalidArgumentException $e) {
            return response()->json(['erro' => $e->getMessage()], 422);
        }

        return response()->json($this->detalhe($pedido->refresh()));
    }

    public function retry(Request $request, Task $pedido, RetryTask $repetir): JsonResponse
    {
        $repetir->handle($request->user(), $pedido);

        return response()->json($this->detalhe($pedido->refresh()));
    }

    /** @return array<string, mixed> */
    /** Equipa Mark Seller abre o pedido no /admin; as empresas no seu portal /app/{empresa}. */
    private function urlPainel(Task $t): string
    {
        $user = request()->user();

        if ($user?->isStaff() || $t->client_id === null) {
            return TaskResource::getUrl('view', ['record' => $t], panel: 'admin');
        }

        return PortalTaskResource::getUrl('view', ['record' => $t], panel: 'app', tenant: $t->client()->withoutGlobalScopes()->first());
    }

    private function detalhe(Task $t): array
    {
        $t->loadMissing(['agent', 'client', 'latestDeliverable', 'approvals.approver']);
        $subtarefas = $t->descendants()->with(['agent', 'parent.agent', 'latestDeliverable'])->get();
        $aCorrer = in_array($t->status, [TaskStatus::Pendente, TaskStatus::EmExecucao], true);

        $progresso = [[
            'id' => $t->agent->code,
            'nivel' => 0,
            'estado' => $t->status->value,
        ]];
        foreach ($subtarefas as $s) {
            $progresso[] = ['id' => $s->agent->code, 'nivel' => $s->level, 'estado' => $s->status->value];
        }

        $duracao = $t->started_at && ($t->finished_at ?? null)
            ? (int) $t->started_at->diffInSeconds($t->finished_at)
            : ($t->started_at ? (int) $t->started_at->diffInSeconds(now()) : null);

        return [
            'id' => $t->id,
            'agente' => $t->agent->code,
            'nome' => $t->agent->name,
            'titulo' => $t->title,
            'fluxo' => $t->workflow,
            'fluxo_nome' => $t->workflowName(),
            'arte' => $t->latestAsset ? ['url' => $t->latestAsset->url(), 'descarregar' => $t->latestAsset->url(download: true)] : null,
            'post' => $t->socialPost ? [
                'texto' => $t->socialPost->fullText(),
                'redes' => $t->socialPost->platforms,
                'horario' => $t->socialPost->suggested_time,
                'estado' => $t->socialPost->status->value,
                'estado_nome' => $t->socialPost->status->getLabel(),
                'erro' => $t->socialPost->error,
            ] : null,
            'pedido' => $t->objective,
            'cliente' => $t->client ? ['id' => $t->client->id, 'nome' => $t->client->name] : null,
            'estado' => $t->status->value,
            'estado_nome' => $t->status->getLabel(),
            'a_correr' => $aCorrer,
            'erro' => $t->error,
            'resposta' => $aCorrer ? null : $t->latestDeliverable?->content,
            'versao' => $t->latestDeliverable?->version,
            'estado_entrega' => $t->latestDeliverable?->status?->value,
            'progresso' => $progresso,
            'delegacoes' => $subtarefas->map(fn (Task $s) => [
                'de' => $s->parent?->agent->code,
                'para' => $s->agent->code,
                'nivel' => $s->level,
                'objectivo' => $s->objective,
                'estado' => match ($s->status) {
                    TaskStatus::Concluida => 'concluido',
                    TaskStatus::Falhou => 'erro',
                    default => 'em_curso',
                },
                'resultado' => $s->latestDeliverable?->content,
                'erro' => $s->error,
            ])->values(),
            'uso' => [
                'pedidos_api' => $t->api_calls,
                'tokens_entrada' => $t->input_tokens,
                'tokens_saida' => $t->output_tokens,
            ],
            'custo_estimado_usd' => round((float) $t->cost_usd, 4),
            'motor' => $t->runs()->latest('id')->value('engine'),
            'duracao_s' => $duracao,
            'data' => $t->created_at?->toIso8601String(),
            'pode_decidir' => Gate::allows('decide', $t),
            'pode_repetir' => Gate::allows('retry', $t),
            'aprovacoes' => $t->approvals->map(fn (Approval $a) => [
                'decisao' => $a->decision->value,
                'decisao_nome' => $a->decision->getLabel(),
                'por' => $a->approver?->name,
                'comentario' => $a->comment,
                'data' => $a->created_at?->toIso8601String(),
            ])->values(),
            'url_admin' => $this->urlPainel($t),
        ];
    }
}
