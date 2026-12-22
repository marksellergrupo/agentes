<?php

namespace App\Domain\Tasks\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum DeliverableStatus: string implements HasColor, HasLabel
{
    case Interno = 'interno';         // entrega de subtarefa, consolidada pelo coordenador
    case Pendente = 'pendente';       // aguarda validação humana
    case Aprovado = 'aprovado';
    case Rejeitado = 'rejeitado';
    case Substituido = 'substituido'; // houve pedido de alterações e existe versão nova

    public function getLabel(): string
    {
        return match ($this) {
            self::Interno => 'Interno',
            self::Pendente => 'Pendente',
            self::Aprovado => 'Aprovado',
            self::Rejeitado => 'Rejeitado',
            self::Substituido => 'Substituído',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Interno => 'gray',
            self::Pendente => 'warning',
            self::Aprovado => 'success',
            self::Rejeitado => 'danger',
            self::Substituido => 'gray',
        };
    }
}
