<?php

use App\Domain\Agents\Models\Agent;
use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Role;
use App\Domain\Tasks\Actions\CreateTask;
use App\Domain\Tasks\Models\Task;
use App\Filament\Resources\Tasks\Pages\CreateTask as CreateTaskPage;
use App\Filament\Resources\Tasks\Pages\ViewTask;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\Support\FakeLlm;

beforeEach(function () {
    $this->llm = prepararPlataforma();
    $this->a = Client::factory()->create(['name' => 'Cliente A']);
    $this->b = Client::factory()->create(['name' => 'Cliente B']);
    $this->direccao = utilizador(Role::Direccao);
    $this->gestorA = utilizador(Role::GestorConta, $this->a);
    Filament::setCurrentPanel('admin');
});

it('mostra a página de login', function () {
    $this->get('/admin/login')->assertOk();
});

it('a direcção abre todas as páginas do painel', function () {
    $this->llm->script('01.1',
        FakeLlm::delegate(['agente_id' => '04.1']),
        FakeLlm::text("## Resumo executivo\nTudo pronto."));
    $task = app(CreateTask::class)->handle($this->direccao, ['client_id' => $this->a->id, 'objective' => 'Plano']);

    $this->actingAs($this->direccao);

    foreach ([
        '/admin', '/admin/tasks', '/admin/tasks/create', "/admin/tasks/{$task->id}",
        '/admin/clients', '/admin/clients/create', "/admin/clients/{$this->a->id}", "/admin/clients/{$this->a->id}/edit",
        '/admin/agents', '/admin/agents/'.Agent::where('code', '01.1')->value('id'),
        '/admin/approvals', '/admin/users', '/admin/users/create',
    ] as $url) {
        $this->get($url)->assertOk();
    }

    $this->get("/admin/tasks/{$task->id}")->assertSee('Tudo pronto.')->assertSee('Delegações');
});

it('um gestor não abre pedidos nem clientes de outros, nem a gestão de utilizadores', function () {
    $tarefaB = app(CreateTask::class)->handle($this->direccao, ['client_id' => $this->b->id, 'objective' => 'B']);

    $this->actingAs($this->gestorA);

    $this->get("/admin/tasks/{$tarefaB->id}")->assertNotFound();
    $this->get("/admin/clients/{$this->b->id}")->assertNotFound();
    $this->get('/admin/users')->assertForbidden();
    $this->get('/admin/tasks')->assertOk()->assertDontSee('Cliente B');
});

it('um utilizador sem papel de equipa não entra no painel', function () {
    $this->actingAs(pessoaDaEmpresa($this->a, App\Domain\Clients\CompanyRole::Administrador));

    $this->get('/admin')->assertForbidden();
});

it('cria um pedido pelo formulário e aprova-o pela página do pedido', function () {
    $this->actingAs($this->gestorA);

    Livewire::test(CreateTaskPage::class)
        ->fillForm([
            'client_id' => $this->a->id,
            'objective' => 'Três anúncios para armazéns',
            'expected_deliverable' => 'Três anúncios',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $task = Task::whereNull('parent_task_id')->latest('id')->first();
    expect($task->requested_by)->toBe($this->gestorA->id)
        ->and($task->agent->code)->toBe('01.1')
        ->and($task->status->value)->toBe('aguarda_aprovacao');

    Livewire::test(ViewTask::class, ['record' => $task->id])
        ->callAction('aprovar', ['comment' => 'Validado'])
        ->assertNotified();

    expect($task->refresh()->status->value)->toBe('aprovada');
});
