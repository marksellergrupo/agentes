<?php

namespace App\Filament\Resources\Clients\Pages;

use App\Filament\Resources\Clients\ClientResource;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Resources\Pages\ViewRecord;

class ViewClient extends ViewRecord
{
    protected static string $resource = ClientResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('redes')
                ->label('Redes sociais')
                ->icon(Heroicon::OutlinedShare)
                ->color('primary')
                ->url(fn () => ClientResource::getUrl('redes', ['record' => $this->record])),
            EditAction::make(),
        ];
    }
}
