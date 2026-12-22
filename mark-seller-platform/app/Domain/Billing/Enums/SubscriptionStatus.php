<?php

namespace App\Domain\Billing\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SubscriptionStatus: string implements HasColor, HasLabel
{
    case Experimental = 'experimental';
    case PendentePagamento = 'pendente_pagamento';
    case Activa = 'activa';
    case Expirada = 'expirada';
    case Cancelada = 'cancelada';

    public function getLabel(): string
    {
        return match ($this) {
            self::Experimental => 'Período experimental',
            self::PendentePagamento => 'A aguardar pagamento',
            self::Activa => 'Activa',
            self::Expirada => 'Expirada',
            self::Cancelada => 'Cancelada',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Experimental => 'info',
            self::PendentePagamento => 'warning',
            self::Activa => 'success',
            self::Expirada, self::Cancelada => 'danger',
        };
    }
}
