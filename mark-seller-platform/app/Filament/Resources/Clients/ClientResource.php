<?php

namespace App\Filament\Resources\Clients;

use App\Domain\Clients\ClientStatus;
use App\Domain\Clients\Models\Client;
use App\Filament\Resources\Clients\Pages\CreateClient;
use App\Filament\Resources\Clients\Pages\EditClient;
use App\Filament\Resources\Clients\Pages\ListClients;
use App\Filament\Resources\Clients\Pages\ViewClient;
use App\Models\User;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Auth;

class ClientResource extends Resource
{
    protected static ?string $model = Client::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $modelLabel = 'cliente';

    protected static ?string $pluralModelLabel = 'clientes';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Cliente')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')->label('Nome')->required()->maxLength(255),
                        Select::make('status')->label('Estado')->options(ClientStatus::class)->default(ClientStatus::Activo)->required(),
                        TextInput::make('sector')->label('Sector')->maxLength(255),
                        TextInput::make('location')->label('Localização')->default('Luanda, Angola')->maxLength(255),
                    ]),
                Section::make('Marca')
                    ->description('Acompanha cada pedido enviado aos agentes para este cliente.')
                    ->schema([
                        Textarea::make('tone_of_voice')->label('Tom de voz')->rows(2),
                        Textarea::make('brand_assets')->label('Activos de marca')->rows(2)
                            ->helperText('Logótipo, cores, tipografia, fotografias, slogans.'),
                        Textarea::make('notes')->label('Notas para os agentes')->rows(3),
                    ]),
                Section::make('Contactos')
                    ->collapsible()
                    ->schema([
                        Repeater::make('contacts')
                            ->hiddenLabel()
                            ->relationship()
                            ->columns(4)
                            ->defaultItems(0)
                            ->addActionLabel('Adicionar contacto')
                            ->schema([
                                TextInput::make('name')->label('Nome')->required(),
                                TextInput::make('role')->label('Função'),
                                TextInput::make('email')->label('Email')->email(),
                                TextInput::make('phone')->label('Telefone')->tel(),
                            ]),
                    ]),
                Section::make('Equipa com acesso')
                    ->description('Gestores de conta e operadores que podem ver e trabalhar este cliente. A direcção vê todos.')
                    ->visible(fn () => Auth::user()?->isDireccao())
                    ->schema([
                        Select::make('users')
                            ->hiddenLabel()
                            ->relationship('users', 'name')
                            ->multiple()
                            ->preload(),
                    ]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Cliente')
                    ->columns(4)
                    ->schema([
                        TextEntry::make('name')->label('Nome'),
                        TextEntry::make('status')->label('Estado')->badge(),
                        TextEntry::make('sector')->label('Sector')->placeholder('-'),
                        TextEntry::make('location')->label('Localização')->placeholder('-'),
                    ]),
                Section::make('Marca')
                    ->schema([
                        TextEntry::make('tone_of_voice')->label('Tom de voz')->placeholder('-'),
                        TextEntry::make('brand_assets')->label('Activos de marca')->placeholder('-'),
                        TextEntry::make('notes')->label('Notas para os agentes')->placeholder('-'),
                    ]),
                Section::make('Contactos')
                    ->schema([
                        RepeatableEntry::make('contacts')
                            ->hiddenLabel()
                            ->columns(4)
                            ->placeholder('Sem contactos.')
                            ->schema([
                                TextEntry::make('name')->label('Nome'),
                                TextEntry::make('role')->label('Função')->placeholder('-'),
                                TextEntry::make('email')->label('Email')->placeholder('-'),
                                TextEntry::make('phone')->label('Telefone')->placeholder('-'),
                            ]),
                    ]),
                Section::make('Equipa com acesso')
                    ->schema([
                        TextEntry::make('users.name')->hiddenLabel()->badge()->placeholder('Só a direcção.'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Nome')->searchable()->sortable(),
                TextColumn::make('sector')->label('Sector')->searchable()->toggleable(),
                TextColumn::make('location')->label('Localização')->toggleable(),
                TextColumn::make('status')->label('Estado')->badge(),
                TextColumn::make('tasks_count')->label('Pedidos')
                    ->counts(['tasks' => fn (Builder $q) => $q->whereNull('parent_task_id')])
                    ->sortable(),
                TextColumn::make('updated_at')->label('Actualizado')->since()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('Estado')->options(ClientStatus::class),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListClients::route('/'),
            'create' => CreateClient::route('/create'),
            'view' => ViewClient::route('/{record}'),
            'edit' => EditClient::route('/{record}/edit'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    /** Um gestor de conta que cria um cliente fica com acesso a ele. */
    public static function afterCreate(Client $client): void
    {
        $user = Auth::user();
        if ($user instanceof User && ! $user->isDireccao()) {
            $client->users()->syncWithoutDetaching([$user->id]);
        }
    }
}
