<?php

namespace App\Domain\Clients;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Papel de uma pessoa numa empresa (coluna role de client_user).
 * A equipa da Mark Seller atribuída a uma empresa fica como "gestor".
 */
enum CompanyRole: string implements HasColor, HasLabel
{
    case Administrador = 'administrador'; // gere a equipa, a assinatura e aprova entregas
    case Membro = 'membro';               // faz pedidos e acompanha-os
    case Gestor = 'gestor';               // equipa Mark Seller atribuída à empresa

    public function getLabel(): string
    {
        return match ($this) {
            self::Administrador => 'Administrador',
            self::Membro => 'Membro',
            self::Gestor => 'Gestor Mark Seller',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Administrador => 'warning',
            self::Membro => 'gray',
            self::Gestor => 'info',
        };
    }

    /** Papéis das pessoas da própria empresa (os que contam para o limite de utilizadores). */
    public static function daEmpresa(): array
    {
        return [self::Administrador->value, self::Membro->value];
    }
}
