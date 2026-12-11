<?php

namespace App\Filament\Resources\Tasks\Pages;

use App\Domain\Approvals\Actions\DecideDeliverable;
use App\Domain\Approvals\ApprovalDecision;
use App\Domain\Tasks\Actions\RetryTask;
use App\Domain\Tasks\Models\Task;
use App\Filament\Resources\Tasks\TaskResource;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * @property Task $record
 */
class ViewTask extends ViewRecord
{
    protected static string $resource = TaskResource::class;

    public function getTitle(): string
    {
        return "#{$this->record->id} · {$this->record->title}";
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('aprovar')
                ->label('Aprovar')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->visible(fn () => Gate::allows('decide', $this->record))
                ->requiresConfirmation()
                ->modalDescription('A entrega fica aprovada e registada em seu nome. A execução externa (enviar, publicar, lançar) continua a ser feita pela equipa.')
                ->schema([
                    Textarea::make('comment')->label('Comentário (opcional)')->rows(2),
                ])
                ->action(fn (array $data) => $this->decidir(ApprovalDecision::Aprovado, $data['comment'] ?? null, 'Entrega aprovada.')),

            Action::make('alteracoes')
                ->label('Pedir alterações')
                ->icon(Heroicon::OutlinedPencilSquare)
                ->color('warning')
                ->visible(fn () => Gate::allows('decide', $this->record))
                ->modalDescription('O agente volta a trabalhar com a versão actual e os seus comentários, e produz uma nova versão.')
                ->schema([
                    Textarea::make('comment')->label('Alterações pretendidas')->rows(5)->required(),
                ])
                ->action(fn (array $data) => $this->decidir(ApprovalDecision::Alteracoes, $data['comment'], 'Alterações pedidas. O agente está a preparar a nova versão.')),

            Action::make('rejeitar')
                ->label('Rejeitar')
                ->icon(Heroicon::OutlinedXCircle)
                ->color('danger')
                ->visible(fn () => Gate::allows('decide', $this->record))
                ->requiresConfirmation()
                ->schema([
                    Textarea::make('comment')->label('Motivo')->rows(3),
                ])
                ->action(fn (array $data) => $this->decidir(ApprovalDecision::Rejeitado, $data['comment'] ?? null, 'Entrega rejeitada.')),

            Action::make('repetir')
                ->label('Repetir')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->visible(fn () => Gate::allows('retry', $this->record))
                ->requiresConfirmation()
                ->modalDescription('O pedido volta para a fila e os agentes começam de novo.')
                ->action(function () {
                    app(RetryTask::class)->handle(Auth::user(), $this->record);
                    Notification::make()->title('Pedido de novo na fila.')->success()->send();
                }),

            ActionGroup::make([
                DeleteAction::make(),
            ]),
        ];
    }

    private function decidir(ApprovalDecision $decisao, ?string $comentario, string $mensagem): void
    {
        app(DecideDeliverable::class)->handle(Auth::user(), $this->record, $decisao, $comentario);

        $this->record->refresh();

        Notification::make()->title($mensagem)->success()->send();
    }
}
