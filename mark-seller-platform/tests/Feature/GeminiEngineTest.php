<?php

use App\Domain\Agents\Models\Agent;
use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Role;
use App\Domain\Tasks\Actions\CreateTask;
use App\Domain\Tasks\Enums\TaskStatus;
use App\Infrastructure\Llm\GeminiClient;
use App\Infrastructure\Llm\LlmClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/*
 * Motor 'gemini': a Gemini API é simulada com Http::fake. Verifica-se a tradução nos dois
 * sentidos (ferramentas, chamadas de função, uso de tokens) e um pedido completo com delegação.
 */

function respostaGemini(array $parts, string $finish = 'STOP', array $extra = []): array
{
    return [
        'candidates' => [['content' => ['role' => 'model', 'parts' => $parts], 'finishReason' => $finish] + $extra],
        'usageMetadata' => ['promptTokenCount' => 1000, 'candidatesTokenCount' => 200, 'thoughtsTokenCount' => 50, 'cachedContentTokenCount' => 300],
    ];
}

function chamadaDelegar(string $agente, string $assinatura = 'sig-123'): array
{
    return [
        'functionCall' => ['name' => 'delegar_tarefa', 'args' => [
            'agente_id' => $agente, 'objectivo' => 'Três anúncios', 'contexto' => 'Mark Decor, resina epóxi',
            'entrega' => 'Textos', 'prazo' => 'não definido',
        ]],
        'thoughtSignature' => $assinatura,
    ];
}

beforeEach(function () {
    prepararPlataforma();
    config(['agents.engine' => 'gemini']);
    app()->instance(LlmClient::class, new GeminiClient('chave-de-teste', 'gemini-2.5-flash'));
    $this->cliente = Client::factory()->create(['name' => 'Mark Decor']);
    $this->direccao = utilizador(Role::Direccao);
});

it('corre um pedido com delegação através da Gemini API', function () {
    $guioes = [
        '04.1' => [respostaGemini([['text' => 'Vou pedir ao copywriter.'], chamadaDelegar('04.5')]),
            respostaGemini([['text' => "## Plano\nAnúncios consolidados."]])],
        '04.5' => [respostaGemini([['text' => 'pensamento interno', 'thought' => true], ['text' => 'Anúncio A e B.']])],
    ];
    $pedidos = [];

    Http::fake(function (Request $request) use (&$guioes, &$pedidos) {
        preg_match('/^És o .+? \((\d{2}\.\d)\)/m', $request['systemInstruction']['parts'][0]['text'], $m);
        $pedidos[] = ['agente' => $m[1], 'corpo' => $request->data(), 'request' => $request];

        return Http::response(array_shift($guioes[$m[1]]));
    });

    $task = app(CreateTask::class)->handle($this->direccao, [
        'client_id' => $this->cliente->id,
        'agent_id' => Agent::where('code', '04.1')->value('id'),
        'objective' => 'Campanha para a Mark Decor',
    ]);
    $task->refresh();

    expect($task->status)->toBe(TaskStatus::AguardaAprovacao)
        ->and($task->latestDeliverable->content)->toContain('Anúncios consolidados')
        ->and(array_column($pedidos, 'agente'))->toBe(['04.1', '04.5', '04.1']);

    // Pedido: chave no cabeçalho, modelo Gemini (não o Claude da configuração), ferramenta traduzida.
    $primeiro = $pedidos[0];
    expect($primeiro['request']->hasHeader('x-goog-api-key', 'chave-de-teste'))->toBeTrue()
        ->and($primeiro['request']->url())->toContain('/models/'.config('agents.gemini_model').':generateContent');
    $funcao = $primeiro['corpo']['tools'][0]['functionDeclarations'][0];
    expect($funcao['name'])->toBe('delegar_tarefa')
        ->and($funcao['parameters'])->not->toHaveKey('additionalProperties')
        ->and($funcao['parameters']['properties']['agente_id']['enum'])->toContain('04.5');

    // Segunda volta do coordenador: a chamada volta com a assinatura e a entrega vem como functionResponse.
    $volta = $pedidos[2]['corpo']['contents'];
    $chamada = collect($volta[1]['parts'])->firstWhere('functionCall');
    $resposta = $volta[2]['parts'][0]['functionResponse'];
    expect($volta[1]['role'])->toBe('model')
        ->and($chamada['thoughtSignature'])->toBe('sig-123')
        ->and($resposta['name'])->toBe('delegar_tarefa')
        ->and($resposta['response']['resultado'])->toContain('Anúncio A e B.')
        ->and($resposta['response']['resultado'])->not->toContain('pensamento interno');

    // Execuções registadas com o motor e o modelo Gemini; tokens sem a parte em cache.
    $run = $task->runs()->first();
    expect($run->engine)->toBe('gemini')
        ->and($run->model)->toBe(config('agents.gemini_model'))
        ->and($run->input_tokens)->toBe(1400) // 2 voltas × (1000 − 300)
        ->and($run->output_tokens)->toBe(500)  // 2 voltas × (200 + 50)
        ->and((float) $task->cost_usd)->toBeGreaterThan(0);
});

it('usa a pesquisa Google para especialistas com web_search e junta as fontes', function () {
    Http::fake(fn () => Http::response(respostaGemini(
        [['text' => 'Encontrei três empresas.']],
        'STOP',
        ['groundingMetadata' => ['groundingChunks' => [['web' => ['uri' => 'https://exemplo.ao', 'title' => 'Exemplo']]]]],
    )));

    $task = app(CreateTask::class)->handle($this->direccao, [
        'client_id' => $this->cliente->id,
        'agent_id' => Agent::where('code', '02.2')->value('id'),
        'objective' => 'Prospecção de lojas gamer em Luanda',
    ]);

    Http::assertSent(fn (Request $r) => isset($r['tools'][0]['google_search']));
    expect($task->refresh()->latestDeliverable->content)
        ->toContain('Encontrei três empresas.')
        ->toContain('[Exemplo](https://exemplo.ao)');
});

it('marca o pedido como recusado quando o Gemini bloqueia por segurança', function () {
    Http::fake(fn () => Http::response(['candidates' => [['finishReason' => 'SAFETY']], 'usageMetadata' => []]));

    $task = app(CreateTask::class)->handle($this->direccao, [
        'client_id' => $this->cliente->id,
        'agent_id' => Agent::where('code', '04.5')->value('id'),
        'objective' => 'Texto qualquer',
    ]);

    expect($task->refresh()->latestDeliverable->content)->toContain('recusou')->toContain('safety');
});

it('mostra uma mensagem clara quando a chave do Gemini é inválida', function () {
    Http::fake(fn () => Http::response(['error' => ['message' => 'API key not valid']], 400));
    $llm = new GeminiClient('chave-errada', 'gemini-2.5-flash');

    expect(fn () => $llm->create('claude-sonnet-5-5', 'És o Agente (04.5)', [['role' => 'user', 'content' => 'olá']], [], 'medium'))
        ->toThrow(RuntimeException::class, 'Contacte o suporte');

    $semChave = new GeminiClient('', 'gemini-2.5-flash');
    expect(fn () => $semChave->create('gemini-2.5-flash', 's', [['role' => 'user', 'content' => 'olá']], [], 'low'))
        ->toThrow(RuntimeException::class, 'não está configurado');
});
