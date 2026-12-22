<?php

namespace App\Filament\Resources\Clients;

use App\Domain\Billing\Models\Plan;
use App\Domain\Billing\Services\SubscriptionService;
use App\Domain\Clients\ClientStatus;
use App\Domain\Clients\CompanyRole;
use App\Domain\Clients\Models\Client;
use App\Filament\Concerns\CompanyBriefingFields;
use App\Filament\Resources\Clients\Pages\ClientSocialAccounts;
use App\Filament\Resources\Clients\Pages\CreateClient;
use App\Filament\Resources\Clients\Pages\EditClient;
use App\Filament\Resources\Clients\Pages\ListClients;
use App\Filament\Resources\Clients\Pages\ViewClient;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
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

    protected static ?string $modelLabel = 'empresa';

    protected static ?string $pluralModelLabel = 'empresas';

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
                        TextInput::make('nif')->label('NIF')->maxLength(30),
                        TextInput::make('phone')->label('Telefone')->tel()->maxLength(30),
                        TextInput::make('email')->label('Email')->email()->maxLength(120),
                    ]),
                CompanyBriefingFields::section(exigirOferta: false),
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
                Section::make('Gestores Mark Seller')
                    ->description('Gestores de conta da agência que acompanham esta empresa. A direcção vê todas. As pessoas da própria empresa são geridas por ela, no portal.')
                    ->visible(fn () => Auth::user()?->isDireccao())
                    ->schema([
                        Select::make('managers')
                            ->hiddenLabel()
                            ->relationship('managers', 'name', fn (Builder $query) => $query->whereHas('roles'))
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
                Section::make('Assinatura')
                    ->columns(4)
                    ->schema([
                        TextEntry::make('subscription.plan.name')->label('Pacote')->placeholder('Sem pacote'),
                        TextEntry::make('estado_assinatura')->label('Estado')->badge()
                            ->state(fn (Client $record) => $record->subscription?->effectiveStatus()),
                        TextEntry::make('subscription.current_period_end')->label('Válido até')->date('d/m/Y')->placeholder('-'),
                        TextEntry::make('slug')->label('Portal')->formatStateUsing(fn (string $state) => url("/app/{$state}")),
                    ]),
                Section::make('Pessoas')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('members.name')->label('Da empresa')->badge()->placeholder('Ninguém ainda.'),
                        TextEntry::make('managers.name')->label('Gestores Mark Seller')->badge()->placeholder('Só a direcção.'),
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
                TextColumn::make('subscription.plan.name')->label('Pacote')->placeholder('Sem pacote'),
                TextColumn::make('estado_assinatura')->label('Assinatura')->badge()
                    ->state(fn (Client $record) => $record->subscription?->effectiveStatus()),
                TextColumn::make('subscription.current_period_end')->label('Válido até')->date('d/m/Y')->sortable()->toggleable(),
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
                Action::make('redes')
                    ->label('Redes sociais')
                    ->icon(Heroicon::OutlinedShare)
                    ->color('gray')
                    ->url(fn (Client $record) => self::getUrl('redes', ['record' => $record])),
                self::alterarAssinaturaAction(),
            ]);
    }

    /** A direcção pode dar ou mudar um pacote à mão (ofertas, pagamentos fora do sistema). */
    public static function alterarAssinaturaAction(): Action
    {
        return Action::make('assinatura')
            ->label('Assinatura')
            ->icon(Heroicon::OutlinedCreditCard)
            ->color('gray')
            ->visible(fn () => Auth::user()?->isDireccao())
            ->modalHeading('Activar ou mudar o pacote')
            ->modalDescription('Activa o pacote já, sem pagamento registado. Para pagamentos com comprovativo use a página Pagamentos.')
            ->schema([
                Select::make('plan_id')->label('Pacote')->options(fn () => Plan::where('active', true)->orderBy('sort')->pluck('name', 'id'))
                    ->default(fn (Client $record) => $record->subscription?->plan_id)->required(),
                TextInput::make('days')->label('Dias')->numeric()->minValue(1)->default(30)->required(),
            ])
            ->action(function (Client $record, array $data) {
                app(SubscriptionService::class)->activate($record, Plan::findOrFail($data['plan_id']), (int) $data['days']);
                Notification::make()->title('Assinatura actualizada.')->success()->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListClients::route('/'),
            'create' => CreateClient::route('/create'),
            'view' => ViewClient::route('/{record}'),
            'edit' => EditClient::route('/{record}/edit'),
            'redes' => ClientSocialAccounts::route('/{record}/redes-sociais'),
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
            $client->users()->syncWithoutDetaching([$user->id => ['role' => CompanyRole::Gestor->value]]);
        }
    }
}
