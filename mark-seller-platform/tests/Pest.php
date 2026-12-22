<?php

use App\Domain\Agents\Services\AgentSynchronizer;
use App\Domain\Billing\Models\Plan;
use App\Domain\Billing\Services\SubscriptionService;
use App\Domain\Clients\CompanyRole;
use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Role;
use App\Infrastructure\Llm\LlmClient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\Support\FakeLlm;

pest()->extend(Tests\TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/** Papéis + as 51 fichas reais (agents/*.yaml) + LLM falso. */
function prepararPlataforma(): FakeLlm
{
    foreach (Role::cases() as $role) {
        SpatieRole::findOrCreate($role->value, 'web');
    }

    app(AgentSynchronizer::class)->sync(config('agents.path'));
    (new Database\Seeders\PlansSeeder)->run();

    $fake = new FakeLlm;
    app()->instance(LlmClient::class, $fake);

    return $fake;
}

function utilizador(Role $role, Client ...$clientes): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);
    if ($clientes) {
        $user->clients()->attach(array_map(fn (Client $c) => $c->id, $clientes));
    }

    return $user->fresh();
}

/** Dá à empresa um pacote activo (por omissão o Agência, sem limites de agentes). */
function comPacote(Client $empresa, string $plano = 'agencia', int $dias = 30): Client
{
    app(SubscriptionService::class)->activate($empresa, Plan::where('slug', $plano)->firstOrFail(), $dias);

    return $empresa->fresh();
}

/** Pessoa de uma empresa cliente (sem papel de equipa Mark Seller). */
function pessoaDaEmpresa(Client $empresa, CompanyRole $papel = CompanyRole::Membro): User
{
    $user = User::factory()->create();
    $user->clients()->attach($empresa->id, ['role' => $papel->value]);

    return $user->fresh();
}
