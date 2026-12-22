<?php

namespace App\Filament\App\Pages;

use App\Domain\Billing\PlanLimitException;
use App\Domain\Billing\Services\PlanGuard;
use App\Domain\Clients\CompanyRole;
use App\Domain\Clients\Models\Client;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

/** Pessoas da empresa que entram no portal. Só o administrador da empresa gere a equipa. */
class Team extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $navigationLabel = 'Equipa';

    protected static ?string $title = 'Equipa';

    protected static ?string $slug = 'equipa';

    protected static ?int $navigationSort = 3;

    private static function empresa(): Client
    {
        /** @var Client */
        return Filament::getTenant();
    }

    private static function gere(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->canManageCompany(self::empresa()->id);
    }

    public static function canAccess(): bool
    {
        return Filament::getTenant() instanceof Client && self::gere();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        $empresa = self::empresa();

        return $table
            ->query(fn () => User::query()->whereIn('id', $empresa->members()->pluck('users.id')))
            ->heading(fn () => (function () use ($empresa) {
                $r = app(PlanGuard::class)->summary($empresa);

                return "{$r['utilizadores']} de {$r['limite_utilizadores']} pessoas do pacote ".($r['pacote'] ?? '');
            })())
            ->columns([
                TextColumn::make('name')->label('Nome')->searchable(),
                TextColumn::make('email')->label('Email')->searchable(),
                TextColumn::make('papel')->label('Papel')->badge()
                    ->state(fn (User $record) => $record->roleIn($empresa->id)),
                TextColumn::make('created_at')->label('Conta criada')->date('d/m/Y'),
            ])
            ->headerActions([
                Action::make('adicionar')
                    ->label('Adicionar pessoa')
                    ->icon(Heroicon::OutlinedUserPlus)
                    ->modalDescription('Se a pessoa ainda não tiver conta, é criada com a palavra-passe que indicar. Partilhe-a com ela.')
                    ->schema([
                        TextInput::make('name')->label('Nome')->required()->maxLength(120),
                        TextInput::make('email')->label('Email')->email()->required()->maxLength(120),
                        TextInput::make('password')->label('Palavra-passe inicial')->password()->revealable()
                            ->minLength(8)->helperText('Só é usada se a pessoa ainda não tiver conta.'),
                        Select::make('role')->label('Papel')->required()->default(CompanyRole::Membro->value)
                            ->options([
                                CompanyRole::Membro->value => 'Membro: faz pedidos',
                                CompanyRole::Administrador->value => 'Administrador: faz pedidos, aprova entregas, gere equipa e assinatura',
                            ]),
                    ])
                    ->action(fn (array $data, Action $action) => $this->adicionar($data, $action)),
            ])
            ->recordActions([
                Action::make('papel')
                    ->label('Mudar papel')
                    ->icon(Heroicon::OutlinedArrowsRightLeft)
                    ->visible(fn (User $record) => $record->id !== Auth::id())
                    ->schema([
                        Select::make('role')->label('Papel')->required()
                            ->options([CompanyRole::Membro->value => 'Membro', CompanyRole::Administrador->value => 'Administrador'])
                            ->default(fn (User $record) => $record->roleIn($empresa->id)?->value),
                    ])
                    ->action(function (User $record, array $data) use ($empresa) {
                        $empresa->users()->updateExistingPivot($record->id, ['role' => $data['role']]);
                        Notification::make()->title('Papel actualizado.')->success()->send();
                    }),
                Action::make('remover')
                    ->label('Remover')
                    ->icon(Heroicon::OutlinedUserMinus)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('A pessoa deixa de entrar no portal da empresa. Os pedidos que fez continuam guardados.')
                    ->visible(fn (User $record) => $record->id !== Auth::id())
                    ->action(function (User $record) use ($empresa) {
                        $empresa->users()->detach($record->id);
                        Notification::make()->title('Pessoa removida da equipa.')->success()->send();
                    }),
            ]);
    }

    private function adicionar(array $data, Action $action): void
    {
        $empresa = self::empresa();

        try {
            app(PlanGuard::class)->assertCanAddMember($empresa->load('subscription.plan'));
        } catch (PlanLimitException $e) {
            Notification::make()->title('Limite do pacote')->body($e->getMessage())->warning()->send();
            $action->halt();
        }

        $user = User::where('email', $data['email'])->first();

        if ($user?->isStaff()) {
            Notification::make()->title('Este email pertence à equipa Mark Seller.')->danger()->send();
            $action->halt();
        }

        if ($user && $user->clients()->withoutGlobalScopes()->whereKey($empresa->id)->exists()) {
            Notification::make()->title('Esta pessoa já faz parte da empresa.')->warning()->send();
            $action->halt();
        }

        if ($user === null) {
            if (blank($data['password'] ?? null)) {
                Notification::make()->title('Indique uma palavra-passe inicial para a nova conta.')->warning()->send();
                $action->halt();
            }
            $user = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']]);
        }

        $empresa->users()->attach($user->id, ['role' => $data['role']]);

        Notification::make()->title("{$user->name} foi adicionado à equipa.")
            ->body('Entra em '.url('/app').' com o email '.$user->email.'.')->success()->send();
    }
}
