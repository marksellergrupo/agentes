<?php

namespace App\Filament\Resources\Plans;

use App\Domain\Billing\Enums\AgentTier;
use App\Domain\Billing\Models\Plan;
use App\Filament\Resources\Plans\Pages\ManagePlans;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/** Pacotes à venda: preço, período e limites. Só a direcção altera. */
class PlanResource extends Resource
{
    protected static ?string $model = Plan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $modelLabel = 'pacote';

    protected static ?string $pluralModelLabel = 'pacotes';

    protected static string|\UnitEnum|null $navigationGroup = 'Vendas';

    protected static ?int $navigationSort = 11;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Pacote')->columns(3)->schema([
                TextInput::make('name')->label('Nome')->required()->maxLength(60)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn ($state, callable $set, string $operation) => $operation === 'create' ? $set('slug', Str::slug($state)) : null),
                TextInput::make('slug')->label('Endereço (slug)')->required()->maxLength(60)->unique(ignoreRecord: true)
                    ->helperText('Usado em /comecar/{slug}.'),
                TextInput::make('sort')->label('Ordem')->numeric()->default(0),
                TextInput::make('tagline')->label('Frase curta')->maxLength(160)->columnSpanFull(),
                Textarea::make('description')->label('Descrição')->rows(2)->columnSpanFull(),
            ]),
            Section::make('Preço')->columns(4)->schema([
                TextInput::make('price')->label('Preço')->numeric()->minValue(0)->required()->suffix('Kz')
                    ->helperText('0 = grátis'),
                TextInput::make('currency')->label('Moeda')->default('AOA')->required()->maxLength(3),
                TextInput::make('period_days')->label('Dias por período')->numeric()->minValue(1)->default(30)->required(),
                TextInput::make('trial_days')->label('Dias experimentais')->numeric()->minValue(0)->default(0)
                    ->helperText('Grátis antes do 1.º pagamento'),
            ]),
            Section::make('Limites')->columns(4)->schema([
                TextInput::make('monthly_requests')->label('Pedidos por mês')->numeric()->minValue(1)
                    ->helperText('Vazio = ilimitado'),
                TextInput::make('max_users')->label('Pessoas da empresa')->numeric()->minValue(1)->default(1)->required(),
                Select::make('agent_tier')->label('Agentes incluídos')->options(AgentTier::class)->required(),
                TextInput::make('monthly_cost_cap_usd')->label('Tecto de custo IA / mês')->numeric()->prefix('$')
                    ->helperText('Protege a margem. Vazio = sem tecto'),
            ]),
            Section::make('Apresentação')->columns(3)->schema([
                TagsInput::make('features')->label('Vantagens (uma por linha)')->columnSpanFull(),
                Toggle::make('active')->label('Activo')->default(true),
                Toggle::make('is_public')->label('Visível no site')->default(true),
                Toggle::make('highlighted')->label('Recomendado'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                TextColumn::make('name')->label('Pacote')->description(fn (Plan $record) => $record->tagline),
                TextColumn::make('price')->label('Preço')->formatStateUsing(fn (Plan $record) => $record->formattedPrice()),
                TextColumn::make('period_days')->label('Período')->suffix(' dias'),
                TextColumn::make('monthly_requests')->label('Pedidos/mês')->placeholder('Ilimitados'),
                TextColumn::make('max_users')->label('Pessoas'),
                TextColumn::make('agent_tier')->label('Agentes')->badge(),
                TextColumn::make('subscriptions_count')->label('Empresas')->counts('subscriptions'),
                IconColumn::make('active')->label('Activo')->boolean(),
                IconColumn::make('is_public')->label('No site')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePlans::route('/'),
        ];
    }
}
