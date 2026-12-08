<?php

namespace App\Providers\Filament;

use App\Filament\Rider\Pages\Auth\RiderRegister;
use App\Filament\Rider\Pages\DeliveryOffers;
use App\Filament\Rider\Pages\MyDeliveries;
use App\Filament\Rider\Pages\RequestLocationChange;
use App\Filament\Rider\Pages\RiderAccountStatus;
use App\Filament\Rider\Pages\RiderOnboarding;
use App\Filament\Shared\PhoneOrEmailLogin;
use App\Http\Middleware\EnsureRiderApproved;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class RiderPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('rider')
            ->path('rider')
            ->login(PhoneOrEmailLogin::class)
            ->registration(RiderRegister::class)
            ->passwordReset()
            ->authGuard('delivery')
            ->authPasswordBroker('delivery_agents')
            ->brandName('DarkStore Rider')
            ->brandLogo(fn () => new \Illuminate\Support\HtmlString('<span style="display:flex;align-items:center;gap:.5rem;font-weight:700"><img src="'.asset('images/logo-icon.png').'" alt="" style="height:2rem">DarkStore Rider</span>'))
            ->favicon(asset('images/logo-icon.png'))
            ->colors([
                'primary' => Color::Emerald,
            ])
            ->pages([
                DeliveryOffers::class,
                MyDeliveries::class,
                RiderOnboarding::class,
                RiderAccountStatus::class,
                RequestLocationChange::class,
            ])
            ->homeUrl(fn (): string => auth('delivery')->user()?->isApproved() ? DeliveryOffers::getUrl() : RiderAccountStatus::getUrl())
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
                EnsureRiderApproved::class,
            ]);
    }
}
