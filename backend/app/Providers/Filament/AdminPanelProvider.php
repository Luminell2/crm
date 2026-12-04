<?php

namespace App\Providers\Filament;

use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->brandName('CRM · Задачи')
            // Same palette and typeface as the Flutter app: teal accent, slate greys, Onest.
            // Hand-made scale: Color::hex() derives a saturated cyan, while 600 (buttons) must be exactly #0d7480.
            ->colors([
                'primary' => self::brandScale(),
                'gray' => Color::Slate,
            ])
            ->font('Onest', url: asset('fonts/onest/onest.css'), provider: LocalFontProvider::class)
            ->databaseNotifications()
            ->databaseNotificationsPolling('60s')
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

    /** @return array<int, string> */
    private static function brandScale(): array
    {
        $shades = [
            50 => [0.97, 0.015], 100 => [0.94, 0.03], 200 => [0.88, 0.05], 300 => [0.80, 0.07],
            400 => [0.70, 0.085], 500 => [0.61, 0.09], 600 => [0.512, 0.085], 700 => [0.45, 0.075],
            800 => [0.39, 0.065], 900 => [0.33, 0.055], 950 => [0.26, 0.045],
        ];

        return array_map(fn (array $lc) => "oklch({$lc[0]} {$lc[1]} 207.8)", $shades);
    }
}
