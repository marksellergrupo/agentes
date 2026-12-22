<?php

use App\Domain\Approvals\Actions\DecideDeliverable;
use App\Domain\Approvals\ApprovalDecision;
use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Role;
use App\Domain\Tasks\Actions\CreateTask;
use App\Domain\Tasks\Actions\RetryTask;
use App\Domain\Tasks\Enums\DeliverableStatus;
use App\Domain\Tasks\Enums\TaskStatus;
use App\Domain\Tasks\Models\Task;
use App\Domain\Tasks\Models\ToolCall;
use Tests\Support\FakeLlm;

beforeEach(function () {
    $this->llm = prepararPlataforma();
    $this->cliente = Client::factory()->create(['name' => 'Mark Decor', 'sector' => 'Resina epóxi']);
    $this->direccao = utilizador(Role::Direccao);
});

it('corre um pedido pelo Director-Geral, delega em dois níveis e fica a aguardar aprovação', function () {
    $this->llm
        ->script('01.1',
            FakeLlm::delegate(['agente_id' => '04.1', 'objectivo' => 'Plano de comunicação']),
            FakeLlm::text("## Resumo executivo\nPlano consolidado."))
        ->script('04.1',
            FakeLlm::delegate(['agente_id' => '04.5', 'objectivo' => 'Três anúncios']),
            FakeLlm::text('Plano de marketing com anúncios.'))
        ->script('04.5', FakeLlm::text('Anúncio 1, 2 e 3.'));

    $task = app(CreateTask::class)->handle($this->direccao, [
        'client_id' => $this->cliente->id,
        'objective' => 'Captar empresas para resina epóxi em Luanda',
    ]);

    $task->refresh();
    expect($task->status)->toBe(TaskStatus::AguardaAprovacao)
        ->and($task->agent->code)->toBe('01.1')
        ->and($task->api_calls)->toBe(5)
        ->and((float) $task->cost_usd)->toBeGreaterThan(0);

    // Árvore: 01.1 -> 04.1 -> 04.5
    $filhos = $task->descendants()->with('agent')->get();
    expect($filhos->pluck('agent.code')->all())->toBe(['04.1', '04.5'])
        ->and($filhos->pluck('level')->all())->toBe([1, 2])
        ->and($filhos->every(fn (Task $t) => $t->status === TaskStatus::Concluida))->toBeTrue()
        ->and($filhos->every(fn (Task $t) => $t->client_id === $this->cliente->id))->toBeTrue();

    // A entrega final é a consolidação do Director-Geral, pendente de validação.
    expect($task->latestDeliverable->content)->toContain('Plano consolidado')
        ->and($task->latestDeliverable->status)->toBe(DeliverableStatus::Pendente);

    // Cada execução regista a versão da ficha usada; cada delegação fica auditada.
    expect($task->runs()->first()->agentVersion->agent->code)->toBe('01.1')
        ->and(ToolCall::where('tool', 'delegar_tarefa')->count())->toBe(2);

    // O perfil do cliente segue com a tarefa e com as subtarefas.
    expect($this->llm->calls[0]['messages'][0]['content'])->toContain('# Cliente: Mark Decor');
    $chamada0405 = collect($this->llm->calls)->firstWhere('agent', '04.5');
    expect($chamada0405['messages'][0]['content'])
        ->toContain('# Cliente: Mark Decor')
        ->toContain('Tarefa atribuída por Agente Director de Marketing (04.1)');
});

it('regista a aprovação humana e fecha o pedido', function () {
    $task = app(CreateTask::class)->handle($this->direccao, [
        'client_id' => $this->cliente->id,
        'agent_id' => \App\Domain\Agents\Models\Agent::where('code', '04.5')->value('id'),
        'objective' => 'Três anúncios',
    ]);

    app(DecideDeliverable::class)->handle($this->direccao, $task->refresh(), ApprovalDecision::Aprovado, 'Ok');

    $task->refresh();
    expect($task->status)->toBe(TaskStatus::Aprovada)
        ->and($task->latestDeliverable->status)->toBe(DeliverableStatus::Aprovado)
        ->and($task->approvals()->first()->approver_id)->toBe($this->direccao->id);
});

it('ao pedir alterações volta a correr o agente com a versão anterior e os comentários', function () {
    $this->llm->script('04.5',
        FakeLlm::text('Versão 1 dos anúncios.'),
        FakeLlm::text('Versão 2 dos anúncios, mais curta.'));

    $task = app(CreateTask::class)->handle($this->direccao, [
        'client_id' => $this->cliente->id,
        'agent_id' => \App\Domain\Agents\Models\Agent::where('code', '04.5')->value('id'),
        'objective' => 'Três anúncios',
    ]);

    app(DecideDeliverable::class)->handle($this->direccao, $task->refresh(), ApprovalDecision::Alteracoes, 'Textos mais curtos.');

    $task->refresh();
    expect($task->status)->toBe(TaskStatus::AguardaAprovacao)
        ->and($task->deliverables()->count())->toBe(2)
        ->and($task->latestDeliverable->version)->toBe(2)
        ->and($task->latestDeliverable->content)->toContain('Versão 2')
        ->and($task->deliverables()->where('version', 1)->first()->status)->toBe(DeliverableStatus::Substituido);

    $segunda = $this->llm->calls[1]['messages'][0]['content'];
    expect($segunda)->toContain('Versão 1 dos anúncios.')->toContain('Textos mais curtos.');
});

it('exige comentário ao pedir alterações', function () {
    $task = app(CreateTask::class)->handle($this->direccao, [
        'client_id' => $this->cliente->id,
        'objective' => 'Plano',
    ]);

    app(DecideDeliverable::class)->handle($this->direccao, $task->refresh(), ApprovalDecision::Alteracoes, '');
})->throws(InvalidArgumentException::class);

it('marca o pedido como falhado quando o modelo dá erro e permite repetir', function () {
    $this->llm->script('01.1', function () {
        throw new RuntimeException('API indisponível');
    });

    $task = app(CreateTask::class)->handle($this->direccao, [
        'client_id' => $this->cliente->id,
        'objective' => 'Plano',
    ]);

    $task->refresh();
    expect($task->status)->toBe(TaskStatus::Falhou)
        ->and($task->error)->toContain('API indisponível')
        ->and($task->runs()->first()->status)->toBe('falhou');

    app(RetryTask::class)->handle($this->direccao, $task);

    expect($task->refresh()->status)->toBe(TaskStatus::AguardaAprovacao);
});

it('uma subtarefa que falha não derruba o pedido: o coordenador recebe o erro', function () {
    $this->llm
        ->script('01.1',
            FakeLlm::delegate(['agente_id' => '03.2']),
            fn (array $messages) => FakeLlm::text('Concluído sem a entrega do 03.2.'))
        ->script('03.2', function () {
            throw new RuntimeException('falha no especialista');
        });

    $task = app(CreateTask::class)->handle($this->direccao, ['client_id' => $this->cliente->id, 'objective' => 'Plano']);

    $task->refresh();
    expect($task->status)->toBe(TaskStatus::AguardaAprovacao)
        ->and($task->descendants()->first()->status)->toBe(TaskStatus::Falhou);

    $resultado = $this->llm->calls[2]['messages'][2]['content'][0];
    expect($resultado['isError'])->toBeTrue();
});
