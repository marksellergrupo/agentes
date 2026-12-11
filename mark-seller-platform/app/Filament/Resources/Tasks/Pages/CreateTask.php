<?php

namespace App\Filament\Resources\Tasks\Pages;

use App\Domain\Tasks\Actions\CreateTask as CreateTaskAction;
use App\Filament\Resources\Tasks\TaskResource;
use Filament\Resources\Pages\CreateRecord;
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
        return app(CreateTaskAction::class)->handle(Auth::user(), $data);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Pedido criado e posto na fila dos agentes.';
    }

    protected function getRedirectUrl(): string
    {
        return TaskResource::getUrl('view', ['record' => $this->record]);
    }
}
