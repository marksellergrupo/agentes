<?php

namespace App\Filament\App\Pages;

use App\Domain\Clients\Models\Client;
use App\Filament\Concerns\ManagesSocialAccounts;
use App\Models\User;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

/** A empresa liga as suas redes sociais uma vez; depois publica os posts aprovados com um clique. */
class SocialAccounts extends Page
{
    use ManagesSocialAccounts;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShare;

    protected static ?string $navigationLabel = 'Redes sociais';

    protected static ?string $title = 'Redes sociais';

    protected static ?string $slug = 'redes-sociais';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.app.pages.social-accounts';

    public static function canAccess(): bool
    {
        $user = Auth::user();
        $tenant = Filament::getTenant();

        return $user instanceof User && $tenant instanceof Client && $user->canManageCompany($tenant->id);
    }

    public function mount(): void
    {
        $this->avisarRegressoDasRedes();
    }

    protected function empresaDasRedes(): Client
    {
        /** @var Client */
        return Filament::getTenant()->refresh();
    }

    protected function voltarDasRedes(): string
    {
        return static::getUrl();
    }
}
