<?php

namespace App\Filament\Resources\Tasks;

use App\Domain\Agents\Models\Agent;
use App\Domain\Tasks\Enums\TaskStatus;
use App\Domain\Tasks\Models\Task;
use App\Filament\Resources\Tasks\Pages\CreateTask;
use App\Filament\Resources\Tasks\Pages\ListTasks;
use App\Filament\Resources\Tasks\Pages\ViewTask;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class TaskResource extends Resource
{
    protected static ?string $model = Task::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxStack;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $modelLabel = 'pedido';

    protected static ?string $pluralModelLabel = 'pedidos';

    protected static ?int $navigationSort = 1;

    /** A lista mostra só os pedidos (tarefas raiz); as subtarefas vêem-se dentro de cada pedido. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereNull('parent_task_id');
    }

    public static function getNavigationBadge(): ?string
    {
        $n = static::getEloquentQuery()->where('status', TaskStatus::AguardaAprovacao)->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Aguardam aprovação';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Pedido')
                    ->description('Entra pelo agente escolhido (por omissão o Director-Geral, que distribui pelas áreas). Nada sai para o exterior: a entrega fica para validação.')
                    ->columns(2)
                    ->schema([
                        Radio::make('workflow')
                            ->label('Tipo de pedido')
                            ->options(fn () => self::workflowOptions())
                            ->descriptions(fn () => self::workflowDescriptions())
                            ->default('livre')
                            ->live()
                            ->required()
                            ->columnSpanFull(),
                        Select::make('client_id')
                            ->label('Cliente')
                            ->relationship('client', 'name')
                            ->searchable()
                            ->preload()
                            ->required(fn () => ! Auth::user()?->isDireccao())
                            ->helperText(fn () => Auth::user()?->isDireccao() ? 'Deixe vazio para um pedido interno da agência.' : null),
                        Select::make('agent_id')
                            ->label('Agente responsável')
                            ->options(fn () => self::agentOptions())
                            ->default(fn () => Agent::where('code', '01.1')->value('id'))
                            ->searchable()
                            ->visible(fn (Get $get) => self::isPedidoLivre($get('workflow')))
                            ->required(fn (Get $get) => self::isPedidoLivre($get('workflow'))),
                        TextInput::make('title')
                            ->label('Título')
                            ->placeholder('Ex.: Campanha de captação para armazéns')
                            ->maxLength(120)
                            ->columnSpanFull(),
                        Textarea::make('objective')
                            ->label('1. Objectivo')
                            ->placeholder('O que se pretende alcançar.')
                            ->rows(3)
                            ->required()
                            ->columnSpanFull(),
                        Textarea::make('context')
                            ->label('2. Contexto')
                            ->placeholder('Situação, dados disponíveis, restrições, público, orçamento informado…')
                            ->rows(5)
                            ->columnSpanFull(),
                        Textarea::make('expected_deliverable')
                            ->label('3. Entrega esperada')
                            ->placeholder('Ex.: plano de campanha, três propostas de anúncios e sequência de WhatsApp.')
                            ->rows(2)
                            ->columnSpanFull(),
                        TextInput::make('due')
                            ->label('4. Prazo')
                            ->placeholder('Ex.: até sexta-feira'),
                        DatePicker::make('due_date')
                            ->label('Data limite'),
                        TextInput::make('validation')
                            ->label('5. Validação')
                            ->placeholder('Quem valida (ex.: Gestor de conta)')
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Entrega')
                    ->columnSpan(2)
                    ->poll(fn (Task $record) => in_array($record->status, [TaskStatus::Pendente, TaskStatus::EmExecucao], true) ? '5s' : null)
                    ->schema([
                        ImageEntry::make('arte')
                            ->label(fn (Task $record) => $record->socialPost ? 'Arte do post' : 'Arte')
                            ->state(fn (Task $record) => $record->latestAsset?->url())
                            ->checkFileExistence(false)
                            ->imageHeight(440)
                            ->extraImgAttributes(['style' => 'border-radius:18px;box-shadow:0 18px 40px -18px rgba(0,0,0,.45)', 'alt' => 'Arte gerada pelos agentes'])
                            ->url(fn (Task $record) => $record->latestAsset?->url(), shouldOpenInNewTab: true)
                            ->visible(fn (Task $record) => $record->latestAsset !== null),
                        TextEntry::make('estado_post')
                            ->label('Redes sociais')
                            ->badge()
                            ->state(fn (Task $record) => $record->socialPost?->status)
                            ->helperText(fn (Task $record) => match (true) {
                                $record->socialPost?->error !== null => $record->socialPost->error,
                                $record->socialPost?->scheduled_for !== null => 'Agendado para '.$record->socialPost->scheduled_for->format('d/m/Y H:i'),
                                $record->socialPost?->published_at !== null => 'Publicado em '.$record->socialPost->published_at->format('d/m/Y H:i')
                                    .($record->socialPost->publisher ? ' por '.$record->socialPost->publisher->name : ''),
                                default => 'Depois de aprovar, use o botão Publicar.',
                            })
                            ->visible(fn (Task $record) => $record->socialPost !== null),
                        TextEntry::make('estado_execucao')
                            ->hiddenLabel()
                            ->state(fn (Task $record) => match ($record->status) {
                                TaskStatus::Pendente => 'Na fila: o pedido vai começar dentro de instantes.',
                                TaskStatus::EmExecucao => 'Os agentes estão a trabalhar. Um pedido ao Director-Geral pode demorar alguns minutos; esta página actualiza sozinha.',
                                default => null,
                            })
                            ->visible(fn (Task $record) => in_array($record->status, [TaskStatus::Pendente, TaskStatus::EmExecucao], true))
                            ->color('info'),
                        TextEntry::make('error')
                            ->label('Erro')
                            ->color('danger')
                            ->visible(fn (Task $record) => filled($record->error)),
                        TextEntry::make('latestDeliverable.version')
                            ->label('Versão')
                            ->formatStateUsing(fn ($state, Task $record) => "v{$state} · ".$record->latestDeliverable?->status?->getLabel())
                            ->visible(fn (Task $record) => $record->latestDeliverable !== null),
                        TextEntry::make('latestDeliverable.content')
                            ->hiddenLabel()
                            ->markdown()
                            ->prose()
                            ->copyable()
                            ->visible(fn (Task $record) => $record->latestDeliverable !== null),
                    ]),
                Grid::make(1)
                    ->columnSpan(1)
                    ->schema([
                        Section::make('Estado')
                            ->poll(fn (Task $record) => in_array($record->status, [TaskStatus::Pendente, TaskStatus::EmExecucao], true) ? '5s' : null)
                            ->schema([
                                TextEntry::make('status')->label('Estado')->badge(),
                                TextEntry::make('workflow')->label('Fluxo')
                                    ->formatStateUsing(fn (Task $record) => $record->workflowName())
                                    ->visible(fn (Task $record) => filled($record->workflow)),
                                TextEntry::make('client.name')->label('Cliente')->placeholder('Interno (Mark Seller)'),
                                TextEntry::make('agent.name')->label('Responsável')
                                    ->formatStateUsing(fn (Task $record) => $record->agent->label()),
                                TextEntry::make('requester.name')->label('Pedido por')->placeholder('-'),
                                TextEntry::make('created_at')->label('Criado')->dateTime('d/m/Y H:i'),
                                TextEntry::make('due')->label('Prazo')->placeholder('Não definido'),
                                TextEntry::make('cost_usd')->label('Custo estimado')
                                    ->formatStateUsing(fn ($state, Task $record) => '$ '.number_format((float) $state, 2).' · '.number_format($record->input_tokens + $record->output_tokens, 0, ',', ' ').' tokens'),
                            ]),
                        Section::make('Pedido original')
                            ->collapsible()
                            ->collapsed()
                            ->schema([
                                TextEntry::make('objective')->label('Objectivo'),
                                TextEntry::make('context')->label('Contexto')->placeholder('-'),
                                TextEntry::make('expected_deliverable')->label('Entrega esperada')->placeholder('-'),
                                TextEntry::make('validation')->label('Validação')->placeholder('-'),
                            ]),
                    ]),
                Section::make(fn (Task $record) => $record->workflow ? 'Passos do fluxo' : 'Delegações')
                    ->description(fn (Task $record) => $record->workflow
                        ? 'Cada agente trabalhou a partir do que os anteriores entregaram.'
                        : 'Subtarefas distribuídas pelo coordenador, com a entrega de cada agente.')
                    ->columnSpanFull()
                    ->collapsible()
                    ->visible(fn (Task $record) => $record->descendants()->exists())
                    ->schema([
                        RepeatableEntry::make('descendants')
                            ->hiddenLabel()
                            ->schema([
                                Grid::make(4)->schema([
                                    TextEntry::make('agent.name')->label('Agente')
                                        ->formatStateUsing(fn (Task $record) => str_repeat('↳ ', max(0, $record->level - 1)).$record->agent->label()),
                                    TextEntry::make('title')->label('Objectivo')->columnSpan(2),
                                    TextEntry::make('status')->label('Estado')->badge(),
                                ]),
                                Section::make('Entrega')
                                    ->compact()
                                    ->collapsible()
                                    ->collapsed()
                                    ->schema([
                                        TextEntry::make('latestDeliverable.content')->hiddenLabel()->markdown()->prose()
                                            ->placeholder('Sem entrega.'),
                                        TextEntry::make('error')->label('Erro')->color('danger')
                                            ->visible(fn (Task $record) => filled($record->error)),
                                    ]),
                            ]),
                    ]),
                Section::make('Histórico de validação')
                    ->columnSpanFull()
                    ->collapsible()
                    ->visible(fn (Task $record) => $record->approvals()->exists())
                    ->schema([
                        RepeatableEntry::make('approvals')
                            ->hiddenLabel()
                            ->columns(4)
                            ->schema([
                                TextEntry::make('decision')->label('Decisão')->badge(),
                                TextEntry::make('approver.name')->label('Por'),
                                TextEntry::make('created_at')->label('Em')->dateTime('d/m/Y H:i'),
                                TextEntry::make('comment')->label('Comentário')->placeholder('-'),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->poll('10s')
            ->columns([
                TextColumn::make('id')->label('#')->sortable(),
                TextColumn::make('title')->label('Pedido')->searchable()->limit(60)->wrap(),
                TextColumn::make('client.name')->label('Cliente')->placeholder('Interno')->sortable(),
                TextColumn::make('agent.code')->label('Agente')
                    ->tooltip(fn (Task $record) => $record->agent->name),
                TextColumn::make('status')->label('Estado')->badge(),
                TextColumn::make('requester.name')->label('Pedido por')->toggleable(),
                TextColumn::make('cost_usd')->label('Custo')->money('USD')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Criado')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('client_id')->label('Cliente')->relationship('client', 'name'),
                SelectFilter::make('agent_id')->label('Agente')->options(fn () => self::agentOptions()),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    /** @return array<string, string> */
    public static function workflowOptions(): array
    {
        return ['livre' => 'Pedido livre: o agente escolhido decide e distribui o trabalho']
            + collect(config('workflows', []))->map(fn (array $f) => 'Fluxo: '.$f['nome'])->all();
    }

    /** @return array<string, string> */
    public static function workflowDescriptions(): array
    {
        return collect(config('workflows', []))->map(function (array $f) {
            $passos = collect($f['passos'])->map(fn (array $p) => $p['titulo'].' ('.Agent::where('code', $p['agente'])->value('name').')')->implode(' → ');

            return $f['descricao'].' Passos: '.$passos.'.';
        })->all();
    }

    public static function isPedidoLivre(?string $workflow): bool
    {
        return blank($workflow) || $workflow === 'livre';
    }

    /** @return array<int, string> */
    public static function agentOptions(): array
    {
        return Agent::query()->where('active', true)->orderBy('code')->get()
            ->mapWithKeys(fn (Agent $a) => [$a->id => $a->label().($a->priority ? ' ★' : '')])
            ->all();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTasks::route('/'),
            'create' => CreateTask::route('/create'),
            'view' => ViewTask::route('/{record}'),
        ];
    }
}
