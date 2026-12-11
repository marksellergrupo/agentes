<?php

use App\Domain\Agents\Models\Agent;
use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Role;
use App\Domain\Tasks\Actions\CreateTask;
use App\Domain\Tasks\Models\ToolCall;
use Tests\Support\FakeLlm;

beforeEach(function () {
    $this->llm = prepararPlataforma();
    $this->cliente = Client::factory()->create();
    $this->direccao = utilizador(Role::Direccao);
    $this->pedir = fn (string $code) => app(CreateTask::class)->handle($this->direccao, [
        'client_id' => $this->cliente->id,
        'agent_id' => Agent::where('code', $code)->value('id'),
        'objective' => 'Teste',
    ]);
});

it('só entrega ao modelo as ferramentas listadas na ficha', function () {
    ($this->pedir)('04.5'); // especialista sem ferramentas
    ($this->pedir)('02.2'); // especialista com pesquisa web
    ($this->pedir)('02.1'); // director de área

    [$copy, $prosp, $comercial] = $this->llm->calls;
    expect($copy['tools'])->toBe([])
        ->and(array_column($prosp['tools'], 'name'))->toBe(['web_search'])
        ->and(array_column($comercial['tools'], 'name'))->toBe(['delegar_tarefa'])
        ->and($comercial['tools'][0]['inputSchema']['properties']['agente_id']['enum'])
        ->toBe(['02.2', '02.3', '02.4', '02.5', '02.6']);
});

it('um especialista nunca consegue delegar, mesmo que o modelo tente', function () {
    $this->llm->script('04.5',
        FakeLlm::delegate(['agente_id' => '04.4']),
        FakeLlm::text('Feito sozinho.'));

    $task = ($this->pedir)('04.5');

    expect($task->descendants()->count())->toBe(0);
    $call = ToolCall::sole();
    expect($call->is_error)->toBeTrue()->and($call->result)->toContain('não permitida');
});

it('um director de área não delega fora da sua área', function () {
    $this->llm->script('02.1',
        FakeLlm::delegate(['agente_id' => '04.5']),
        FakeLlm::text('Concluído.'));

    $task = ($this->pedir)('02.1');

    expect($task->descendants()->count())->toBe(0)
        ->and(ToolCall::sole()->result)->toContain('não faz parte da tua equipa');
});

it('rejeita ferramentas desconhecidas', function () {
    $this->llm->script('01.1',
        FakeLlm::delegate(['tool' => 'enviar_email', 'agente_id' => '04.5']),
        FakeLlm::text('Concluído.'));

    ($this->pedir)('01.1');

    expect(ToolCall::sole()->is_error)->toBeTrue();
});

it('pára de delegar ao atingir o limite de delegações do pedido', function () {
    config(['agents.max_delegations_per_request' => 1]);

    $this->llm->script('01.1',
        FakeLlm::delegate(['agente_id' => '03.2'], ['agente_id' => '11.1']),
        FakeLlm::text('Concluído.'));

    $task = ($this->pedir)('01.1');

    expect($task->descendants()->count())->toBe(1)
        ->and(ToolCall::where('is_error', true)->sole()->result)->toContain('Limite de delegações');
});

it('não deixa o Director-Geral (nível 0) passar da profundidade máxima', function () {
    // 01.1 -> 04.1 (nível 1) -> 04.5 (nível 2): no nível 2 já não há ferramentas.
    $this->llm
        ->script('01.1', FakeLlm::delegate(['agente_id' => '04.1']), FakeLlm::text('ok'))
        ->script('04.1', FakeLlm::delegate(['agente_id' => '04.5']), FakeLlm::text('ok'));

    ($this->pedir)('01.1');

    $especialista = collect($this->llm->calls)->firstWhere('agent', '04.5');
    expect($especialista['tools'])->toBe([]);
});
