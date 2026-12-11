<?php

use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentArea;
use App\Domain\Agents\Services\AgentSynchronizer;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->pasta = storage_path('framework/testing/agents-'.uniqid());
    File::copyDirectory(config('agents.path'), $this->pasta);
    $this->sync = app(AgentSynchronizer::class);
});

afterEach(function () {
    File::deleteDirectory($this->pasta);
});

it('importa as 12 áreas e os 51 agentes, com os 10 prioritários', function () {
    $r = $this->sync->sync($this->pasta);

    expect($r['created'])->toHaveCount(51)
        ->and(AgentArea::count())->toBe(12)
        ->and(Agent::where('priority', true)->count())->toBe(10)
        ->and(Agent::where('phase', 1)->count())->toBe(10);
});

it('não cria versões novas se nada mudou', function () {
    $this->sync->sync($this->pasta);
    $r = $this->sync->sync($this->pasta);

    expect($r['unchanged'])->toBe(51)->and($r['updated'])->toBe([]);
});

it('cria uma versão nova quando a ficha muda, e mantém a antiga', function () {
    $this->sync->sync($this->pasta);

    $ficheiro = $this->pasta.'/04.5-copywriting.yaml';
    File::put($ficheiro, str_replace(
        "mission: 'Escrever mensagens claras",
        "mission: 'Escrever mensagens MUITO claras",
        File::get($ficheiro),
    ));

    $r = $this->sync->sync($this->pasta);
    $agente = Agent::where('code', '04.5')->first();

    expect($r['updated'])->toBe(['04.5'])
        ->and($agente->versions()->count())->toBe(2)
        ->and($agente->currentVersion->version)->toBe(2)
        ->and($agente->currentVersion->definition['mission'])->toContain('MUITO');
});

it('recusa fichas com ferramentas fora da lista permitida', function () {
    $ficheiro = $this->pasta.'/04.5-copywriting.yaml';
    File::put($ficheiro, preg_replace('/^tools: \[\]$/m', "tools: [enviar_email]", File::get($ficheiro)));

    $this->sync->sync($this->pasta);
})->throws(RuntimeException::class, 'ferramentas desconhecidas');

it('desactiva agentes cuja ficha foi removida', function () {
    $this->sync->sync($this->pasta);
    File::delete($this->pasta.'/10.3-gestao-de-desempenho.yaml');

    $r = $this->sync->sync($this->pasta);

    expect($r['deactivated'])->toBe(['10.3'])
        ->and(Agent::where('code', '10.3')->value('active'))->toBeFalse();
});

it('o comando agents:sync funciona', function () {
    $this->artisan('agents:sync')->assertSuccessful();
    expect(Agent::count())->toBe(51);
});
