<?php

namespace App\Providers\Filament;

use App\Domain\Clients\Models\Client;
use App\Filament\App\Pages\Tenancy\EditCompanyProfile;
use App\Filament\App\Pages\Tenancy\RegisterCompany;
use Filament\Enums\ThemeMode;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * Portal das empresas clientes: /app/{empresa}.
 * Cada empresa cria a conta, escolhe o pacote e gere os seus pedidos, a equipa e a assinatura.
 * A equipa Mark Seller trabalha no painel /admin.
 */
class AppPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('app')
            ->path('app')
            ->login()
            ->registration()
            ->passwordReset()
            ->profile(isSimple: false)
            ->tenant(Client::class, slugAttribute: 'slug', ownershipRelationship: 'client')
            ->tenantRegistration(RegisterCompany::class)
            ->tenantProfile(EditCompanyProfile::class)
            ->brandName('Mark Seller · Agência IA')
            ->brandLogo(fn () => asset('img/mark-seller.webp'))
            ->darkModeBrandLogo(fn () => asset('img/mark-seller-dark.webp'))
            ->brandLogoHeight('3rem')
            ->favicon(fn () => asset('img/mark-seller.webp'))
            ->font('Inter')
            ->darkMode()
            ->defaultThemeMode(ThemeMode::Light)
            ->sidebarCollapsibleOnDesktop()
            ->colors([
                'primary' => Color::hex('#fe5a03'),
                'gray' => Color::Stone,
            ])
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.brand'))
            ->discoverResources(in: app_path('Filament/App/Resources'), for: 'App\Filament\App\Resources')
            ->discoverPages(in: app_path('Filament/App/Pages'), for: 'App\Filament\App\Pages')
            ->discoverWidgets(in: app_path('Filament/App/Widgets'), for: 'App\Filament\App\Widgets')
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
