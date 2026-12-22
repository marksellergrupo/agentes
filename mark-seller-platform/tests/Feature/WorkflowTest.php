<?php

use App\Domain\Clients\CompanyRole;
use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Role;
use App\Domain\Tasks\Actions\CreateTask;
use App\Domain\Tasks\Enums\TaskStatus;
use App\Domain\Tasks\Models\Task;
use App\Domain\Approvals\Actions\DecideDeliverable;
use App\Domain\Approvals\ApprovalDecision;
use App\Domain\Workflows\Enums\SocialPostStatus;
use App\Domain\Workflows\SocialPublisher;
use App\Infrastructure\Images\ImageGenerator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Support\FakeImageGenerator;
use Tests\Support\FakeLlm;

beforeEach(function () {
    $this->llm = prepararPlataforma();
    $this->imagens = new FakeImageGenerator;
    app()->instance(ImageGenerator::class, $this->imagens);
    Storage::fake('local');

    $this->empresa = comPacote(Client::factory()->create(['name' => 'Loja Kianda']), 'essencial');
    $this->admin = pessoaDaEmpresa($this->empresa, CompanyRole::Administrador);
    $this->membro = pessoaDaEmpresa($this->empresa);

    // Guião dos três agentes do fluxo "Post para redes sociais".
    $this->llm->script('06.2', FakeLlm::text("Conceito: frigorífico com laço de Natal, fundo vermelho.\n\n```imagem\nA modern fridge with a red Christmas bow, warm light, text \"Natal Kianda\" at the top\n```"));
    $this->llm->script('04.5', fn (array $messages) => FakeLlm::text(
        str_contains(json_encode($messages, JSON_UNESCAPED_UNICODE), 'frigorífico com laço de Natal')
            ? 'Este Natal, a sua cozinha merece um presente. Frigoríficos com entrega grátis em Luanda!'
            : 'LEGENDA SEM CONTEXTO'
    ));
    $this->llm->script('07.1', FakeLlm::text("Boa legenda, curta e com chamada para a acção.\n\n```json\n{\"legenda\": \"Este Natal, a sua cozinha merece um presente 🎁 Frigoríficos com entrega grátis em Luanda!\", \"hashtags\": [\"#Natal\", \"Luanda\", \"Angola\"], \"redes\": [\"Instagram\", \"facebook\"], \"horario\": \"quinta-feira às 19h00\"}\n```"));
});

function pedirPost($test): Task
{
    return app(CreateTask::class)->handle($test->membro, [
        'client_id' => $test->empresa->id,
        'workflow' => 'post_redes_sociais',
        'objective' => 'Post de Natal para vender mais frigoríficos.',
    ])->refresh();
}

it('os agentes trabalham em sequência e cada um recebe o trabalho do anterior', function () {
    $task = pedirPost($this);

    expect($task->status)->toBe(TaskStatus::AguardaAprovacao)
        ->and($task->workflow)->toBe('post_redes_sociais')
        ->and($task->agent->code)->toBe('07.1')
        ->and($task->title)->toStartWith('Post para redes sociais:');

    // Os três passos, pela ordem certa, sem delegações extra.
    expect($task->descendants()->with('agent')->get()->map(fn ($t) => $t->agent->code)->all())->toBe(['06.2', '04.5', '07.1']);
    expect(collect($this->llm->calls)->pluck('agent')->all())->toBe(['06.2', '04.5', '07.1']);

    // O Copy viu a arte; o Gestor de Redes viu a arte e a legenda.
    $redes = json_encode(collect($this->llm->calls)->firstWhere('agent', '07.1')['messages'], JSON_UNESCAPED_UNICODE);
    expect($redes)->toContain('frigorífico com laço de Natal')->toContain('Frigoríficos com entrega grátis')
        ->and(collect($this->llm->calls)->firstWhere('agent', '07.1')['tools'])->toBe([]);

    // A arte real foi gerada a partir do bloco ```imagem.
    expect($this->imagens->pedidos)->toHaveCount(1)
        ->and($this->imagens->pedidos[0]['prompt'])->toStartWith('A modern fridge')
        ->and($this->imagens->pedidos[0]['formato'])->toBe('4:5');
    $arte = $task->latestAsset;
    expect($arte)->not->toBeNull();
    Storage::disk('local')->assertExists($arte->path);

    // O post ficou pronto: legenda, hashtags e redes.
    $post = $task->socialPost;
    expect($post->status)->toBe(SocialPostStatus::Rascunho)
        ->and($post->asset_id)->toBe($arte->id)
        ->and($post->platforms)->toBe(['instagram', 'facebook'])
        ->and($post->fullText())->toContain('Frigoríficos com entrega grátis')->toContain('#Natal #Luanda #Angola')
        ->and($task->latestDeliverable->content)->toContain('Post pronto a publicar')->not->toContain('```imagem');

    // Custo inclui a imagem.
    expect((float) $task->cost_usd)->toBeGreaterThanOrEqual(0.04);
});

it('os fluxos funcionam em todos os pacotes, mas contam para o limite de pedidos', function () {
    $empresa = Client::factory()->create();
    app(App\Domain\Billing\Services\SubscriptionService::class)->start($empresa, App\Domain\Billing\Models\Plan::where('slug', 'experimental')->first());
    $membro = pessoaDaEmpresa($empresa);

    $t = app(CreateTask::class)->handle($membro, ['client_id' => $empresa->id, 'workflow' => 'post_redes_sociais', 'objective' => 'x']);
    expect($t->refresh()->status)->toBe(TaskStatus::AguardaAprovacao);

    expect(fn () => app(CreateTask::class)->handle($membro, ['client_id' => $empresa->id, 'workflow' => 'nao_existe', 'objective' => 'x']))
        ->toThrow(InvalidArgumentException::class);
});

it('sem chave de imagens o fluxo continua e explica porque não há arte', function () {
    app()->instance(ImageGenerator::class, new FakeImageGenerator(disponivel: false));

    $task = pedirPost($this);

    expect($task->status)->toBe(TaskStatus::AguardaAprovacao)
        ->and($task->latestAsset)->toBeNull()
        ->and($task->socialPost)->not->toBeNull()
        ->and($task->latestDeliverable->content)->toContain('falta configurar a GEMINI_API_KEY');
});

it('pedir alterações volta a correr o fluxo com o comentário em cada passo', function () {
    $task = pedirPost($this);
    $this->llm->calls = [];

    app(DecideDeliverable::class)->handle($this->admin, $task, ApprovalDecision::Alteracoes, 'Fundo azul em vez de vermelho.');

    expect(collect($this->llm->calls)->pluck('agent')->all())->toBe(['06.2', '04.5', '07.1'])
        ->and(json_encode($this->llm->calls[0]['messages'], JSON_UNESCAPED_UNICODE))->toContain('Fundo azul em vez de vermelho.')
        ->and($task->refresh()->latestAsset->version)->toBe(2);
});

it('depois de aprovado, publica nas contas ligadas através do Zernio', function () {
    config(['services.zernio.key' => 'zk-teste']);
    $this->empresa->forceFill(['zernio_profile_id' => 'prof_1'])->save();
    Http::fake([
        'zernio.com/api/v1/accounts*' => Http::response(['accounts' => [
            ['_id' => 'acc_ig', 'platform' => 'instagram', 'username' => 'lojakianda'],
            ['_id' => 'acc_fb', 'platform' => 'facebook', 'displayName' => 'Loja Kianda'],
        ]]),
        'zernio.com/api/v1/media/presign' => Http::response(['uploadUrl' => 'https://upload.test/arte.png?sig=1', 'publicUrl' => 'https://media.zernio.com/temp/arte.png']),
        'upload.test/*' => Http::response('', 200),
        'zernio.com/api/v1/posts' => Http::response(['post' => ['_id' => 'post_99', 'status' => 'published']], 201),
    ]);

    $task = pedirPost($this);
    $publisher = app(SocialPublisher::class);

    // Antes de aprovar não se publica.
    expect(fn () => $publisher->publish($task->socialPost, $this->admin, ['acc_ig']))->toThrow(RuntimeException::class, 'Aprove');

    app(DecideDeliverable::class)->handle($this->admin, $task, ApprovalDecision::Aprovado);

    // Um membro faz pedidos mas não publica.
    expect(fn () => $publisher->publish($task->refresh()->socialPost, $this->membro, ['acc_ig']))->toThrow(AuthorizationException::class);

    expect($publisher->accountOptions($this->empresa))->toBe(['acc_ig' => 'Instagram · @lojakianda', 'acc_fb' => 'Facebook · Loja Kianda']);

    $post = $publisher->publish($task->socialPost, $this->admin, ['acc_ig', 'acc_fb']);

    expect($post->status)->toBe(SocialPostStatus::Publicado)
        ->and($post->zernio_post_id)->toBe('post_99')
        ->and($post->published_by)->toBe($this->admin->id);

    Http::assertSent(fn (Request $r) => $r->url() === 'https://upload.test/arte.png?sig=1' && $r->method() === 'PUT');
    Http::assertSent(function (Request $r) {
        if (! str_ends_with($r->url(), '/api/v1/posts')) {
            return false;
        }

        return $r->hasHeader('Authorization', 'Bearer zk-teste')
            && $r['publishNow'] === true
            && $r['mediaItems'][0]['url'] === 'https://media.zernio.com/temp/arte.png'
            && $r['platforms'] === [['platform' => 'instagram', 'accountId' => 'acc_ig'], ['platform' => 'facebook', 'accountId' => 'acc_fb']]
            && str_contains($r['content'], '#Natal');
    });

    // Não se publica duas vezes.

    expect(fn () => $publisher->publish($post, $this->admin, ['acc_ig']))->toThrow(RuntimeException::class, 'já foi publicado');
});

it('agenda o post para mais tarde', function () {
    config(['services.zernio.key' => 'zk-teste']);
    $this->empresa->forceFill(['zernio_profile_id' => 'prof_1'])->save();
    Http::fake([
        'zernio.com/api/v1/accounts*' => Http::response(['accounts' => [['_id' => 'acc_ig', 'platform' => 'instagram', 'username' => 'lojakianda']]]),
        'zernio.com/api/v1/media/presign' => Http::response(['uploadUrl' => 'https://upload.test/a', 'publicUrl' => 'https://media.zernio.com/a.png']),
        'upload.test/*' => Http::response('', 200),
        'zernio.com/api/v1/posts' => Http::response(['post' => ['_id' => 'post_7']], 201),
    ]);
    $task = pedirPost($this);
    app(DecideDeliverable::class)->handle($this->admin, $task, ApprovalDecision::Aprovado);

    expect(fn () => app(SocialPublisher::class)->publish($task->refresh()->socialPost, $this->admin, ['acc_ig'], null, 'Entrega grátis [A CONFIRMAR zonas]'))
        ->toThrow(RuntimeException::class, 'A CONFIRMAR');

    $quando = now()->addDays(2)->setTime(19, 0);
    $post = app(SocialPublisher::class)->publish($task->refresh()->socialPost, $this->admin, ['acc_ig'], $quando, 'Texto revisto pela empresa #Natal');

    expect($post->status)->toBe(SocialPostStatus::Agendado)->and($post->caption)->toBe('Texto revisto pela empresa #Natal');
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/posts') && $r['scheduledFor'] === $quando->format('Y-m-d\TH:i:s')
        && $r['timezone'] === 'Africa/Luanda' && ! isset($r['publishNow']));
});

it('mostra a arte e o post no portal e cria a ligação às redes', function () {
    config(['services.zernio.key' => 'zk-teste']);
    Http::fake([
        'zernio.com/api/v1/profiles?*' => Http::response(['profiles' => []]),
        'zernio.com/api/v1/profiles' => Http::response(['profile' => ['_id' => 'prof_novo']], 201),
        'zernio.com/api/v1/connect/instagram*' => Http::response(['authUrl' => 'https://www.instagram.com/oauth/authorize?x=1']),
        'zernio.com/api/v1/accounts*' => Http::response(['accounts' => []]),
    ]);
    $task = pedirPost($this);
    $this->actingAs($this->admin);

    $this->get("/app/{$this->empresa->slug}/pedidos/{$task->id}")->assertOk()
        ->assertSee('Arte do post')->assertSee('Aprovar e publicar')->assertSee('Passos do fluxo');
    $this->get("/app/{$this->empresa->slug}/pedidos/create")->assertOk()->assertSee('Fluxo: Post para redes sociais');
    $this->get("/app/{$this->empresa->slug}/redes-sociais")->assertOk()->assertSee('Ligar Instagram');

    // A arte abre só com o endereço assinado.
    $this->get($task->latestAsset->url())->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->get(route('artes.ver', $task->latestAsset))->assertForbidden();

    // Ligar o Instagram: cria o perfil da empresa no Zernio e devolve o endereço de autorização.
    $url = app(SocialPublisher::class)->connectUrl($this->empresa, 'instagram', url('/voltar'));
    expect($url)->toStartWith('https://www.instagram.com/oauth')
        ->and($this->empresa->fresh()->zernio_profile_id)->toBe('prof_novo');
    Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/profiles') && $r['externalId'] === "markseller-empresa-{$this->empresa->id}");

    // Um membro não gere as redes da empresa.
    $this->actingAs($this->membro)->get("/app/{$this->empresa->slug}/redes-sociais")->assertForbidden();
});

it('a API lista os fluxos, cria um pedido de fluxo e devolve a arte e o post', function () {
    Sanctum::actingAs($this->membro);

    $fluxos = collect($this->getJson('/api/agentes')->assertOk()->json('fluxos'));
    expect($fluxos->pluck('id')->all())->toContain('post_redes_sociais', 'anuncio_meta');

    $r = $this->postJson('/api/pedidos', ['fluxo' => 'post_redes_sociais', 'pedido' => 'Post de Natal', 'cliente_id' => $this->empresa->id])
        ->assertCreated()
        ->assertJsonPath('fluxo', 'post_redes_sociais')
        ->assertJsonPath('post.estado', 'rascunho')
        ->assertJsonPath('progresso.1.id', '06.2');
    expect($r->json('arte.url'))->toContain('/artes/')
        ->and($r->json('post.texto'))->toContain('#Natal');

    $this->postJson('/api/pedidos', ['pedido' => 'sem agente nem fluxo'])->assertUnprocessable();
});

it('a direcção também usa os fluxos no admin', function () {
    $direccao = utilizador(Role::Direccao);
    $t = app(CreateTask::class)->handle($direccao, ['client_id' => $this->empresa->id, 'workflow' => 'post_redes_sociais', 'objective' => 'Post']);

    $this->actingAs($direccao);
    Filament\Facades\Filament::setCurrentPanel('admin');
    $this->get('/admin/tasks/create')->assertOk()->assertSee('Tipo de pedido');
    $this->get("/admin/tasks/{$t->id}")->assertOk()->assertSee('Post pronto a publicar');
});

it('a Mark Seller liga as redes de uma empresa a partir do admin', function () {
    config(['services.zernio.key' => 'zk-teste']);
    Http::fake([
        'zernio.com/api/v1/profiles?*' => Http::response(['profiles' => []]),
        'zernio.com/api/v1/profiles' => Http::response(['profile' => ['_id' => 'prof_adm']], 201),
        'zernio.com/api/v1/accounts*' => Http::response(['accounts' => [['_id' => 'acc_fb', 'platform' => 'facebook', 'displayName' => 'Loja Kianda']]]),
        'zernio.com/api/v1/connect/facebook*' => Http::response(['authUrl' => 'https://www.facebook.com/dialog/oauth?x=1']),
    ]);
    $direccao = utilizador(Role::Direccao);
    $outraEmpresa = Client::factory()->create();
    $gestor = utilizador(Role::GestorConta, $outraEmpresa);
    Filament\Facades\Filament::setCurrentPanel('admin');

    $this->actingAs($direccao);
    $this->get("/admin/clients/{$this->empresa->id}")->assertOk()->assertSee('Redes sociais');
    $this->get("/admin/clients/{$this->empresa->id}/redes-sociais")->assertOk()->assertSee('Redes desta empresa')->assertSee('Ligar Instagram');

    Livewire\Livewire::test(App\Filament\Resources\Clients\Pages\ClientSocialAccounts::class, ['record' => $this->empresa->id])
        ->callAction('ligar', arguments: ['rede' => 'facebook'])
        ->assertRedirect('https://www.facebook.com/dialog/oauth?x=1');
    expect($this->empresa->fresh()->zernio_profile_id)->toBe('prof_adm');
    Http::assertSent(fn (Request $r) => str_contains($r->url(), '/connect/facebook') && str_contains(urldecode($r->url()), "/admin/clients/{$this->empresa->id}/redes-sociais"));

    $this->get("/admin/clients/{$this->empresa->id}/redes-sociais")->assertSee('Loja Kianda');

    // Um gestor de conta só abre as empresas que acompanha; uma pessoa da empresa não entra no admin.
    $this->actingAs($gestor)->get("/admin/clients/{$this->empresa->id}/redes-sociais")->assertNotFound();
    $this->actingAs($this->admin)->get("/admin/clients/{$this->empresa->id}/redes-sociais")->assertForbidden();
});

it('gera a arte depois, sem voltar a correr os agentes', function () {
    app()->instance(ImageGenerator::class, new FakeImageGenerator(disponivel: false));
    $task = pedirPost($this);
    expect($task->latestAsset)->toBeNull();
    $chamadas = count($this->llm->calls);

    app()->instance(ImageGenerator::class, $imagens = new FakeImageGenerator);
    $asset = app(App\Domain\Workflows\WorkflowRunner::class)->regenerateArt($task->refresh());

    expect(count($this->llm->calls))->toBe($chamadas)
        ->and($imagens->pedidos[0]['prompt'])->toStartWith('A modern fridge')
        ->and($task->refresh()->socialPost->asset_id)->toBe($asset->id)
        ->and((float) $task->cost_usd)->toBeGreaterThanOrEqual(0.04);

    $this->actingAs($this->admin)->get("/app/{$this->empresa->slug}/pedidos/{$task->id}")->assertSee('Gerar outra arte');
});

it('explica quando a conta Gemini está no plano gratuito', function () {
    Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['code' => 429, 'message' => 'Quota exceeded for metric: generate_content_free_tier_input_token_count, limit: 0']], 429)]);

    expect(fn () => (new App\Infrastructure\Images\GeminiImageGenerator('k', 'gemini-3.1-flash-image'))->generate('x'))
        ->toThrow(RuntimeException::class, 'ainda não está activa');
});
