<?php

namespace App\Domain\Clients;

/** Papéis da equipa (Spatie Permission). */
enum Role: string
{
    case Direccao = 'direccao';        // vê tudo, aprova tudo, gere agentes e utilizadores
    case GestorConta = 'gestor_conta'; // vê e aprova os clientes que lhe estão atribuídos
    case Operador = 'operador';        // cria pedidos nos seus clientes; não aprova
    case Cliente = 'cliente';          // reservado para o portal do cliente (fase 4)

    public function label(): string
    {
        return match ($this) {
            self::Direccao => 'Direcção',
            self::GestorConta => 'Gestor de conta',
            self::Operador => 'Operador',
            self::Cliente => 'Cliente',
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
