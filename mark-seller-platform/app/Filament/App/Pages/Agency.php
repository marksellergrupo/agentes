<?php

namespace App\Filament\App\Pages;

use App\Domain\Clients\Models\Client;
use App\Domain\Pipelines\Models\ClientBrief;
use App\Domain\Pipelines\Models\PipelineRun;
use App\Domain\Pipelines\PipelineRunner;
use App\Filament\App\Resources\Tasks\TaskResource;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

/**
 * "A sua agência": o que os agentes estão a fazer pela empresa (diagnóstico e estratégia)
 * e o dossiê do cliente que todos os agentes usam.
 */
class Agency extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static ?string $navigationLabel = 'A sua agência';

    protected static ?string $title = 'A sua agência';

    protected static ?string $slug = 'agencia';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.app.pages.agency';

    public static function canAccess(): bool
    {
        $tenant = Filament::getTenant();

        return Auth::user() instanceof User && $tenant instanceof Client && Auth::user()->canAccessClient($tenant->id);
    }

    public function getEmpresa(): Client
    {
        /** @var Client $c */
        $c = Filament::getTenant();

        return $c;
    }

    public function getRun(): ?PipelineRun
    {
        return PipelineRun::where('client_id', $this->getEmpresa()->id)
            ->where('pipeline', PipelineRunner::ONBOARDING)
            ->with('steps.task')
            ->latest('id')
            ->first();
    }

    public function getDossie(): ?ClientBrief
    {
        return ClientBrief::where('client_id', $this->getEmpresa()->id)->orderByDesc('version')->first();
    }

    public function getBloqueio(): ?string
    {
        return app(PipelineRunner::class)->blockReason($this->getEmpresa()->load('subscription.plan'));
    }

    public function taskUrl(?int $taskId): ?string
    {
        return $taskId ? TaskResource::getUrl('view', ['record' => $taskId]) : null;
    }

    /** Começar (ou refazer) o diagnóstico. Só o administrador da empresa. */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('diagnostico')
                ->label(fn () => $this->getRun() ? 'Refazer diagnóstico' : 'Começar diagnóstico')
                ->icon(Heroicon::OutlinedArrowPath)
                ->visible(fn () => Auth::user()->canManageCompany($this->getEmpresa()->id))
                ->disabled(fn () => app(PipelineRunner::class)->hasActive($this->getEmpresa()))
                ->requiresConfirmation()
                ->modalDescription('Os agentes voltam a estudar o mercado, o público e o posicionamento a partir do perfil actual da empresa, e criam uma nova versão do dossiê e do plano. Não conta para os pedidos do pacote.')
                ->action(function () {
                    try {
                        app(PipelineRunner::class)->start($this->getEmpresa()->load('subscription.plan'), PipelineRunner::ONBOARDING, Auth::user());
                        Notification::make()->title('A agência começou o diagnóstico')->success()->send();
                    } catch (InvalidArgumentException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                    }
                }),
        ];
    }
}
