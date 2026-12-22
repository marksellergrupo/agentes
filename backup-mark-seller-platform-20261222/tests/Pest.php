<?php

use App\Domain\Agents\Services\AgentSynchronizer;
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
