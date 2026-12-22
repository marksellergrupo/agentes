<?php

namespace Database\Seeders;

use App\Domain\Billing\Enums\AgentTier;
use App\Domain\Billing\Models\Plan;
use Illuminate\Database\Seeder;

/**
 * Pacotes iniciais. Preços e limites são exemplos: ajustam-se no /admin → Pacotes.
 * Corre de novo sem duplicar (procura pelo slug) e não altera pacotes já editados no admin.
 */
class PlansSeeder extends Seeder
{
    public function run(): void
    {
        $pacotes = [
            [
                'slug' => 'experimental',
                'name' => 'Experimental',
                'tagline' => 'Experimente a agência durante 7 dias.',
                'price' => 0, 'period_days' => 7, 'trial_days' => 0,
                'monthly_requests' => 5, 'max_users' => 1,
                'agent_tier' => AgentTier::Especialistas, 'monthly_cost_cap_usd' => 2,
                'features' => ['5 pedidos', '1 utilizador', 'Agentes especialistas', 'Validação de todas as entregas'],
                'sort' => 1,
            ],
            [
                'slug' => 'essencial',
                'name' => 'Essencial',
                'tagline' => 'Para pequenas empresas que querem comunicar com regularidade.',
                'price' => 49900, 'period_days' => 30, 'trial_days' => 0,
                'monthly_requests' => 40, 'max_users' => 2,
                'agent_tier' => AgentTier::Especialistas, 'monthly_cost_cap_usd' => 15,
                'features' => ['40 pedidos por mês', '2 utilizadores', 'Copywriting, propostas, prospecção, métricas e mais', 'Validação de todas as entregas'],
                'sort' => 2,
            ],
            [
                'slug' => 'profissional',
                'name' => 'Profissional',
                'tagline' => 'Uma equipa de marketing completa por área.',
                'price' => 129900, 'period_days' => 30, 'trial_days' => 0,
                'monthly_requests' => 150, 'max_users' => 5,
                'agent_tier' => AgentTier::Directores, 'monthly_cost_cap_usd' => 60,
                'features' => ['150 pedidos por mês', '5 utilizadores', 'Directores de área que coordenam a sua equipa', 'Marketing, comercial, tráfego pago e criativo'],
                'highlighted' => true,
                'sort' => 3,
            ],
            [
                'slug' => 'agencia',
                'name' => 'Agência',
                'tagline' => 'Todas as áreas, coordenadas pelo Director-Geral.',
                'price' => 299900, 'period_days' => 30, 'trial_days' => 0,
                'monthly_requests' => null, 'max_users' => 15,
                'agent_tier' => AgentTier::Completo, 'monthly_cost_cap_usd' => 200,
                'features' => ['Pedidos sem limite (utilização justa)', '15 utilizadores', 'Director-Geral coordena as 12 áreas', 'Os 51 agentes'],
                'sort' => 4,
            ],
        ];

        foreach ($pacotes as $p) {
            Plan::firstOrCreate(['slug' => $p['slug']], $p + ['currency' => 'AOA', 'is_public' => true, 'active' => true]);
        }
    }
}
