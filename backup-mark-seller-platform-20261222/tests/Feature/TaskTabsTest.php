<?php

use App\Domain\Clients\Role;

// As abas da lista de pedidos filtram a query da tabela. O Filament injecta-a
// pelo nome do parâmetro ($query); com outro nome recebia um Builder vazio e dava erro 500.
it('abre todas as abas da lista de pedidos', function (string $aba) {
    prepararPlataforma();

    $this->actingAs(utilizador(Role::Direccao))
        ->get("/admin/tasks?tab={$aba}")
        ->assertOk();
})->with(['todos', 'aprovacao', 'curso', 'aprovados', 'problemas']);
