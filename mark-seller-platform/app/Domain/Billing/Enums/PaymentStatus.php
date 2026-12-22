<?php

namespace App\Domain\Billing\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PaymentStatus: string implements HasColor, HasLabel
{
    case Pendente = 'pendente';
    case Confirmado = 'confirmado';
    case Rejeitado = 'rejeitado';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pendente => 'Por confirmar',
            self::Confirmado => 'Confirmado',
            self::Rejeitado => 'Rejeitado',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pendente => 'warning',
            self::Confirmado => 'success',
            self::Rejeitado => 'danger',
        };
    }
}
