<?php

namespace App\Filament\Resources\Clients\Pages;

use App\Domain\Pipelines\PipelineRunner;
use App\Filament\Resources\Clients\ClientResource;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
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
            Action::make('diagnostico')
                ->label('Diagnóstico automático')
                ->icon(Heroicon::OutlinedSparkles)
                ->color('gray')
                ->disabled(fn () => app(PipelineRunner::class)->hasActive($this->record))
                ->requiresConfirmation()
                ->modalDescription('Os agentes estudam o nicho, o mercado, o público e o posicionamento desta empresa, criam o dossiê e propõem o plano de marketing e de mídia. Não conta para os pedidos do pacote.')
                ->action(function () {
                    try {
                        app(PipelineRunner::class)->start($this->record->load('subscription.plan'), PipelineRunner::ONBOARDING, Auth::user());
                        Notification::make()->title('Diagnóstico iniciado')->success()->send();
                    } catch (InvalidArgumentException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                    }
                }),
            EditAction::make(),
        ];
    }
}
