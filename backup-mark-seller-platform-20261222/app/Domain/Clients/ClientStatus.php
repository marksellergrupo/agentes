<?php

namespace App\Domain\Clients;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ClientStatus: string implements HasColor, HasLabel
{
    case Prospecto = 'prospecto';
    case Activo = 'activo';
    case Inactivo = 'inactivo';

    public function getLabel(): string
    {
        return match ($this) {
            self::Prospecto => 'Prospecto',
            self::Activo => 'Activo',
            self::Inactivo => 'Inactivo',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Prospecto => 'info',
            self::Activo => 'success',
            self::Inactivo => 'gray',
        };
    }
}
