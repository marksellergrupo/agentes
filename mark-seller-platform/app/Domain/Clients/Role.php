<?php

namespace App\Domain\Clients;

/**
 * Papéis globais da equipa Mark Seller (Spatie Permission). Dão acesso ao /admin.
 * As pessoas das empresas clientes não têm papel global: o papel delas está em cada
 * empresa (ver CompanyRole).
 */
enum Role: string
{
    case Direccao = 'direccao';        // gere a plataforma: empresas, pacotes, pagamentos, agentes, equipa
    case GestorConta = 'gestor_conta'; // acompanha as empresas que lhe estão atribuídas

    public function label(): string
    {
        return match ($this) {
            self::Direccao => 'Direcção (administrador da plataforma)',
            self::GestorConta => 'Gestor de conta',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        $opcoes = [];
        foreach (self::cases() as $r) {
            $opcoes[$r->value] = $r->label();
        }

        return $opcoes;
    }
}
