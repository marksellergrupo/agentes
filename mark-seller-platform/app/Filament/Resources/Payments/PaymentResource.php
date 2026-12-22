<?php

namespace App\Filament\Resources\Payments;

use App\Domain\Billing\Enums\PaymentStatus;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Services\SubscriptionService;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/** Comprovativos enviados pelas empresas. Confirmar um pagamento activa (ou renova) o pacote. */
class PaymentResource extends Resource
{
    protected static ?string $model = Payment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $modelLabel = 'pagamento';

    protected static ?string $pluralModelLabel = 'pagamentos';

    protected static string|\UnitEnum|null $navigationGroup = 'Vendas';

    protected static ?int $navigationSort = 10;

    public static function getNavigationBadge(): ?string
    {
        $n = Payment::where('status', PaymentStatus::Pendente)->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['client' => fn ($q) => $q->withoutGlobalScopes(), 'plan', 'submitter', 'decider']))
            ->columns([
                TextColumn::make('reference')->label('Referência')->searchable(),
                TextColumn::make('client.name')->label('Empresa')->searchable(),
                TextColumn::make('plan.name')->label('Pacote'),
                TextColumn::make('amount')->label('Valor')->formatStateUsing(fn (Payment $record) => $record->formattedAmount())->sortable(),
                TextColumn::make('method')->label('Método')->badge()->color('gray'),
                TextColumn::make('status')->label('Estado')->badge(),
                TextColumn::make('submitter.name')->label('Enviado por')->toggleable(),
                TextColumn::make('payer_note')->label('Nota da empresa')->placeholder('-')->limit(40)->toggleable(),
                TextColumn::make('decider.name')->label('Decidido por')->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Enviado')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Estado')->options(PaymentStatus::class)->default(PaymentStatus::Pendente->value),
            ])
            ->recordActions([
                Action::make('comprovativo')
                    ->label('Comprovativo')
                    ->icon(Heroicon::OutlinedDocumentArrowDown)
                    ->color('gray')
                    ->visible(fn (Payment $record) => filled($record->proof_path))
                    ->action(fn (Payment $record) => Storage::disk(config('billing.proof_disk'))->download($record->proof_path)),
                Action::make('confirmar')
                    ->label('Confirmar')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->visible(fn (Payment $record) => $record->status === PaymentStatus::Pendente && self::podeDecidir())
                    ->requiresConfirmation()
                    ->modalDescription(fn (Payment $record) => "Confirma que recebeu {$record->formattedAmount()}? O pacote {$record->plan?->name} fica activo por {$record->period_days} dias.")
                    ->schema([Textarea::make('note')->label('Nota (opcional)')->rows(2)])
                    ->action(function (Payment $record, array $data) {
                        app(SubscriptionService::class)->confirmPayment($record, Auth::user(), $data['note'] ?? null);
                        Notification::make()->title('Pagamento confirmado. Pacote activo.')->success()->send();
                    }),
                Action::make('rejeitar')
                    ->label('Rejeitar')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->color('danger')
                    ->visible(fn (Payment $record) => $record->status === PaymentStatus::Pendente && self::podeDecidir())
                    ->schema([Textarea::make('note')->label('Motivo (a empresa vê esta nota)')->rows(2)->required()])
                    ->action(function (Payment $record, array $data) {
                        app(SubscriptionService::class)->rejectPayment($record, Auth::user(), $data['note']);
                        Notification::make()->title('Pagamento rejeitado.')->success()->send();
                    }),
            ]);
    }

    private static function podeDecidir(): bool
    {
        $u = Auth::user();

        return $u instanceof User && $u->isStaff();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPayments::route('/'),
        ];
    }
}
