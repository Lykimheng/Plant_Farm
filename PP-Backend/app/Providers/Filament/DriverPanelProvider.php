<?php

namespace App\Providers\Filament;

use App\Filament\Driver\TabBar;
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
use Livewire\Livewire;

/** Where drivers work, on the browser of their own phone. */
class DriverPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('driver')
            ->path('driver')
            ->authGuard('driver')
            ->login()
            // lets a driver replace the password the shop gave them
            ->profile()
            ->brandName('Plant Farm Drivers')
            ->colors([
                'primary' => Color::hex('#17696E'),
            ])
            ->topNavigation()
            ->breadcrumbs(false)
            ->globalSearch(false)
            ->maxContentWidth(Width::ThreeExtraLarge)
            ->discoverResources(in: app_path('Filament/Driver/Resources'), for: 'App\Filament\Driver\Resources')
            ->discoverPages(in: app_path('Filament/Driver/Pages'), for: 'App\Filament\Driver\Pages')
            ->discoverWidgets(in: app_path('Filament/Driver/Widgets'), for: 'App\Filament\Driver\Widgets')
            ->renderHook(PanelsRenderHook::STYLES_AFTER, fn () => view('filament.driver.styles'))
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn () => view('filament.driver.scripts'))
            ->livewireComponents([TabBar::class])
            ->renderHook(PanelsRenderHook::LAYOUT_END, fn () => Livewire::mount(TabBar::class))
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
    }
}
