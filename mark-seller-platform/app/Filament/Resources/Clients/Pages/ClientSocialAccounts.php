<?php

namespace App\Filament\Resources\Clients\Pages;

use App\Domain\Clients\Models\Client;
use App\Filament\Concerns\ManagesSocialAccounts;
use App\Filament\Resources\Clients\ClientResource;
use App\Models\User;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Facades\Auth;

/**
 * Admin: a equipa Mark Seller liga as redes sociais de uma empresa em nome dela.
 * O dono da conta (Instagram, Facebook…) tem de entrar e autorizar no momento da ligação.
 *
 * @property Client $record
 */
class ClientSocialAccounts extends Page
{
    use InteractsWithRecord;
    use ManagesSocialAccounts;

    protected static string $resource = ClientResource::class;

    protected string $view = 'filament.app.pages.social-accounts';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        $user = Auth::user();
        abort_unless($user instanceof User && $user->isStaff() && $user->canAccessClient($this->record->id), 403);

        $this->avisarRegressoDasRedes();
    }

    public function getTitle(): string
    {
        return "Redes sociais · {$this->record->name}";
    }

    public function getBreadcrumb(): string
    {
        return 'Redes sociais';
    }

    protected function empresaDasRedes(): Client
    {
        return $this->record->refresh();
    }

    protected function voltarDasRedes(): string
    {
        return static::getUrl(['record' => $this->record]);
    }
}
