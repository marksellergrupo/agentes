<?php

namespace App\Filament\Concerns;

use App\Domain\Clients\Models\Client;
use App\Domain\Workflows\SocialPublisher;
use App\Infrastructure\Social\ZernioClient;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use Throwable;

/**
 * Ligar as redes sociais de uma empresa (Instagram, Facebook…) através do Zernio.
 * Usado no portal da empresa e no admin (a Mark Seller liga as redes em nome da empresa).
 */
trait ManagesSocialAccounts
{
    /** Parâmetros que o Zernio acrescenta ao voltar da autorização. */
    #[Url]
    public ?string $connected = null;

    #[Url]
    public ?string $error = null;

    public ?string $erroLista = null;

    abstract protected function empresaDasRedes(): Client;

    abstract protected function voltarDasRedes(): string;

    protected function avisarRegressoDasRedes(): void
    {
        if ($this->connected) {
            Notification::make()->title((ZernioClient::PLATAFORMAS[$this->connected] ?? ucfirst($this->connected)).' ligado com sucesso.')->success()->send();
        } elseif ($this->error) {
            Notification::make()->title('Não foi possível ligar a conta')->body($this->error)->danger()->send();
        }
        $this->connected = $this->error = null;
    }

    public function configured(): bool
    {
        return app(SocialPublisher::class)->configured();
    }

    /** @return list<array{id: string, platform: string, username: ?string, nome: ?string}> */
    public function getContas(): array
    {
        try {
            return app(SocialPublisher::class)->accounts($this->empresaDasRedes());
        } catch (Throwable $e) {
            $this->erroLista = $e->getMessage();

            return [];
        }
    }

    /** @return array<string, string> */
    public function getPlataformas(): array
    {
        return ZernioClient::PLATAFORMAS;
    }

    public function ligarAction(): Action
    {
        return Action::make('ligar')
            ->label(fn (array $arguments) => 'Ligar '.(ZernioClient::PLATAFORMAS[$arguments['rede'] ?? ''] ?? 'rede'))
            ->icon(Heroicon::OutlinedLink)
            ->color('gray')
            ->disabled(fn () => ! $this->configured())
            ->action(function (array $arguments) {
                try {
                    $url = app(SocialPublisher::class)->connectUrl($this->empresaDasRedes(), $arguments['rede'], $this->voltarDasRedes());
                } catch (Throwable $e) {
                    Notification::make()->title('Não foi possível iniciar a ligação')->body($e->getMessage())->danger()->send();

                    return;
                }

                $this->redirect($url);
            });
    }
}
