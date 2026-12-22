<?php

namespace App\Filament\Resources\Agents\Pages;

use App\Filament\Resources\Agents\AgentResource;
use Filament\Resources\Pages\ListRecords;

class ListAgents extends ListRecords
{
    protected static string $resource = AgentResource::class;

    public function getSubheading(): ?string
    {
        return 'As fichas editam-se nos ficheiros agents/*.yaml e entram com `php artisan agents:sync`. Cada alteração cria uma versão nova.';
    }
}
