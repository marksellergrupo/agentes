<?php

namespace App\Filament\App\Pages;

use App\Domain\Billing\Enums\PaymentMethod;
use App\Domain\Billing\Enums\PaymentStatus;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\Plan;
use App\Domain\Billing\Services\PlanGuard;
use App\Domain\Billing\Services\SubscriptionService;
use App\Domain\Clients\Models\Client;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/** Pacote actual, utilização do mês, mudança de pacote e envio de comprovativos de pagamento. */
class Subscription extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static ?string $navigationLabel = 'Assinatura';

    protected static ?string $title = 'Assinatura e pagamentos';

    protected static ?string $slug = 'assinatura';

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.app.pages.subscription';

    public static function canAccess(): bool
    {
        $user = Auth::user();
        $tenant = Filament::getTenant();

        return $user instanceof User && $tenant instanceof Client && $user->canManageCompany($tenant->id);
    }

    public function getEmpresa(): Client
    {
        /** @var Client $c */
        $c = Filament::getTenant();

        return $c->load('subscription.plan');
    }

    public function getResumo(): array
    {
        return app(PlanGuard::class)->summary($this->getEmpresa());
    }

    /** @return Collection<int, Plan> */
    public function getPlanos(): Collection
    {
        return Plan::available()->get();
    }

    public function getPagamentoPendente(): ?Payment
    {
        return Payment::where('client_id', $this->getEmpresa()->id)->where('status', PaymentStatus::Pendente)->latest()->first();
    }

    public function pagarAction(): Action
    {
        return Action::make('pagar')
            ->label(fn (array $arguments) => $this->rotuloBotao(Plan::find($arguments['plan'] ?? null)))
            ->icon(Heroicon::OutlinedBanknotes)
            ->color(fn (array $arguments) => Plan::find($arguments['plan'] ?? null)?->highlighted ? 'primary' : 'gray')
            ->modalHeading(fn (array $arguments) => 'Pagar o pacote '.Plan::find($arguments['plan'] ?? null)?->name)
            ->modalDescription(fn (array $arguments) => $this->instrucoes(Plan::findOrFail($arguments['plan'])))
            ->modalSubmitActionLabel('Enviar comprovativo')
            ->schema([
                Select::make('method')->label('Como pagou?')->options(PaymentMethod::class)
                    ->default(PaymentMethod::Transferencia->value)->required(),
                FileUpload::make('proof')->label('Comprovativo (PDF ou imagem)')
                    ->disk(config('billing.proof_disk'))->directory(config('billing.proof_directory'))->visibility('private')
                    ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
                    ->maxSize(5120)->required(),
                Textarea::make('note')->label('Observação (opcional)')->rows(2),
            ])
            ->action(function (array $data, array $arguments) {
                $plan = Plan::available()->findOrFail($arguments['plan']);
                $p = app(SubscriptionService::class)->requestPayment(
                    $this->getEmpresa(), $plan, Auth::user(), PaymentMethod::from($data['method']), $data['proof'], $data['note'] ?? null,
                );
                Notification::make()->title('Comprovativo enviado')
                    ->body("Referência {$p->reference}. A Mark Seller confirma o pagamento e o pacote fica activo.")
                    ->success()->send();
            });
    }

    private function rotuloBotao(?Plan $plan): string
    {
        $sub = $this->getEmpresa()->subscription;

        return $sub && $sub->plan_id === $plan?->id && $sub->isUsable() && ! $plan->isFree() ? 'Renovar' : 'Escolher e pagar';
    }

    private function instrucoes(Plan $plan): string
    {
        $c = config('billing');
        $linhas = ["Valor: {$plan->formattedPrice()} por {$plan->period_days} dias."];
        if (filled($c['iban'])) {
            $linhas[] = 'Transferência/depósito: '.trim(($c['bank'] ? $c['bank'].' · ' : '').$c['account_holder']).' · IBAN '.$c['iban'].'.';
        }
        if (filled($c['multicaixa_express'])) {
            $linhas[] = "Multicaixa Express: {$c['multicaixa_express']}.";
        }
        if (blank($c['iban']) && blank($c['multicaixa_express'])) {
            $linhas[] = 'Peça os dados de pagamento à Mark Seller'.($c['contact'] ? " ({$c['contact']})" : '').'.';
        }
        $linhas[] = 'Depois de pagar, anexe o comprovativo. O pacote fica activo assim que a Mark Seller confirmar.';

        return implode(' ', $linhas);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Payment::query()->where('client_id', $this->getEmpresa()->id)->with('plan', 'submitter'))
            ->heading('Pagamentos')
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Ainda não há pagamentos.')
            ->columns([
                TextColumn::make('reference')->label('Referência'),
                TextColumn::make('plan.name')->label('Pacote'),
                TextColumn::make('amount')->label('Valor')->formatStateUsing(fn (Payment $record) => $record->formattedAmount()),
                TextColumn::make('method')->label('Método')->badge()->color('gray'),
                TextColumn::make('status')->label('Estado')->badge(),
                TextColumn::make('admin_note')->label('Nota da Mark Seller')->placeholder('-')->wrap(),
                TextColumn::make('created_at')->label('Enviado')->dateTime('d/m/Y H:i'),
            ]);
    }
}
