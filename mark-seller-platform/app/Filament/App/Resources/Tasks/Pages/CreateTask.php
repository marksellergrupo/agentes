<?php

namespace App\Filament\App\Resources\Tasks\Pages;

use App\Domain\Billing\PlanLimitException;
use App\Domain\Tasks\Actions\CreateTask as CreateTaskAction;
use App\Filament\App\Resources\Tasks\TaskResource;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class CreateTask extends CreateRecord
{
    protected static string $resource = TaskResource::class;

    protected static bool $canCreateAnother = false;

    public function getTitle(): string
    {
        return 'Novo pedido';
    }

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(CreateTaskAction::class)->handle(Auth::user(), $data + ['client_id' => Filament::getTenant()->getKey()]);
        } catch (PlanLimitException $e) {
            Notification::make()->title('Não foi possível criar o pedido')->body($e->getMessage())->warning()->persistent()->send();

            throw new Halt;
        }
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Pedido enviado à agência. Os agentes já estão a trabalhar.';
    }

    protected function getRedirectUrl(): string
    {
        return TaskResource::getUrl('view', ['record' => $this->record]);
    }
}
