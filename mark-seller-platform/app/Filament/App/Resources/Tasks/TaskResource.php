<?php

namespace App\Filament\App\Resources\Tasks;

use App\Domain\Agents\Models\Agent;
use App\Domain\Billing\Models\Plan;
use App\Domain\Clients\Models\Client;
use App\Domain\Tasks\Models\Task;
use App\Filament\App\Resources\Tasks\Pages\CreateTask;
use App\Filament\App\Resources\Tasks\Pages\ListTasks;
use App\Filament\App\Resources\Tasks\Pages\ViewTask;
use App\Filament\Resources\Tasks\TaskResource as AdminTaskResource;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Pedidos da empresa no portal. A lista e a página do pedido são as mesmas da agência;
 * o formulário não pede cliente (é a própria empresa) e só mostra os agentes do pacote.
 */
class TaskResource extends AdminTaskResource
{
    protected static ?string $slug = 'pedidos';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Novo pedido à agência')
                    ->description('Descreva o que precisa. O Director-Geral distribui o trabalho pelos especialistas e a entrega fica à sua espera para aprovar.')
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
                        Select::make('agent_id')
                            ->label('Quem recebe o pedido')
                            ->options(fn () => self::agentOptions())
                            ->default(function () {
                                $opcoes = self::agentOptions();
                                $dg = Agent::where('code', '01.1')->value('id');

                                return isset($opcoes[$dg]) ? $dg : array_key_first($opcoes);
                            })
                            ->helperText(fn () => isset(self::agentOptions()[Agent::where('code', '01.1')->value('id')])
                                ? 'Na dúvida, deixe o Director-Geral: ele escolhe os especialistas certos.'
                                : 'Escolha o agente da área de que precisa. O Director-Geral, que coordena todas as áreas de uma vez, está no pacote Agência.')
                            ->searchable()
                            ->visible(fn (Get $get) => self::isPedidoLivre($get('workflow')))
                            ->required(fn (Get $get) => self::isPedidoLivre($get('workflow')))
                            ->columnSpanFull(),
                        TextInput::make('title')
                            ->label('Título')
                            ->placeholder('Ex.: Campanha de Natal no Instagram')
                            ->maxLength(120)
                            ->columnSpanFull(),
                        Textarea::make('objective')
                            ->label('1. O que pretende alcançar?')
                            ->placeholder('Ex.: vender mais 30 unidades do produto X em Dezembro.')
                            ->rows(3)
                            ->required()
                            ->columnSpanFull(),
                        Textarea::make('context')
                            ->label('2. Contexto')
                            ->placeholder('Público, orçamento, o que já fez, o que não resultou, restrições…')
                            ->rows(5)
                            ->columnSpanFull(),
                        Textarea::make('expected_deliverable')
                            ->label('3. O que quer receber?')
                            ->placeholder('Ex.: plano de campanha, 3 anúncios e textos para WhatsApp.')
                            ->rows(2)
                            ->columnSpanFull(),
                        TextInput::make('due')
                            ->label('4. Prazo')
                            ->placeholder('Ex.: até sexta-feira'),
                        DatePicker::make('due_date')
                            ->label('Data limite'),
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
                TextColumn::make('agent.name')->label('Responsável')->toggleable(),
                TextColumn::make('status')->label('Estado')->badge(),
                TextColumn::make('requester.name')->label('Pedido por')->toggleable(),
                TextColumn::make('created_at')->label('Criado')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('agent_id')->label('Agente')->options(fn () => self::agentOptions()),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    /** Só os agentes incluídos no pacote da empresa. */
    public static function agentOptions(): array
    {
        $tenant = Filament::getTenant();
        $plan = $tenant instanceof Client ? $tenant->subscription?->plan : null;

        return Agent::with('currentVersion')->where('active', true)->orderBy('code')->get()
            ->filter(fn (Agent $a) => $plan instanceof Plan && $plan->includesAgent($a))
            ->mapWithKeys(fn (Agent $a) => [$a->id => $a->label()])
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
