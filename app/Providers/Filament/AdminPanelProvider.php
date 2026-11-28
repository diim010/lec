<?php

namespace App\Providers\Filament;

use Closure;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup as FilamentNavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Modules\Core\Filament\NavigationGroup;
use Modules\Core\Modules\ModuleRegistry;
use Modules\Core\Modules\ModuleServiceProvider;
use Modules\Identity\Http\Middleware\EnsureImpersonationContext;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $panel = $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->login()
            ->passwordReset()
            ->profile(isSimple: false)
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
                // IA doc §1.3: warning = "needs our action", danger = "overdue/cancelled
                // /error". They must not share a hue — the panel shipped both as the same
                // amber, so a late payment and a catalogue warning were indistinguishable.
                'danger' => Color::Rose,
                'info' => Color::hex('#24486b'),
            ])
            ->font('Geist', provider: LocalFontProvider::class)
            ->maxContentWidth(Width::Full)
            // Layout plan:
            // Before: topbar (brand, search, bell, avatar) + left sidebar with the main
            //         menu; v5 hides the sidebar header while the topbar is on.
            // After:  single top bar — brand, then the main menu as horizontal groups
            //         with dropdowns (Инфопанель, Коммерция, Учёт, Система), search,
            //         bell, avatar. No sidebar on desktop; on mobile the menu stays
            //         a drawer behind the topbar hamburger.
            // ->sidebarCollapsibleOnDesktop() removed on purpose: with topNavigation the
            // sidebar is off-canvas, its collapse chevrons would toggle an invisible panel.
            ->topNavigation()
            ->spa()
            ->unsavedChangesAlerts()
            ->databaseNotifications()
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->navigationGroups(self::navigationGroups())
            ->renderHook(PanelsRenderHook::TOPBAR_START, self::environmentBadgeHook())
            ->renderHook(PanelsRenderHook::BODY_START, fn () => view('identity::impersonation.banner'))
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->widgets([
                AccountWidget::class,
            ])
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
            ]);

        return $this->registerModules($panel);
    }

    /**
     * IA doc §1.5: a small amber pill in the topbar whenever the panel does not run in
     * production, so a support session on staging cannot pass for the live system. Uses
     * the theme's token pair (--rf-warn-soft / --rf-warn-ink), with literal fallbacks for
     * render-hook markup that Tailwind does not scan.
     */
    private static function environmentBadgeHook(): Closure
    {
        return function (): ?string {
            if (config('app.env') === 'production') {
                return null;
            }

            $env = strtoupper((string) config('app.env'));

            return <<<HTML
                <span class="rf-env-badge" role="status"
                    style="display:inline-flex;align-items:center;flex:none;gap:6px;margin-inline-start:8px;
                        padding:3px 10px;border-radius:999px;font-size:11px;font-weight:600;letter-spacing:.06em;
                        background:var(--rf-warn-soft,#fbefe6);color:var(--rf-warn-ink,#893f13);
                        border:1px solid color-mix(in srgb, var(--rf-warn-ink,#893f13) 14%, transparent);">
                    <span aria-hidden="true" style="width:6px;height:6px;border-radius:999px;
                        background:var(--rf-warn-ink,#893f13);opacity:.7;"></span>
                    {$env}
                </span>
                HTML;
        };
    }

    /**
     * Same as passing the enum class, but with lazy labels: the panel is configured
     * during register(), before module providers boot and load their translation
     * namespaces, and an eager __() there caches the untranslated key for the request.
     *
     * @return array<string, FilamentNavigationGroup>
     */
    private static function navigationGroups(): array
    {
        $groups = [];

        foreach (NavigationGroup::cases() as $group) {
            $groups[$group->name] = FilamentNavigationGroup::make(fn (): string => $group->getLabel())
                ->collapsible($group->isCollapsible())
                ->collapsed($group->isCollapsed());
        }

        return $groups;
    }

    /**
     * Every enabled module contributes its Filament components by convention
     * (modules/<Name>/src/Filament/{Clusters,Resources,Pages,Widgets}) and may
     * further customise the panel through ModuleServiceProvider::configurePanel().
     */
    private function registerModules(Panel $panel): Panel
    {
        foreach (app(ModuleRegistry::class)->enabled() as $module) {
            $namespace = $module->namespace.'\\Filament';

            foreach (['Clusters' => 'discoverClusters', 'Resources' => 'discoverResources', 'Pages' => 'discoverPages', 'Widgets' => 'discoverWidgets'] as $dir => $method) {
                if (is_dir($path = $module->path("src/Filament/{$dir}"))) {
                    $panel->{$method}(in: $path, for: "{$namespace}\\{$dir}");
                }
            }

            $provider = app()->getProvider($module->provider);
            if ($provider instanceof ModuleServiceProvider) {
                $provider->configurePanel($panel);
            }
        }

        return $panel;
    }
}
