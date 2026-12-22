<?php

namespace App\Filament\Resources\Approvals;

use App\Domain\Approvals\ApprovalDecision;
use App\Domain\Approvals\Models\Approval;
use App\Filament\Resources\Approvals\Pages\ListApprovals;
use App\Filament\Resources\Tasks\TaskResource;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Histórico imutável das decisões humanas sobre as entregas. */
class ApprovalResource extends Resource
{
    protected static ?string $model = Approval::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?string $modelLabel = 'decisão';

    protected static ?string $pluralModelLabel = 'histórico de validação';

    protected static ?string $navigationLabel = 'Validações';

    protected static ?int $navigationSort = 2;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Data')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('task.title')->label('Pedido')->limit(50)->searchable()
                    ->url(fn (Approval $record) => TaskResource::getUrl('view', ['record' => $record->task_id])),
                TextColumn::make('task.client.name')->label('Cliente')->placeholder('Interno'),
                TextColumn::make('deliverable.version')->label('Versão')->prefix('v'),
                TextColumn::make('decision')->label('Decisão')->badge(),
                TextColumn::make('approver.name')->label('Por'),
                TextColumn::make('comment')->label('Comentário')->limit(60)->wrap()->placeholder('-'),
            ])
            ->filters([
                SelectFilter::make('decision')->label('Decisão')->options(ApprovalDecision::class),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListApprovals::route('/'),
        ];
    }
}
