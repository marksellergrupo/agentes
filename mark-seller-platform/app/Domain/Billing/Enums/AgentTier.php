<?php

namespace App\Domain\Billing\Enums;

use Filament\Support\Contracts\HasLabel;

/** Que agentes um pacote inclui. */
enum AgentTier: string implements HasLabel
{
    case Especialistas = 'especialistas'; // agentes que trabalham sozinhos
    case Directores = 'directores';       // + directores de área, que coordenam a sua equipa
    case Completo = 'completo';           // + Director-Geral, que coordena todas as áreas

    public function getLabel(): string
    {
        return match ($this) {
            self::Especialistas => 'Especialistas',
            self::Directores => 'Especialistas e directores de área',
            self::Completo => 'Agência completa (com Director-Geral)',
        };
    }

    public function rank(): int
    {
        return match ($this) {
            self::Especialistas => 1,
            self::Directores => 2,
            self::Completo => 3,
        };
    }
}
