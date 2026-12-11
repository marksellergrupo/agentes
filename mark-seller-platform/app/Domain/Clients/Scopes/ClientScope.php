<?php

namespace App\Domain\Clients\Scopes;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Isolamento por cliente: um utilizador que não seja da direcção só vê
 * os registos dos clientes que lhe estão atribuídos.
 *
 * Sem utilizador autenticado (jobs, comandos, testes de sistema) não filtra:
 * o código de sistema trabalha sempre a partir de uma tarefa já autorizada.
 *
 * $coluna: 'client_id' para tabelas com a coluna; 'relation:task' para filtrar
 * através de uma relação que já tem este scope.
 */
final class ClientScope implements Scope
{
    public function __construct(private string $coluna = 'client_id')
    {
    }

    public function apply(Builder $builder, Model $model): void
    {
        $user = Auth::user();

        if (! $user instanceof User || $user->isDireccao()) {
            return;
        }

        if (str_starts_with($this->coluna, 'relation:')) {
            $builder->whereHas(substr($this->coluna, 9));

            return;
        }

        $builder->whereIn($model->qualifyColumn($this->coluna), $user->accessibleClientIds());
    }
}
