<?php

namespace App\Filament\Resources\Agents;

use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentArea;
use App\Domain\Agents\Services\AgentRegistry;
use App\Domain\Agents\Services\PromptBuilder;
use App\Filament\Resources\Agents\Pages\ListAgents;
use App\Filament\Resources\Agents\Pages\ViewAgent;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * Catálogo dos agentes. As fichas editam-se em agents/*.yaml e entram com `php artisan agents:sync`
 * (cada alteração cria uma versão nova). No painel só se activa/desactiva.
 */
class AgentResource extends Resource
{
    protected static ?string $model = Agent::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCpuChip;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $modelLabel = 'agente';

    protected static ?string $pluralModelLabel = 'agentes';

    protected static ?int $navigationSort = 4;

    private const TOOL_LABELS = ['delegate_task' => 'Delega', 'web_search' => 'Pesquisa web'];

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Ficha')
                    ->columnSpan(2)
                    ->schema([
                        TextEntry::make('currentVersion.definition.mission')->label('Missão'),
                        TextEntry::make('currentVersion.definition.responsibilities')->label('Responsabilidades')->listWithLineBreaks()->bulleted(),
                        TextEntry::make('currentVersion.definition.deliverables')->label('Entregas')->listWithLineBreaks()->bulleted(),
                        TextEntry::make('currentVersion.definition.instructions')->label('Como trabalha')->listWithLineBreaks()->bulleted()
                            ->placeholder('Ficha padrão (ainda não detalhada).'),
                        TextEntry::make('currentVersion.definition.limits')->label('Limites')->listWithLineBreaks()->bulleted()->placeholder('-'),
                        TextEntry::make('currentVersion.definition.output_format')->label('Formato de resposta')
                            ->placeholder('Formato padrão.')
                            ->formatStateUsing(fn (?string $state) => $state ? nl2br(e($state)) : null)->html(),
                    ]),
                Section::make('Configuração')
                    ->columnSpan(1)
                    ->schema([
                        TextEntry::make('code')->label('Código'),
                        TextEntry::make('area.name')->label('Área')
                            ->formatStateUsing(fn (Agent $record) => $record->area->label()),
                        TextEntry::make('phase')->label('Fase')->formatStateUsing(fn ($state, Agent $record) => "Fase {$state}".($record->priority ? ' · prioritário ★' : '')),
                        TextEntry::make('currentVersion.allowed_tools')->label('Ferramentas')->badge()
                            ->formatStateUsing(fn (string $state) => self::TOOL_LABELS[$state] ?? $state)
                            ->placeholder('Nenhuma'),
                        TextEntry::make('currentVersion.definition.coordinates')->label('Equipa')
                            ->formatStateUsing(fn (?string $state) => match (true) {
                                $state === '*' => 'Todos os agentes',
                                str_starts_with((string) $state, 'area:') => 'A sua área ('.substr($state, 5).')',
                                default => '-',
                            })->placeholder('Não delega'),
                        TextEntry::make('currentVersion.model')->label('Modelo')->placeholder(config('agents.model').' (por omissão)'),
                        TextEntry::make('currentVersion.version')->label('Versão em vigor')->prefix('v'),
                        TextEntry::make('active')->label('Activo')->badge()
                            ->formatStateUsing(fn (bool $state) => $state ? 'Sim' : 'Não')
                            ->color(fn (bool $state) => $state ? 'success' : 'gray'),
                    ]),
                Section::make('Prompt de sistema')
                    ->description('Gerado a partir da ficha em vigor, tal como o agente o recebe.')
                    ->columnSpanFull()
                    ->collapsible()
                    ->collapsed()
                    ->schema([
                        TextEntry::make('prompt')
                            ->hiddenLabel()
                            ->state(fn (Agent $record) => self::systemPrompt($record))
                            ->formatStateUsing(fn (string $state) => '<pre style="white-space:pre-wrap;font-size:12px">'.e($state).'</pre>')
                            ->html()
                            ->copyable(),
                    ]),
                Section::make('Versões')
                    ->columnSpanFull()
                    ->collapsible()
                    ->collapsed()
                    ->schema([
                        RepeatableEntry::make('versions')
                            ->hiddenLabel()
                            ->columns(4)
                            ->schema([
                                TextEntry::make('version')->label('Versão')->prefix('v'),
                                TextEntry::make('source')->label('Origem'),
                                TextEntry::make('created_at')->label('Criada')->dateTime('d/m/Y H:i'),
                                TextEntry::make('hash')->label('Hash')->limit(12),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->paginated([25, 50, 100])
            ->defaultPaginationPageOption(100)
            ->columns([
                TextColumn::make('code')->label('Código')->sortable()->searchable(),
                TextColumn::make('name')->label('Agente')->searchable()->wrap(),
                TextColumn::make('area.name')->label('Área')->toggleable(),
                TextColumn::make('phase')->label('Fase')->sortable()->alignCenter(),
                IconColumn::make('priority')->label('★')->boolean()->trueIcon(Heroicon::Star)->falseIcon(null)->alignCenter(),
                TextColumn::make('currentVersion.allowed_tools')->label('Ferramentas')->badge()
                    ->formatStateUsing(fn (string $state) => self::TOOL_LABELS[$state] ?? $state),
                TextColumn::make('currentVersion.version')->label('Versão')->prefix('v')->alignCenter(),
                TextColumn::make('tasks_count')->label('Tarefas')->counts('tasks')->sortable()->alignCenter(),
                ToggleColumn::make('active')->label('Activo')
                    ->disabled(fn () => ! Auth::user()?->isDireccao()),
            ])
            ->filters([
                SelectFilter::make('area_code')->label('Área')
                    ->options(fn () => AgentArea::orderBy('code')->get()->mapWithKeys(fn (AgentArea $a) => [$a->code => $a->label()])),
                SelectFilter::make('phase')->label('Fase')->options([1 => 'Fase 1', 2 => 'Fase 2', 3 => 'Fase 3', 4 => 'Fase 4']),
                TernaryFilter::make('priority')->label('Prioritários'),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    private static function systemPrompt(Agent $agent): string
    {
        if (! $agent->active) {
            return 'Agente inactivo.';
        }

        try {
            $registry = app(AgentRegistry::class);
            $canDelegate = $registry->subordinates($agent->code) !== [];

            return app(PromptBuilder::class)->system($agent->code, $canDelegate);
        } catch (Throwable $e) {
            return 'Não foi possível gerar o prompt: '.$e->getMessage();
        }
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAgents::route('/'),
            'view' => ViewAgent::route('/{record}'),
        ];
    }
}
