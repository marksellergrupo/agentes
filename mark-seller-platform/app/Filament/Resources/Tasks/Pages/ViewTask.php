<?php

namespace App\Filament\Resources\Tasks\Pages;

use App\Domain\Approvals\Actions\DecideDeliverable;
use App\Domain\Approvals\ApprovalDecision;
use App\Domain\Tasks\Actions\RetryTask;
use App\Domain\Tasks\Enums\TaskStatus;
use App\Domain\Tasks\Models\Task;
use App\Domain\Workflows\Enums\SocialPostStatus;
use App\Domain\Workflows\SocialPublisher;
use App\Domain\Workflows\WorkflowRunner;
use App\Filament\Resources\Tasks\TaskResource;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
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
            $this->publicarAction('aprovar_publicar', aprovarPrimeiro: true),
            $this->publicarAction('publicar', aprovarPrimeiro: false),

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

            Action::make('gerar_arte')
                ->label(fn () => $this->record->latestAsset ? 'Gerar outra arte' : 'Gerar a arte')
                ->icon(Heroicon::OutlinedPhoto)
                ->color('gray')
                ->visible(fn () => filled($this->record->workflow)
                    && ! in_array($this->record->status, [TaskStatus::Pendente, TaskStatus::EmExecucao], true)
                    && ! in_array($this->record->socialPost?->status, [SocialPostStatus::Publicado, SocialPostStatus::Agendado], true)
                    && Auth::user()->canApproveFor($this->record->client_id))
                ->requiresConfirmation()
                ->modalDescription('Cria a imagem a partir da descrição do Design, sem voltar a correr os agentes (custo aproximado: 0,04 USD).')
                ->action(function () {
                    try {
                        app(WorkflowRunner::class)->regenerateArt($this->record);
                    } catch (\Throwable $e) {
                        Notification::make()->title('A arte não foi gerada')->body($e->getMessage())->danger()->persistent()->send();

                        return;
                    }
                    $this->record->refresh();
                    Notification::make()->title('Arte gerada.')->success()->send();
                }),

            ActionGroup::make([
                Action::make('descarregar_arte')
                    ->label('Descarregar arte')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->visible(fn () => $this->record->latestAsset !== null)
                    ->url(fn () => $this->record->latestAsset?->url(download: true), shouldOpenInNewTab: true),
                Action::make('copiar_legenda')
                    ->label('Ver legenda para copiar')
                    ->icon(Heroicon::OutlinedClipboardDocument)
                    ->visible(fn () => $this->record->socialPost !== null)
                    ->modalHeading('Legenda do post')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Fechar')
                    ->schema([
                        Textarea::make('texto')->hiddenLabel()->rows(12)->readOnly()
                            ->default(fn () => $this->record->socialPost?->fullText()),
                    ]),
                DeleteAction::make(),
            ]),
        ];
    }

    /**
     * Publicar o post nas redes da empresa (Zernio). "Aprovar e publicar" aprova a entrega primeiro.
     */
    private function publicarAction(string $nome, bool $aprovarPrimeiro): Action
    {
        $publisher = app(SocialPublisher::class);

        return Action::make($nome)
            ->label($aprovarPrimeiro ? 'Aprovar e publicar' : 'Publicar nas redes')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->color('primary')
            ->visible(function () use ($aprovarPrimeiro) {
                $post = $this->record->socialPost;
                if ($post === null || ! in_array($post->status, [SocialPostStatus::Rascunho, SocialPostStatus::Falhou], true)) {
                    return false;
                }

                return $aprovarPrimeiro
                    ? Gate::allows('decide', $this->record)
                    : $this->record->status === TaskStatus::Aprovada && Auth::user()->canApproveFor($this->record->client_id);
            })
            ->modalHeading($aprovarPrimeiro ? 'Aprovar e publicar o post' : 'Publicar o post')
            ->modalDescription(function () use ($publisher) {
                if ($this->record->client === null) {
                    return 'Pedido interno: não há redes de empresa ligadas.';
                }
                if (! $publisher->configured($this->record->client)) {
                    return 'A publicação automática ainda não está activa (falta a chave do Zernio da Mark Seller). Pode aprovar e depois descarregar a arte e copiar a legenda.';
                }

                return $publisher->accountOptions($this->record->client) === []
                    ? 'A empresa ainda não ligou nenhuma rede social. O administrador da empresa liga-as no portal, na página "Redes sociais".'
                    : 'Escolha as contas e quando publicar. O texto pode ser ajustado antes de sair.';
            })
            ->modalSubmitActionLabel('Publicar')
            ->schema([
                CheckboxList::make('contas')
                    ->label('Publicar em')
                    ->options(fn () => $this->record->client ? $publisher->accountOptions($this->record->client) : [])
                    ->default(fn () => array_keys($this->record->client ? $publisher->accountOptions($this->record->client) : []))
                    ->required()
                    ->columns(2),
                Radio::make('quando')
                    ->label('Quando')
                    ->options(['agora' => 'Publicar agora', 'agendar' => 'Agendar'])
                    ->default('agora')
                    ->inline()
                    ->live(),
                DateTimePicker::make('data')
                    ->label('Data e hora (hora de Luanda)')
                    ->seconds(false)
                    ->minDate(now())
                    ->helperText(fn () => $this->record->socialPost?->suggested_time ? 'Sugestão do Gestor de Redes Sociais: '.$this->record->socialPost->suggested_time : null)
                    ->visible(fn (Get $get) => $get('quando') === 'agendar')
                    ->required(fn (Get $get) => $get('quando') === 'agendar'),
                Textarea::make('legenda')
                    ->label('Texto do post (legenda e hashtags)')
                    ->rows(9)
                    ->default(fn () => $this->record->socialPost?->fullText())
                    ->helperText('Substitua tudo o que estiver marcado [A CONFIRMAR] (condições, contactos, preços) antes de publicar.')
                    ->notRegex('/\[\s*A CONFIRMAR/iu')
                    ->validationMessages(['not_regex' => 'Ainda há marcadores [A CONFIRMAR] no texto.'])
                    ->required(),
            ])
            ->action(function (array $data, Action $action) use ($aprovarPrimeiro, $publisher) {
                $user = Auth::user();

                if ($aprovarPrimeiro) {
                    app(DecideDeliverable::class)->handle($user, $this->record, ApprovalDecision::Aprovado, 'Aprovado para publicar.');
                    $this->record->refresh();
                }

                $post = $this->record->socialPost;
                $quando = $data['quando'] === 'agendar' ? Carbon::parse($data['data'], config('services.zernio.timezone')) : null;
                $alterado = trim($data['legenda']) !== $post->fullText() ? $data['legenda'] : null;

                try {
                    $publisher->publish($post, $user, array_values($data['contas']), $quando, $alterado);
                } catch (\Throwable $e) {
                    Notification::make()->title($aprovarPrimeiro ? 'Entrega aprovada, mas a publicação falhou' : 'A publicação falhou')
                        ->body($e->getMessage())->danger()->persistent()->send();
                    $this->record->refresh();
                    $action->halt();
                }

                $this->record->refresh();
                Notification::make()->title($quando ? 'Post agendado para '.$quando->format('d/m/Y H:i') : 'Post publicado nas redes sociais.')->success()->send();
            });
    }

    private function decidir(ApprovalDecision $decisao, ?string $comentario, string $mensagem): void
    {
        app(DecideDeliverable::class)->handle(Auth::user(), $this->record, $decisao, $comentario);

        $this->record->refresh();

        Notification::make()->title($mensagem)->success()->send();
    }
}
