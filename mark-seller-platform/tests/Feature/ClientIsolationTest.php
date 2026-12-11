<?php

use App\Domain\Approvals\Actions\DecideDeliverable;
use App\Domain\Approvals\ApprovalDecision;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Role;
use App\Domain\Tasks\Actions\CreateTask;
use App\Domain\Tasks\Models\Deliverable;
use App\Domain\Tasks\Models\Task;
use Illuminate\Auth\Access\AuthorizationException;

beforeEach(function () {
    prepararPlataforma();
    $this->a = Client::factory()->create(['name' => 'Cliente A']);
    $this->b = Client::factory()->create(['name' => 'Cliente B']);
    $this->direccao = utilizador(Role::Direccao);
    $this->gestorA = utilizador(Role::GestorConta, $this->a);
    $this->operadorA = utilizador(Role::Operador, $this->a);

    $this->tarefaA = app(CreateTask::class)->handle($this->direccao, ['client_id' => $this->a->id, 'objective' => 'A']);
    $this->tarefaB = app(CreateTask::class)->handle($this->direccao, ['client_id' => $this->b->id, 'objective' => 'B']);
    $this->interna = app(CreateTask::class)->handle($this->direccao, ['client_id' => null, 'objective' => 'Interna']);
});

it('um gestor de conta só vê os clientes, pedidos, entregas e decisões dos seus clientes', function () {
    app(DecideDeliverable::class)->handle($this->direccao, $this->tarefaB->refresh(), ApprovalDecision::Aprovado);

    $this->actingAs($this->gestorA);

    expect(Client::pluck('name')->all())->toBe(['Cliente A'])
        ->and(Task::whereNull('parent_task_id')->pluck('id')->all())->toBe([$this->tarefaA->id])
        ->and(Deliverable::count())->toBe(1)
        ->and(Approval::count())->toBe(0)
        ->and(Task::find($this->tarefaB->id))->toBeNull();
});

it('a direcção vê tudo, incluindo pedidos internos', function () {
    $this->actingAs($this->direccao);

    expect(Client::count())->toBe(2)
        ->and(Task::whereNull('parent_task_id')->count())->toBe(3);
});

it('não deixa criar pedidos para clientes de outros', function () {
    app(CreateTask::class)->handle($this->gestorA, ['client_id' => $this->b->id, 'objective' => 'x']);
})->throws(AuthorizationException::class);

it('pedidos internos (sem cliente) são só da direcção', function () {
    app(CreateTask::class)->handle($this->gestorA, ['client_id' => null, 'objective' => 'x']);
})->throws(AuthorizationException::class);

it('o gestor aprova os seus clientes mas não os de outros', function () {
    app(DecideDeliverable::class)->handle($this->gestorA, $this->tarefaA->refresh(), ApprovalDecision::Aprovado);
    expect($this->tarefaA->refresh()->status->value)->toBe('aprovada');

    app(DecideDeliverable::class)->handle($this->gestorA, $this->tarefaB->refresh(), ApprovalDecision::Aprovado);
})->throws(AuthorizationException::class);

it('um operador cria pedidos mas não aprova', function () {
    $t = app(CreateTask::class)->handle($this->operadorA, ['client_id' => $this->a->id, 'objective' => 'x']);
    expect($t->requested_by)->toBe($this->operadorA->id);

    app(DecideDeliverable::class)->handle($this->operadorA, $t->refresh(), ApprovalDecision::Aprovado);
})->throws(AuthorizationException::class);

it('não se aprova duas vezes a mesma entrega', function () {
    app(DecideDeliverable::class)->handle($this->direccao, $this->tarefaA->refresh(), ApprovalDecision::Aprovado);
    app(DecideDeliverable::class)->handle($this->direccao, $this->tarefaA->refresh(), ApprovalDecision::Rejeitado);
})->throws(AuthorizationException::class);
