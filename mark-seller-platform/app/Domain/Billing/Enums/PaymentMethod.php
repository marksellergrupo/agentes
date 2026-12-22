<?php

namespace App\Domain\Billing\Enums;

use Filament\Support\Contracts\HasLabel;

enum PaymentMethod: string implements HasLabel
{
    case Transferencia = 'transferencia';
    case MulticaixaExpress = 'multicaixa_express';
    case Deposito = 'deposito';

    public function getLabel(): string
    {
        return match ($this) {
            self::Transferencia => 'Transferência bancária',
            self::MulticaixaExpress => 'Multicaixa Express',
            self::Deposito => 'Depósito bancário',
        };
    }
}
