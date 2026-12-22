<?php

namespace App\Filament\Widgets;

use App\Domain\Billing\Enums\PaymentStatus;
use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\Subscription;
use App\Filament\Resources\Payments\PaymentResource;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;

/** Vendas da plataforma (só a direcção): empresas a pagar, receita do mês e comprovativos por confirmar. */
class SalesStats extends StatsOverviewWidget
{
    protected static ?int $sort = 0;

    protected ?string $heading = 'Vendas';

    protected static bool $isLazy = false;

    public static function canView(): bool
    {
        $u = Auth::user();

        return $u instanceof User && $u->isDireccao();
    }

    protected function getStats(): array
    {
        $activas = Subscription::where('status', SubscriptionStatus::Activa)->where('current_period_end', '>', now())->count();
        $experimentais = Subscription::where('status', SubscriptionStatus::Experimental)->where('current_period_end', '>', now())->count();
        $receita = (float) Payment::where('status', PaymentStatus::Confirmado)->where('decided_at', '>=', now()->startOfMonth())->sum('amount');
        $pendentes = Payment::where('status', PaymentStatus::Pendente)->count();

        return [
            Stat::make('Empresas com pacote activo', $activas)->color('success'),
            Stat::make('Em período experimental', $experimentais)->color('info'),
            Stat::make('Receita confirmada este mês', number_format($receita, 0, ',', ' ').' Kz')->color('primary'),
            Stat::make('Pagamentos por confirmar', $pendentes)
                ->color($pendentes > 0 ? 'warning' : 'gray')
                ->url(PaymentResource::getUrl('index')),
        ];
    }
}
