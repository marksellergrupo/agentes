<?php

use App\Domain\Agents\Models\Agent;
use App\Domain\Billing\Enums\PaymentMethod;
use App\Domain\Billing\Enums\PaymentStatus;
use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Models\Plan;
use App\Domain\Billing\PlanLimitException;
use App\Domain\Billing\Services\SubscriptionService;
use App\Domain\Clients\CompanyRole;
use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Role;
use App\Domain\Tasks\Actions\CreateTask;
use App\Domain\Tasks\Models\Task;
use App\Filament\App\Pages\Tenancy\RegisterCompany;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

beforeEach(function () {
    prepararPlataforma();
    $this->direccao = utilizador(Role::Direccao);
    $this->plano = fn (string $slug) => Plan::where('slug', $slug)->firstOrFail();
    $this->agente = fn (string $code) => Agent::with('currentVersion')->where('code', $code)->firstOrFail();
});

it('mostra os pacotes no site e leva a escolha para o registo', function () {
    $this->get('/')->assertOk()->assertSee('Profissional')->assertSee('129 900 Kz')->assertSee('Direcção estratégica');

    $this->get('/comecar/profissional')->assertRedirect('/app/register')->assertSessionHas('plano_escolhido', 'profissional');
    $this->get('/comecar/nao-existe')->assertNotFound();
});

it('uma pessoa cria a conta da empresa e fica administradora com o período experimental', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    Filament::setCurrentPanel('app');

    Livewire::test(RegisterCompany::class)
        ->fillForm(['name' => 'Padaria Kianda', 'sector' => 'Alimentação', 'offer' => 'Pão e bolos', 'main_goal' => 'vendas', 'plan_id' => ($this->plano)('experimental')->id])
        ->call('register')
        ->assertHasNoFormErrors();

    $empresa = Client::withoutGlobalScopes()->where('name', 'Padaria Kianda')->firstOrFail();
    expect($empresa->slug)->toBe('padaria-kianda')
        ->and($user->fresh()->roleIn($empresa->id))->toBe(CompanyRole::Administrador)
        ->and($empresa->subscription->status)->toBe(SubscriptionStatus::Experimental)
        ->and($empresa->subscription->isUsable())->toBeTrue();
});

it('um pacote pago fica à espera de pagamento até a Mark Seller confirmar', function () {
    $empresa = Client::factory()->create();
    $admin = pessoaDaEmpresa($empresa, CompanyRole::Administrador);
    $plano = ($this->plano)('profissional');
    app(SubscriptionService::class)->start($empresa, $plano);

    expect(fn () => app(CreateTask::class)->handle($admin, ['client_id' => $empresa->id, 'objective' => 'x']))
        ->toThrow(PlanLimitException::class, 'aguardar pagamento');

    $pagamento = app(SubscriptionService::class)->requestPayment($empresa, $plano, $admin, PaymentMethod::Transferencia, 'comprovativos/x.pdf');
    expect($pagamento->status)->toBe(PaymentStatus::Pendente)
        ->and($pagamento->reference)->toStartWith('MS-')
        ->and((float) $pagamento->amount)->toBe(129900.0);

    // A empresa não confirma o próprio pagamento.
    expect(fn () => app(SubscriptionService::class)->confirmPayment($pagamento, $admin))->toThrow(AuthorizationException::class);

    app(SubscriptionService::class)->confirmPayment($pagamento, $this->direccao);
    $sub = $empresa->fresh()->subscription;
    expect($sub->status)->toBe(SubscriptionStatus::Activa)
        ->and($sub->daysLeft())->toBeGreaterThanOrEqual(29);

    $t = app(CreateTask::class)->handle($admin, ['client_id' => $empresa->id, 'agent_id' => ($this->agente)('04.1')->id, 'objective' => 'Plano de marketing']);
    expect($t->client_id)->toBe($empresa->id);
});

it('renovar o mesmo pacote soma dias ao período actual', function () {
    $empresa = comPacote(Client::factory()->create(), 'essencial', 10);
    $fim = $empresa->subscription->current_period_end->copy();

    app(SubscriptionService::class)->activate($empresa, ($this->plano)('essencial'), 30);

    expect($empresa->fresh()->subscription->current_period_end->diffInDays($fim->addDays(30)))->toBeLessThan(1);
});

it('aplica o limite de pedidos por mês do pacote', function () {
    $empresa = Client::factory()->create();
    app(SubscriptionService::class)->start($empresa, ($this->plano)('experimental')); // 5 pedidos
    $membro = pessoaDaEmpresa($empresa);
    $agente = ($this->agente)('04.5');

    foreach (range(1, 5) as $i) {
        app(CreateTask::class)->handle($membro, ['client_id' => $empresa->id, 'agent_id' => $agente->id, 'objective' => "Pedido {$i}"]);
    }

    expect(fn () => app(CreateTask::class)->handle($membro, ['client_id' => $empresa->id, 'agent_id' => $agente->id, 'objective' => 'Sexto']))
        ->toThrow(PlanLimitException::class, 'limite de 5 pedidos');

    // A equipa Mark Seller não está sujeita ao pacote.
    app(CreateTask::class)->handle($this->direccao, ['client_id' => $empresa->id, 'agent_id' => $agente->id, 'objective' => 'Interno']);
});

it('só deixa usar os agentes incluídos no pacote', function () {
    $empresa = comPacote(Client::factory()->create(), 'essencial');
    $membro = pessoaDaEmpresa($empresa);

    expect(fn () => app(CreateTask::class)->handle($membro, ['client_id' => $empresa->id, 'agent_id' => ($this->agente)('01.1')->id, 'objective' => 'x']))
        ->toThrow(PlanLimitException::class, 'Agência');

    comPacote($empresa, 'agencia');
    app(CreateTask::class)->handle($membro, ['client_id' => $empresa->fresh()->id, 'agent_id' => ($this->agente)('01.1')->id, 'objective' => 'x']);
    expect(Task::withoutGlobalScopes()->where('client_id', $empresa->id)->count())->toBeGreaterThan(0);
});

it('o pacote expirado bloqueia novos pedidos', function () {
    $empresa = comPacote(Client::factory()->create(), 'essencial', 1);
    $this->travel(2)->days();
    expect(app(SubscriptionService::class)->expireOverdue())->toBe(1);

    expect(fn () => app(CreateTask::class)->handle(pessoaDaEmpresa($empresa), ['client_id' => $empresa->id, 'agent_id' => ($this->agente)('04.5')->id, 'objective' => 'x']))
        ->toThrow(PlanLimitException::class, 'terminou');
});

it('cada empresa só vê o seu portal e os seus pedidos', function () {
    $a = comPacote(Client::factory()->create(['name' => 'Empresa A']));
    $b = comPacote(Client::factory()->create(['name' => 'Empresa B']));
    $adminA = pessoaDaEmpresa($a, CompanyRole::Administrador);
    app(CreateTask::class)->handle($this->direccao, ['client_id' => $b->id, 'objective' => 'Segredo da B']);
    $tA = app(CreateTask::class)->handle($adminA, ['client_id' => $a->id, 'agent_id' => ($this->agente)('04.5')->id, 'objective' => 'Pedido da A']);
    $tB = Task::withoutGlobalScopes()->where('client_id', $b->id)->first();

    $this->actingAs($adminA);

    foreach (["/app/{$a->slug}", "/app/{$a->slug}/pedidos", "/app/{$a->slug}/pedidos/create", "/app/{$a->slug}/pedidos/{$tA->id}",
        "/app/{$a->slug}/equipa", "/app/{$a->slug}/assinatura", "/app/{$a->slug}/profile"] as $url) {
        $this->get($url)->assertOk();
    }
    $this->get("/app/{$a->slug}/pedidos")->assertSee('Pedido da A')->assertDontSee('Segredo da B');
    $this->get("/app/{$b->slug}")->assertNotFound();
    $this->get("/app/{$a->slug}/pedidos/{$tB->id}")->assertNotFound();
    $this->get('/admin')->assertForbidden();
});

it('um membro faz pedidos mas não gere a equipa nem a assinatura', function () {
    $a = comPacote(Client::factory()->create());
    $this->actingAs(pessoaDaEmpresa($a));

    $this->get("/app/{$a->slug}/pedidos/create")->assertOk();
    $this->get("/app/{$a->slug}/equipa")->assertForbidden();
    $this->get("/app/{$a->slug}/assinatura")->assertForbidden();
});

it('respeita o número de pessoas do pacote', function () {
    $empresa = comPacote(Client::factory()->create(), 'essencial'); // 2 pessoas
    pessoaDaEmpresa($empresa, CompanyRole::Administrador);
    pessoaDaEmpresa($empresa);

    expect(fn () => app(App\Domain\Billing\Services\PlanGuard::class)->assertCanAddMember($empresa->fresh()))
        ->toThrow(PlanLimitException::class, 'permite 2 utilizadores');
});

it('a API devolve a mensagem do pacote e marca os agentes disponíveis', function () {
    $empresa = comPacote(Client::factory()->create(), 'essencial');
    $membro = pessoaDaEmpresa($empresa);
    $membro->update(['password' => 'segredo-forte-123']);

    $this->postJson('/api/login', ['email' => $membro->email, 'password' => 'segredo-forte-123'])
        ->assertOk()->assertJsonPath('utilizador.empresas.0.id', $empresa->id);

    Sanctum::actingAs($membro);
    $agentes = collect($this->getJson("/api/agentes?cliente_id={$empresa->id}")->assertOk()->json('agentes'))->keyBy('id');
    expect($agentes['01.1']['disponivel'])->toBeFalse()
        ->and($agentes['04.5']['disponivel'])->toBeTrue();

    $this->getJson('/api/clientes')->assertOk()->assertJsonPath('clientes.0.pacote', 'Essencial');

    $this->postJson('/api/pedidos', ['agente' => '01.1', 'pedido' => 'Plano', 'cliente_id' => $empresa->id])
        ->assertStatus(422)->assertJsonPath('limite_pacote', true);
});

it('a direcção abre as páginas de vendas no admin', function () {
    $empresa = Client::factory()->create();
    $admin = pessoaDaEmpresa($empresa, CompanyRole::Administrador);
    app(SubscriptionService::class)->requestPayment($empresa, ($this->plano)('essencial'), $admin, PaymentMethod::Deposito);

    $this->actingAs($this->direccao);
    $this->get('/admin')->assertOk()->assertSee('Pagamentos por confirmar');
    $this->get('/admin/plans')->assertOk()->assertSee('Profissional');
    $this->get('/admin/payments')->assertOk()->assertSee($empresa->name);
});
