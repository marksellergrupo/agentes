<?php

namespace Database\Seeders;

use App\Domain\Agents\Services\AgentSynchronizer;
use App\Domain\Billing\Models\Plan;
use App\Domain\Billing\Services\SubscriptionService;
use App\Domain\Clients\ClientStatus;
use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role as SpatieRole;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Role::cases() as $role) {
            SpatieRole::findOrCreate($role->value, 'web');
        }

        // Pacotes vendidos às empresas.
        $this->call(PlansSeeder::class);

        // Fichas dos 51 agentes (agents/*.yaml).
        app(AgentSynchronizer::class)->sync(config('agents.path'));

        // Primeiro utilizador da direcção. Palavra-passe: ADMIN_PASSWORD no .env, ou gerada e mostrada aqui.
        $email = env('ADMIN_EMAIL', 'admin@markseller.local');
        if (! User::where('email', $email)->exists()) {
            $password = env('ADMIN_PASSWORD') ?: Str::password(16, symbols: false);
            $admin = User::create(['name' => 'Direcção Mark Seller', 'email' => $email, 'password' => $password]);
            $admin->assignRole(Role::Direccao->value);

            $this->command?->warn("Utilizador da direcção: {$email}");
            if (! env('ADMIN_PASSWORD')) {
                $this->command?->warn("Palavra-passe gerada: {$password}  (guarde-a; não volta a ser mostrada)");
            }
        }

        Client::firstOrCreate(['name' => 'Mark Decor'], [
            'sector' => 'Revestimentos e decoração (resina epóxi)',
            'location' => 'Luanda, Angola',
            'tone_of_voice' => 'Profissional, técnico e confiante; foco em durabilidade e acabamento.',
            'brand_assets' => '[A CONFIRMAR] logótipo, paleta e fotografias de obras.',
            'notes' => 'Cliente de exemplo para testes da plataforma.',
            'status' => ClientStatus::Activo,
        ]);

        // Empresas criadas antes dos pacotes (ex.: Mark Decor) ficam com o pacote Agência activo por um ano.
        $agencia = Plan::where('slug', 'agencia')->first();
        foreach (Client::withoutGlobalScopes()->doesntHave('subscription')->get() as $empresa) {
            app(SubscriptionService::class)->activate($empresa, $agencia, 365);
        }
    }
}
