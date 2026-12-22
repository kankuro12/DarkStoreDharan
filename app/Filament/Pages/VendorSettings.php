<?php

namespace App\Filament\Pages;

use App\Services\Vendor\VendorFeatureService;
use BackedEnum;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/** Super-admin switch to enable or disable the vendor (supplier) module across the app. */
class VendorSettings extends Page
{
    protected string $view = 'filament.pages.vendor-settings';

    protected static ?string $navigationLabel = 'Vendor Settings';

    protected static ?string $title = 'Vendor Settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?int $navigationSort = 92;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isSuperAdmin();
    }

    public function mount(): void
    {
        $this->form->fill([
            'enabled' => app(VendorFeatureService::class)->isEnabled(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Vendor module')
                    ->description('Applies across all cities, the website, the supplier portal, and the vendor API. Existing products and historical order or payout records are kept.')
                    ->schema([
                        Toggle::make('enabled')
                            ->label('Enable vendor portal & supplier features')
                            ->helperText('When turned off, the /vendor portal, /api/vendor/* endpoints, storefront supplier links, and admin vendor/payout screens are hidden and disabled.')
                            ->default(true),
                    ]),
            ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $enabled = (bool) ($state['enabled'] ?? false);

        app(VendorFeatureService::class)->setEnabled($enabled);

        Notification::make()
            ->title($enabled ? 'Vendor module enabled' : 'Vendor module disabled')
            ->success()
            ->send();
    }
}
