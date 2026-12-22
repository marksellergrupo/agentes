<?php

namespace App\Domain\Workflows\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SocialPostStatus: string implements HasColor, HasLabel
{
    case Rascunho = 'rascunho';     // à espera da aprovação do pedido
    case Agendado = 'agendado';
    case Publicado = 'publicado';
    case Falhou = 'falhou';

    public function getLabel(): string
    {
        return match ($this) {
            self::Rascunho => 'Por publicar',
            self::Agendado => 'Agendado',
            self::Publicado => 'Publicado',
            self::Falhou => 'Falhou a publicação',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Rascunho => 'gray',
            self::Agendado => 'info',
            self::Publicado => 'success',
            self::Falhou => 'danger',
        };
    }
}
