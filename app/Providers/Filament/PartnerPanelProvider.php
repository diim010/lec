<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Filament\Partner\Pages\PartnerDashboard;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Modules\Identity\Http\Middleware\EnsureImpersonationContext;

abstract class PartnerPanelProvider extends PanelProvider
{
    protected string $panelId;

    protected string $panelPath;

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id($this->panelId)
            ->path($this->panelPath)
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->login()
            ->passwordReset()
            ->brandName(fn (): string => (string) config('app.name'))
            ->colors([
                'primary' => Color::hex('#234fc4'),
                'gray' => [
                    50 => '#f7f9fc',
                    100 => '#eef2f8',
                    200 => '#dfe5ee',
                    300 => '#c9d3e1',
                    400 => '#8f9cad',
                    500 => '#5d6a7d',
                    600 => '#4a586c',
                    700 => '#3a4759',
                    800 => '#2b394d',
                    900 => '#172033',
                    950 => '#0d1421',
                ],
                'success' => Color::hex('#1d7053'),
                'warning' => Color::hex('#b8581f'),
                'danger' => Color::Rose,
                'info' => Color::hex('#24486b'),
            ])
            ->font('Geist', provider: LocalFontProvider::class)
            ->maxContentWidth(Width::Full)
            ->topNavigation()
            ->spa()
            ->unsavedChangesAlerts()
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            // Persistent so Livewire's signed snapshot path is replayed through the
            // same context check on every component update.
            ->middleware([EnsureImpersonationContext::class], isPersistent: true)
            ->authMiddleware([
                Authenticate::class,
            ])
            ->pages([
                PartnerDashboard::class,
            ])
            ->renderHook(PanelsRenderHook::BODY_START, fn () => view('identity::impersonation.banner'));
    }
}
