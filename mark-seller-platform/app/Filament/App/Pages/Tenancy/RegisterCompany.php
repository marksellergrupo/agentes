<?php

namespace App\Filament\App\Pages\Tenancy;

use App\Domain\Billing\Models\Plan;
use App\Domain\Billing\Services\SubscriptionService;
use App\Domain\Clients\ClientStatus;
use App\Domain\Clients\CompanyRole;
use App\Domain\Clients\Models\Client;
use App\Domain\Pipelines\PipelineRunner;
use App\Filament\Concerns\CompanyBriefingFields;
use App\Models\User;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Facades\DB;
use Filament\Pages\Tenancy\RegisterTenant;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Criar a empresa depois de criar a conta: dados da empresa e pacote escolhido.
 * Quem cria fica como Administrador da empresa.
 */
class RegisterCompany extends RegisterTenant
{
    public static function getLabel(): string
    {
        return 'Criar a sua empresa';
    }

    /** Qualquer pessoa com conta pode criar a sua empresa. */
    public static function canView(): bool
    {
        return Auth::check();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Dados da empresa')
                ->columns(2)
                ->schema([
                    TextInput::make('name')->label('Nome da empresa')->required()->maxLength(120)->columnSpanFull(),
                    TextInput::make('sector')->label('Sector de actividade')->placeholder('Ex.: Comércio, Imobiliário, Saúde')->maxLength(120),
                    TextInput::make('location')->label('Localização')->placeholder('Ex.: Luanda, Talatona')->maxLength(120),
                    TextInput::make('nif')->label('NIF')->maxLength(30),
                    TextInput::make('phone')->label('Telefone / WhatsApp')->tel()->maxLength(30),
                ]),
            CompanyBriefingFields::section(),
            Section::make('Pacote')
                ->description('Pode mudar de pacote mais tarde na página Assinatura.')
                ->schema([
                    Radio::make('plan_id')
                        ->hiddenLabel()
                        ->options(fn () => Plan::available()->get()->mapWithKeys(fn (Plan $p) => [
                            $p->id => "{$p->name} · {$p->formattedPrice()}".($p->isFree() ? '' : ' / mês'),
                        ])->all())
                        ->descriptions(fn () => Plan::available()->pluck('tagline', 'id')->filter()->all())
                        ->default(fn () => Plan::available()->where('slug', session('plano_escolhido'))->value('id')
                            ?? Plan::available()->value('id'))
                        ->required(),
                ]),
        ]);
    }

    protected function handleRegistration(array $data): Model
    {
        /** @var User $user */
        $user = Auth::user();
        $plan = Plan::available()->findOrFail($data['plan_id']);
        unset($data['plan_id']);

        $client = Client::create($data + ['email' => $user->email, 'status' => ClientStatus::Activo]);
        $client->users()->attach($user->id, ['role' => CompanyRole::Administrador->value]);

        app(SubscriptionService::class)->start($client, $plan);

        $user->refreshAccess();
        session()->forget('plano_escolhido');

        // A agência começa a trabalhar: diagnóstico do nicho, mercado, público e estratégia.
        // Com pacote pago ainda por confirmar, começa quando o pagamento for confirmado.
        // Uma falha aqui nunca impede o registo.
        DB::afterCommit(fn () => rescue(fn () => app(PipelineRunner::class)->startOnboarding($client->fresh(), $user)));

        return $client;
    }
}
