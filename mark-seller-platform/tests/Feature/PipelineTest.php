<?php

use App\Domain\Approvals\Actions\DecideDeliverable;
use App\Domain\Approvals\ApprovalDecision;
use App\Domain\Billing\Models\Plan;
use App\Domain\Billing\Services\PlanGuard;
use App\Domain\Billing\Services\SubscriptionService;
use App\Domain\Clients\CompanyRole;
use App\Domain\Clients\Models\Client;
use App\Domain\Pipelines\Enums\PipelineStatus;
use App\Domain\Pipelines\Enums\StepStatus;
use App\Domain\Pipelines\Models\ClientBrief;
use App\Domain\Pipelines\Models\PipelineRun;
use App\Domain\Pipelines\PipelineRunner;
use App\Domain\Tasks\Actions\CreateTask;
use App\Domain\Tasks\Actions\RetryTask;
use App\Domain\Tasks\Enums\DeliverableStatus;
use App\Domain\Tasks\Enums\TaskStatus;
use App\Domain\Tasks\Models\Task;
use App\Filament\App\Pages\Tenancy\RegisterCompany;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;
use Tests\Support\FakeLlm;

beforeEach(function () {
    $this->llm = prepararPlataforma();
    config(['pipelines.auto_onboarding' => true]);

    // Guião dos agentes do onboarding. Cada um confirma que recebeu o trabalho de que depende.
    $viu = fn (array $messages, string ...$textos) => collect($textos)
        ->every(fn ($t) => str_contains(json_encode($messages, JSON_UNESCAPED_UNICODE), $t));

    $this->llm->script('01.3', FakeLlm::text('Nicho: electrodomésticos para famílias. Concorrente: Casa Mwangole (fonte: casamwangole.ao).'));
    $this->llm->script('05.2', FakeLlm::text('Persona: Mãe Luandense, 30-45 anos, compra no Instagram.'));
    $this->llm->script('04.2', fn (array $m) => FakeLlm::text($viu($m, 'Casa Mwangole', 'Mãe Luandense')
        ? 'Proposta de valor: entrega em 24 horas em Luanda.' : 'POSICIONAMENTO SEM CONTEXTO'));
    $this->llm->script('01.2', fn (array $m) => FakeLlm::text($viu($m, 'Casa Mwangole', 'Mãe Luandense', 'entrega em 24 horas')
        ? "## Dossiê\nNicho: electrodomésticos. Persona: Mãe Luandense. Proposta: entrega em 24 horas.\n\n```json\n{\"nicho\": \"Electrodomésticos\", \"personas\": [\"Mãe Luandense\"]}\n```"
        : 'DOSSIÊ SEM CONTEXTO'));
    $this->llm->script('04.3', fn (array $m) => FakeLlm::text($viu($m, 'Dossiê do cliente (v1', 'entrega em 24 horas')
        ? 'Plano 30 dias: campanha "Cozinha Nova" para a Mãe Luandense.' : 'PLANO SEM DOSSIÊ'));
    $this->llm->script('05.1', fn (array $m) => FakeLlm::text($viu($m, 'Cozinha Nova', '150.000 Kz')
        ? 'Plano de mídia: Meta Ads, 150.000 Kz/mês, campanhas criadas pausadas.' : 'MÍDIA SEM PLANO'));
});

function empresaComBriefing(array $extra = []): Client
{
    return Client::factory()->create($extra + [
        'name' => 'Electro Kianda',
        'sector' => 'Comércio de electrodomésticos',
        'location' => 'Luanda',
        'offer' => 'Frigoríficos, fogões e máquinas de lavar, com entrega ao domicílio.',
        'main_goal' => 'vendas',
        'monthly_ad_budget' => 150000,
    ]);
}

function onboardingDe(Client $c): ?PipelineRun
{
    return PipelineRun::withoutGlobalScopes()->where('client_id', $c->id)->with('steps')->latest('id')->first();
}

it('quando o pacote fica activo, a agência faz o diagnóstico e a estratégia sozinha, pela ordem das dependências', function () {
    $empresa = comPacote(empresaComBriefing(), 'essencial');

    $run = onboardingDe($empresa);
    expect($run)->not->toBeNull()
        ->and($run->status)->toBe(PipelineStatus::Concluido)
        ->and($run->steps->pluck('status')->unique()->all())->toBe([StepStatus::Concluido]);

    // Mercado e público primeiro (sem dependências), depois posicionamento, dossiê, plano e mídia.
    expect($this->llm->agentsCalled())->toBe(['01.3', '05.2', '04.2', '01.2', '04.3', '05.1']);

    // Ninguém recebeu trabalho sem o contexto de que depende.
    expect(collect($run->steps)->pluck('output')->implode("\n"))->not->toContain('SEM CONTEXTO')->not->toContain('SEM DOSSIÊ')->not->toContain('SEM PLANO');

    // O primeiro agente partiu do briefing da empresa.
    expect(json_encode($this->llm->calls[0]['messages'], JSON_UNESCAPED_UNICODE))
        ->toContain('Frigoríficos, fogões e máquinas de lavar')->toContain('Vender mais');

    // Os passos não delegam, nem os directores de área (custo previsível).
    $direccaoTrafego = collect($this->llm->calls)->firstWhere('agent', '05.1');
    expect(collect($direccaoTrafego['tools'])->pluck('name')->all())->not->toContain('delegar_tarefa');

    // O dossiê ficou guardado, com os campos estruturados e sem o bloco técnico.
    $dossie = ClientBrief::withoutGlobalScopes()->where('client_id', $empresa->id)->sole();
    expect($dossie->version)->toBe(1)
        ->and($dossie->data['nicho'])->toBe('Electrodomésticos')
        ->and($dossie->content)->toContain('Mãe Luandense')->not->toContain('```json');

    // As entregas seguiram sozinhas (modo automático): sem aprovação humana pendente.
    $tarefas = Task::withoutGlobalScopes()->whereNotNull('pipeline_step_id')->with('latestDeliverable')->get();
    expect($tarefas)->toHaveCount(6)
        ->and($tarefas->pluck('status')->unique()->all())->toBe([TaskStatus::Concluida])
        ->and($tarefas->pluck('latestDeliverable.status')->unique()->all())->toBe([DeliverableStatus::Automatico]);

    // Não gasta os pedidos do pacote, mas o custo conta.
    $guard = app(PlanGuard::class);
    expect($guard->requestsThisMonth($empresa))->toBe(0)
        ->and($guard->costThisMonth($empresa))->toBeGreaterThan(0.0)
        ->and($run->costUsd())->toBeGreaterThan(0.0);
});

it('depois do diagnóstico, todos os pedidos levam o dossiê do cliente', function () {
    $empresa = comPacote(empresaComBriefing());
    $membro = pessoaDaEmpresa($empresa);
    $this->llm->calls = [];

    app(CreateTask::class)->handle($membro, [
        'client_id' => $empresa->id,
        'agent_id' => App\Domain\Agents\Models\Agent::where('code', '04.5')->value('id'),
        'objective' => 'Legenda para o Instagram.',
    ]);

    expect(json_encode($this->llm->calls[0]['messages'], JSON_UNESCAPED_UNICODE))
        ->toContain('Dossiê do cliente (v1')->toContain('entrega em 24 horas');
});

it('no modo supervisionado pára nos pontos de controlo até a empresa aprovar', function () {
    $empresa = comPacote(empresaComBriefing(['autonomy' => 'supervisionado']), 'essencial');
    $admin = pessoaDaEmpresa($empresa, CompanyRole::Administrador);
    $membro = pessoaDaEmpresa($empresa);

    $run = onboardingDe($empresa);
    expect($run->status)->toBe(PipelineStatus::AguardaAprovacao)
        ->and($this->llm->agentsCalled())->toBe(['01.3', '05.2', '04.2', '01.2'])
        ->and($run->steps->firstWhere('key', 'dossie')->status)->toBe(StepStatus::AguardaAprovacao);

    $tarefaDossie = $run->steps->firstWhere('key', 'dossie')->task;
    expect($tarefaDossie->status)->toBe(TaskStatus::AguardaAprovacao);

    // Um membro não aprova.
    expect(fn () => app(DecideDeliverable::class)->handle($membro, $tarefaDossie, ApprovalDecision::Aprovado))
        ->toThrow(AuthorizationException::class);

    app(DecideDeliverable::class)->handle($admin, $tarefaDossie, ApprovalDecision::Aprovado);

    // Segue até ao plano de mídia, o segundo ponto de controlo.
    $run = onboardingDe($empresa);
    expect($this->llm->agentsCalled())->toBe(['01.3', '05.2', '04.2', '01.2', '04.3', '05.1'])
        ->and($run->status)->toBe(PipelineStatus::AguardaAprovacao)
        ->and(ClientBrief::withoutGlobalScopes()->where('client_id', $empresa->id)->count())->toBe(1);

    app(DecideDeliverable::class)->handle($admin, $run->steps->firstWhere('key', 'plano_midia')->task, ApprovalDecision::Aprovado);

    expect(onboardingDe($empresa)->status)->toBe(PipelineStatus::Concluido);
});

it('pedir alterações num ponto de controlo refaz só esse passo, com o comentário', function () {
    $empresa = comPacote(empresaComBriefing(['autonomy' => 'supervisionado']));
    $admin = pessoaDaEmpresa($empresa, CompanyRole::Administrador);
    $this->llm->script('01.2', FakeLlm::text("Dossiê revisto com foco em Talatona.\n\n```json\n{\"nicho\": \"Electrodomésticos premium\"}\n```"));
    $this->llm->calls = [];

    $tarefa = onboardingDe($empresa)->steps->firstWhere('key', 'dossie')->task;
    app(DecideDeliverable::class)->handle($admin, $tarefa, ApprovalDecision::Alteracoes, 'O nosso público é de Talatona.');

    expect($this->llm->agentsCalled())->toBe(['01.2'])
        ->and(json_encode($this->llm->calls[0]['messages'], JSON_UNESCAPED_UNICODE))->toContain('O nosso público é de Talatona.')
        ->and(onboardingDe($empresa)->status)->toBe(PipelineStatus::AguardaAprovacao);

    app(DecideDeliverable::class)->handle($admin, $tarefa->refresh(), ApprovalDecision::Aprovado);

    expect(ClientBrief::withoutGlobalScopes()->where('client_id', $empresa->id)->sole()->data['nicho'])->toBe('Electrodomésticos premium');
});

it('se um passo falha o pipeline pára, e repetir retoma de onde parou', function () {
    $this->llm->replace('05.2',
        fn () => throw new RuntimeException('Erro do modelo (529): sobrecarregado'),
        FakeLlm::text('Persona: Mãe Luandense, 30-45 anos, compra no Instagram.'),
    );
    $empresa = comPacote(empresaComBriefing());
    $admin = pessoaDaEmpresa($empresa, CompanyRole::Administrador);

    $run = onboardingDe($empresa);
    expect($run->status)->toBe(PipelineStatus::Parado)
        ->and($run->error)->toContain('Público-alvo e personas')->toContain('sobrecarregado')
        ->and($run->steps->firstWhere('key', 'publico')->status)->toBe(StepStatus::Falhou)
        ->and($this->llm->agentsCalled())->toBe(['01.3', '05.2']);

    $this->llm->calls = [];
    app(RetryTask::class)->handle($admin, $run->steps->firstWhere('key', 'publico')->task);

    // O mercado não volta a correr: só o passo que falhou e os seguintes.
    expect($this->llm->agentsCalled())->toBe(['05.2', '04.2', '01.2', '04.3', '05.1'])
        ->and(onboardingDe($empresa)->status)->toBe(PipelineStatus::Concluido);
});

it('pára ao atingir o tecto de custo do pipeline', function () {
    config(['pipelines.max_cost_usd' => 0.000001]);
    $empresa = comPacote(empresaComBriefing());

    $run = onboardingDe($empresa);
    expect($run->status)->toBe(PipelineStatus::Parado)
        ->and($run->error)->toContain('tecto de custo')
        ->and($this->llm->agentsCalled())->toBe(['01.3', '05.2']);
});

it('só começa com o pacote activo, e só uma vez', function () {
    $empresa = empresaComBriefing();
    app(SubscriptionService::class)->start($empresa, Plan::where('slug', 'essencial')->firstOrFail()); // pago: aguarda pagamento

    expect(app(PipelineRunner::class)->startOnboarding($empresa->fresh()))->toBeNull()
        ->and(onboardingDe($empresa))->toBeNull();

    comPacote($empresa, 'essencial');
    expect(onboardingDe($empresa))->not->toBeNull();

    // Renovar o pacote não refaz o diagnóstico.
    comPacote($empresa, 'essencial');
    expect(app(PipelineRunner::class)->startOnboarding($empresa->fresh()))->toBeNull()
        ->and(PipelineRun::withoutGlobalScopes()->where('client_id', $empresa->id)->count())->toBe(1);

    // Refazer à mão é possível, sem passos em curso; cria uma nova versão do dossiê.
    app(PipelineRunner::class)->start($empresa->fresh(), PipelineRunner::ONBOARDING);
    expect(ClientBrief::withoutGlobalScopes()->where('client_id', $empresa->id)->max('version'))->toBe(2);
});

it('ao criar a empresa no portal, a agência começa logo a trabalhar', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    Filament::setCurrentPanel('app');

    Livewire::test(RegisterCompany::class)
        ->fillForm([
            'name' => 'Padaria Kianda',
            'sector' => 'Alimentação',
            'offer' => 'Pão, bolos e salgados por encomenda.',
            'main_goal' => 'vendas',
            'autonomy' => 'automatico',
            'plan_id' => Plan::where('slug', 'experimental')->value('id'),
        ])
        ->call('register')
        ->assertHasNoFormErrors();

    $empresa = Client::withoutGlobalScopes()->where('name', 'Padaria Kianda')->firstOrFail();
    expect($empresa->offer)->toBe('Pão, bolos e salgados por encomenda.')
        ->and(onboardingDe($empresa)?->status)->toBe(PipelineStatus::Concluido)
        ->and(onboardingDe($empresa)->triggered_by)->toBe($user->id);

    // O registo exige o que os agentes precisam para o diagnóstico.
    Livewire::test(RegisterCompany::class)
        ->fillForm(['name' => 'Sem briefing', 'plan_id' => Plan::where('slug', 'experimental')->value('id')])
        ->call('register')
        ->assertHasFormErrors(['offer' => 'required', 'main_goal' => 'required']);
});

it('o portal mostra o progresso e o dossiê; só o administrador refaz o diagnóstico', function () {
    $empresa = comPacote(empresaComBriefing());
    $admin = pessoaDaEmpresa($empresa, CompanyRole::Administrador);
    $membro = pessoaDaEmpresa($empresa);
    $outra = comPacote(Client::factory()->create(['name' => 'Outra Lda']));

    $this->actingAs($membro)->get("/app/{$empresa->slug}/agencia")->assertOk()
        ->assertSee('Pesquisa de mercado e nicho')->assertSee('Plano de mídia paga')
        ->assertSee('Dossiê da sua empresa')->assertSee('Mãe Luandense')
        ->assertDontSee('Refazer diagnóstico');

    $this->actingAs($admin)->get("/app/{$empresa->slug}/agencia")->assertOk()->assertSee('Refazer diagnóstico');

    // Isolamento: não vê o portal de outra empresa.
    $this->actingAs($membro)->get("/app/{$outra->slug}/agencia")->assertNotFound();
});
