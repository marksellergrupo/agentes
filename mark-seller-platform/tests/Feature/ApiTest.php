<?php

use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Role;
use App\Domain\Tasks\Models\Task;
use Laravel\Sanctum\Sanctum;
use Tests\Support\FakeLlm;

beforeEach(function () {
    $this->llm = prepararPlataforma();
    $this->a = Client::factory()->create(['name' => 'Cliente A']);
    $this->b = Client::factory()->create(['name' => 'Cliente B']);
    $this->direccao = utilizador(Role::Direccao);
    $this->gestorA = utilizador(Role::GestorConta, $this->a);
    $this->operadorA = pessoaDaEmpresa(comPacote($this->a));
});

it('faz login com email e palavra-passe e devolve um token', function () {
    $this->direccao->update(['password' => 'segredo-forte-123']);

    $r = $this->postJson('/api/login', ['email' => $this->direccao->email, 'password' => 'segredo-forte-123'])
        ->assertOk()
        ->assertJsonPath('utilizador.papel', 'direccao')
        ->assertJsonPath('utilizador.pode_aprovar', true);

    $this->withToken($r->json('token'))->getJson('/api/me')->assertOk()->assertJsonPath('utilizador.id', $this->direccao->id);
});

it('recusa credenciais erradas e utilizadores sem papel de equipa', function () {
    $this->postJson('/api/login', ['email' => $this->direccao->email, 'password' => 'errada'])->assertUnprocessable();

    $cliente = App\Models\User::factory()->create(); // sem papel de equipa e sem empresa
    $cliente->update(['password' => 'segredo-forte-123']);
    $this->postJson('/api/login', ['email' => $cliente->email, 'password' => 'segredo-forte-123'])->assertUnprocessable();
});

it('exige autenticação', function () {
    $this->getJson('/api/agentes')->assertUnauthorized();
    $this->postJson('/api/pedidos', [])->assertUnauthorized();
});

it('lista os 51 agentes com a forma que a página espera', function () {
    Sanctum::actingAs($this->gestorA);

    $this->getJson('/api/agentes')
        ->assertOk()
        ->assertJsonCount(51, 'agentes')
        ->assertJsonCount(12, 'areas')
        ->assertJsonPath('agentes.0.id', '01.1')
        ->assertJsonPath('agentes.0.coordena', '*')
        ->assertJsonStructure(['modelo', 'motor', 'agentes' => [['id', 'nome', 'area', 'missao', 'entregas', 'prioritario', 'pesquisa_web']]]);
});

it('só lista os clientes do utilizador', function () {
    Sanctum::actingAs($this->gestorA);

    $this->getJson('/api/clientes')->assertOk()->assertJsonCount(1, 'clientes')->assertJsonPath('clientes.0.nome', 'Cliente A');
});

it('cria um pedido que aparece no admin, e devolve o resultado com delegações', function () {
    $this->llm
        ->script('01.1', FakeLlm::delegate(['agente_id' => '04.5', 'objectivo' => 'Anúncios']), FakeLlm::text('Plano final.'))
        ->script('04.5', FakeLlm::text('Três anúncios.'));

    Sanctum::actingAs($this->operadorA);

    $r = $this->postJson('/api/pedidos', ['agente' => '01.1', 'pedido' => "Campanha para armazéns\nDetalhes…", 'cliente_id' => $this->a->id])
        ->assertCreated()
        ->assertJsonPath('titulo', 'Campanha para armazéns')
        ->assertJsonPath('estado', 'aguarda_aprovacao')   // fila síncrona nos testes
        ->assertJsonPath('resposta', 'Plano final.')
        ->assertJsonPath('delegacoes.0.para', '04.5')
        ->assertJsonPath('delegacoes.0.resultado', 'Três anúncios.')
        ->assertJsonPath('pode_decidir', false);            // operador não aprova

    $task = Task::find($r->json('id'));
    expect($task->requested_by)->toBe($this->operadorA->id)
        ->and($task->client_id)->toBe($this->a->id)
        ->and($r->json('url_admin'))->toContain("/app/{$this->a->slug}/pedidos/{$task->id}"); // pessoa da empresa: abre no portal
});

it('não deixa criar nem ver pedidos de clientes de outros', function () {
    Sanctum::actingAs($this->gestorA);
    $this->postJson('/api/pedidos', ['agente' => '04.5', 'pedido' => 'x', 'cliente_id' => $this->b->id])->assertForbidden();

    Sanctum::actingAs($this->direccao);
    $idB = $this->postJson('/api/pedidos', ['agente' => '04.5', 'pedido' => 'x', 'cliente_id' => $this->b->id])->json('id');

    Sanctum::actingAs($this->gestorA);
    $this->getJson("/api/pedidos/{$idB}")->assertNotFound();
    expect(collect($this->getJson('/api/pedidos')->json('execucoes'))->pluck('id'))->not->toContain($idB);
});

it('valida o agente', function () {
    Sanctum::actingAs($this->direccao);

    $this->postJson('/api/pedidos', ['agente' => '99.9', 'pedido' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('agente');
});

it('o gestor aprova e pede alterações pela API; o operador não', function () {
    $this->llm->script('04.5', FakeLlm::text('v1'), FakeLlm::text('v2'));

    Sanctum::actingAs($this->gestorA);
    $id = $this->postJson('/api/pedidos', ['agente' => '04.5', 'pedido' => 'Anúncios', 'cliente_id' => $this->a->id])
        ->assertJsonPath('pode_decidir', true)->json('id');

    Sanctum::actingAs($this->operadorA);
    $this->postJson("/api/pedidos/{$id}/decisao", ['decisao' => 'aprovado'])->assertForbidden();

    Sanctum::actingAs($this->gestorA);
    $this->postJson("/api/pedidos/{$id}/decisao", ['decisao' => 'alteracoes'])->assertStatus(422);
    $this->postJson("/api/pedidos/{$id}/decisao", ['decisao' => 'alteracoes', 'comentario' => 'Mais curto'])
        ->assertOk()->assertJsonPath('versao', 2)->assertJsonPath('resposta', 'v2');

    $this->postJson("/api/pedidos/{$id}/decisao", ['decisao' => 'aprovado', 'comentario' => 'Ok'])
        ->assertOk()
        ->assertJsonPath('estado', 'aprovada')
        ->assertJsonPath('aprovacoes.0.decisao', 'aprovado')
        ->assertJsonPath('aprovacoes.1.decisao', 'alteracoes');
});

it('repete um pedido que falhou', function () {
    $this->llm->script('04.5', function () {
        throw new RuntimeException('falha');
    });

    Sanctum::actingAs($this->gestorA);
    $id = $this->postJson('/api/pedidos', ['agente' => '04.5', 'pedido' => 'x', 'cliente_id' => $this->a->id])
        ->assertJsonPath('estado', 'falhou')->assertJsonPath('pode_repetir', true)->json('id');

    $this->postJson("/api/pedidos/{$id}/repetir")->assertOk()->assertJsonPath('estado', 'aguarda_aprovacao');
});

it('serve a página dos agentes', function () {
    $this->get('/agentes')->assertRedirect('/agentes/');
    expect(file_get_contents(public_path('agentes/index.html')))->toContain("const API = '/api'");
});
