<?php

namespace App\Providers\Filament;

use App\Filament\Shared\PhoneOrEmailLogin;
use App\Filament\Vendor\Pages\Auth\VendorRegister;
use App\Http\Middleware\EnsureVendorApproved;
use App\Http\Middleware\EnsureVendorFeatureEnabled;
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
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/** Supplier portal on its own `vendor` guard; staff, riders and customers cannot use it. */
class VendorPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('vendor')
            ->path('vendor')
            ->login(PhoneOrEmailLogin::class)
            ->registration(VendorRegister::class)
            ->passwordReset()
            ->authGuard('vendor')
            ->authPasswordBroker('vendors')
            ->brandName('DarkStore Supplier Portal')
            ->brandLogo(fn () => new HtmlString('<span style="display:flex;align-items:center;gap:.5rem;font-weight:700"><img src="'.asset('images/logo-icon.png').'" alt="" style="height:2rem">DarkStore Supplier Portal</span>'))
            ->favicon(asset('images/logo-icon.png'))
            ->colors([
                'primary' => Color::Indigo,
            ])
            ->discoverResources(in: app_path('Filament/Vendor/Resources'), for: 'App\Filament\Vendor\Resources')
            ->discoverPages(in: app_path('Filament/Vendor/Pages'), for: 'App\Filament\Vendor\Pages')
            ->discoverWidgets(in: app_path('Filament/Vendor/Widgets'), for: 'App\Filament\Vendor\Widgets')
            ->pages([
                Dashboard::class,
            ])
            ->middleware([
                EnsureVendorFeatureEnabled::class,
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
                EnsureVendorApproved::class,
            ]);
    }
}
