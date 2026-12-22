<?php

namespace App\Filament\Resources\Tasks\Pages;

use App\Domain\Tasks\Enums\TaskStatus;
use App\Filament\Resources\Tasks\TaskResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListTasks extends ListRecords
{
    protected static string $resource = TaskResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Novo pedido'),
        ];
    }

    public function getTabs(): array
    {
        $contar = fn (array $estados) => TaskResource::getEloquentQuery()->whereIn('status', $estados)->count() ?: null;

        $aprovacao = [TaskStatus::AguardaAprovacao];
        $curso = [TaskStatus::Pendente, TaskStatus::EmExecucao];
        $problemas = [TaskStatus::Falhou, TaskStatus::Rejeitada];

        return [
            'todos' => Tab::make('Todos'),
            'aprovacao' => Tab::make('Aguardam aprovação')
                ->badge($contar($aprovacao))->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', $aprovacao)),
            'curso' => Tab::make('Em curso')
                ->badge($contar($curso))->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', $curso)),
            'aprovados' => Tab::make('Aprovados')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', TaskStatus::Aprovada)),
            'problemas' => Tab::make('Falhados / rejeitados')
                ->badge($contar($problemas))->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', $problemas)),
        ];
    }
}
