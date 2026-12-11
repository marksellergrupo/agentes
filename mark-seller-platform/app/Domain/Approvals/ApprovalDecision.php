<?php

namespace App\Domain\Approvals;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ApprovalDecision: string implements HasColor, HasLabel
{
    case Aprovado = 'aprovado';
    case Rejeitado = 'rejeitado';
    case Alteracoes = 'alteracoes';

    public function getLabel(): string
    {
        return match ($this) {
            self::Aprovado => 'Aprovado',
            self::Rejeitado => 'Rejeitado',
            self::Alteracoes => 'Pedidas alterações',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Aprovado => 'success',
            self::Rejeitado => 'danger',
            self::Alteracoes => 'warning',
        };
    }
}
