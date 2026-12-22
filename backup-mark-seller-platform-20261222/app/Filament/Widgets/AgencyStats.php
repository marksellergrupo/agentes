<?php

namespace App\Filament\Widgets;

use App\Domain\Tasks\Enums\TaskStatus;
use App\Domain\Tasks\Models\Task;
use App\Filament\Resources\Tasks\TaskResource;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class AgencyStats extends StatsOverviewWidget
{
    protected ?string $pollingInterval = '15s';

    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        // Respeita o isolamento por cliente (scope global do modelo).
        $roots = fn () => Task::query()->whereNull('parent_task_id');
        $inicioMes = now()->startOfMonth();

        $aguardam = $roots()->where('status', TaskStatus::AguardaAprovacao)->count();
        $emCurso = $roots()->whereIn('status', [TaskStatus::Pendente, TaskStatus::EmExecucao])->count();
        $aprovadosMes = $roots()->where('status', TaskStatus::Aprovada)->where('updated_at', '>=', $inicioMes)->count();
        $custoMes = (float) $roots()->where('created_at', '>=', $inicioMes)->sum('cost_usd');

        return [
            Stat::make('Aguardam aprovação', $aguardam)
                ->color($aguardam > 0 ? 'warning' : 'gray')
                ->url(TaskResource::getUrl('index', ['tab' => 'aprovacao'])),
            Stat::make('Em curso', $emCurso)
                ->color('info')
                ->url(TaskResource::getUrl('index', ['tab' => 'curso'])),
            Stat::make('Aprovados este mês', $aprovadosMes)->color('success'),
            Stat::make('Custo estimado este mês', '$ '.number_format($custoMes, 2))
                ->description(match (config('agents.engine')) {
                    'gemini' => 'Gemini API ('.config('agents.model').')',
                    'claude-code' => 'Teste local (sessão Claude, sem custo de API)',
                    default => 'Claude API ('.config('agents.model').')',
                }),
        ];
    }
}
