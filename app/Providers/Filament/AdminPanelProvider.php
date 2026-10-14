<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup as FilamentNavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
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
            ->profile(isSimple: false)
            ->brandName(fn (): string => (string) config('app.name'))
            ->colors([
                'primary' => Color::hex('#007aff'),
                'gray' => Color::Zinc,
                'success' => Color::hex('#34c759'),
                'warning' => Color::hex('#ff9500'),
                'danger' => Color::hex('#ff3b30'),
                'info' => Color::hex('#5856d6'),
            ])
            ->font('SF Pro Display, -apple-system, BlinkMacSystemFont, system-ui, sans-serif')
            ->maxContentWidth(Width::Full)
            ->sidebarCollapsibleOnDesktop()
            ->spa()
            ->unsavedChangesAlerts()
            ->databaseNotifications()
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->navigationGroups(self::navigationGroups())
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
            ->authMiddleware([
                Authenticate::class,
            ]);

        return $this->registerModules($panel);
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
