<?php

namespace App\Filament\App\Widgets;

use App\Domain\Billing\Services\PlanGuard;
use App\Domain\Clients\Models\Client;
use App\Domain\Tasks\Enums\TaskStatus;
use App\Domain\Tasks\Models\Task;
use App\Filament\App\Pages\Subscription;
use App\Filament\App\Resources\Tasks\TaskResource;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;

/** Resumo da empresa: pacote, pedidos do mês e o que espera por si. */
class CompanyStats extends StatsOverviewWidget
{
    protected ?string $pollingInterval = '15s';

    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        /** @var Client $empresa */
        $empresa = Filament::getTenant()->load('subscription.plan');
        $r = app(PlanGuard::class)->summary($empresa);
        $roots = fn () => Task::query()->where('client_id', $empresa->id)->whereNull('parent_task_id');
        $aguardam = $roots()->where('status', TaskStatus::AguardaAprovacao)->count();
        $emCurso = $roots()->whereIn('status', [TaskStatus::Pendente, TaskStatus::EmExecucao])->count();
        $gere = Auth::user() instanceof User && Auth::user()->canManageCompany($empresa->id);

        $pacote = Stat::make('Pacote', $r['pacote'] ?? 'Sem pacote')
            ->description(match (true) {
                $r['estado'] === null => 'Escolha um pacote',
                $r['pode_pedir'] => $r['estado']->getLabel().' · '.$r['dias'].' dias restantes',
                default => $r['estado']->getLabel(),
            })
            ->color($r['estado']?->getColor() ?? 'danger');
        if ($gere) {
            $pacote->url(Subscription::getUrl());
        }

        return [
            $pacote,
            Stat::make('Pedidos este mês', $r['pedidos'].' / '.($r['limite_pedidos'] ?? '∞'))
                ->description($r['limite_pedidos'] ? max(0, $r['limite_pedidos'] - $r['pedidos']).' disponíveis' : 'Sem limite')
                ->color('primary')
                ->url(TaskResource::getUrl('index')),
            Stat::make('Aguardam a sua aprovação', $aguardam)
                ->color($aguardam > 0 ? 'warning' : 'gray')
                ->url(TaskResource::getUrl('index', ['tab' => 'aprovacao'])),
            Stat::make('Em curso', $emCurso)
                ->description('Os agentes estão a trabalhar')
                ->color('info')
                ->url(TaskResource::getUrl('index', ['tab' => 'curso'])),
        ];
    }
}
