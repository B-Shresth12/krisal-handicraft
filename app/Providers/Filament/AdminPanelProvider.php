<?php

namespace App\Providers\Filament;

use App\Models\StoreSetting;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Facades\FilamentTimezone;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => '<link rel="stylesheet" href="'.asset('css/admin.css').'">')
            ->login()
            ->brandName('KRISAL HANDICRAFT')
            // The uploaded logo has white lettering: dark mode shows it as is, light
            // mode darkens it with the `fi-logo-light` rule in the theme CSS.
            ->brandLogo(fn (): ?string => $this->logoUrl())
            ->darkModeBrandLogo(fn (): ?string => $this->logoUrl())
            ->brandLogoHeight('2.25rem')
            ->favicon(asset('favicon.png'))
            ->font('Inter')
            ->colors([
                'primary' => Color::hex('#F6B472'),
                'gray' => Color::Stone,
            ])
            ->bootUsing(fn () => FilamentTimezone::set('Asia/Kathmandu'))
            ->sidebarCollapsibleOnDesktop()
            ->breadcrumbs()
            ->unsavedChangesAlerts()
            ->globalSearch()
            // Groups carry no icons so each item keeps its own (Filament allows one or the other).
            ->navigationGroups([
                NavigationGroup::make('Catalog'),
                NavigationGroup::make('Sales'),
                NavigationGroup::make('Content'),
                NavigationGroup::make('Settings'),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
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

    /**
     * Read the stored path directly (once per request) so rendering the panel
     * never creates a settings row as a side effect.
     */
    private function logoUrl(): ?string
    {
        return once(function (): ?string {
            $path = StoreSetting::query()->value('logo_path');

            return filled($path) ? Storage::disk('public')->url($path) : null;
        });
    }
}
