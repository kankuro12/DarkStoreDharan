<?php

namespace App\Filament\Pages;

use App\Models\AuditLog;
use App\Models\City;
use App\Models\DeliveryWeightSlab;
use App\Models\Setting;
use App\Services\Delivery\DeliveryFeeCalculator;
use App\Support\CityScope;
use BackedEnum;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Super-admin switch between per-area and weight-based delivery charges, plus the weight slabs:
 * one system-wide set and an optional set per city (a city without its own uses the system set).
 */
class DeliveryCharges extends Page
{
    protected string $view = 'filament.pages.delivery-charges';

    protected static ?string $navigationLabel = 'Delivery Charges';

    protected static ?string $title = 'Delivery Charges';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static ?int $navigationSort = 90;

    public const SCOPE_SYSTEM = 'system';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->isSuperAdmin() || $user?->isCityAdmin());
    }

    public function mount(): void
    {
        $calculator = app(DeliveryFeeCalculator::class);
        $initialScope = CityScope::managedCityId() ? (string) CityScope::managedCityId() : self::SCOPE_SYSTEM;

        $this->form->fill([
            'mode' => $calculator->mode(),
            'default_weight_kg' => $calculator->defaultWeightKg(),
            'scope' => $initialScope,
            ...$this->scopeState($initialScope),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('How delivery is charged')
                    ->description('Applies to every city. Orders already placed keep the fee they were charged. Free-delivery rules still waive the fee in both modes.')
                    ->columns(2)
                    ->schema([
                        Radio::make('mode')
                            ->label('Charging mode')
                            ->options([
                                DeliveryFeeCalculator::MODE_AREA => 'Per area: each area\'s own fee (Delivery Zones), or the city default fee',
                                DeliveryFeeCalculator::MODE_WEIGHT => 'Weight based: cart weight matched against the weight slabs below',
                            ])
                            ->disabled(fn (): bool => CityScope::managedOnly())
                            ->required(),
                        TextInput::make('default_weight_kg')
                            ->label('Default product weight (kg)')
                            ->helperText('Used for any product variant with no weight set.')
                            ->numeric()
                            ->minValue(0.001)
                            ->step(0.001)
                            ->disabled(fn (): bool => CityScope::managedOnly())
                            ->required(),
                    ]),
                Section::make('Weight slabs')
                    ->description('Each row means "carts up to this weight pay this fee". A row starts where the previous one ends. Used only in weight-based mode.')
                    ->columns(2)
                    ->schema([
                        Select::make('scope')
                            ->label('Slabs for')
                            ->options(fn () => $this->scopeOptions())
                            ->helperText('Save before switching, or unsaved rows are lost. A city with no rows uses the system default slabs.')
                            ->selectablePlaceholder(false)
                            ->disabled(fn (): bool => CityScope::managedOnly())
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (?string $state, Set $set) {
                                foreach ($this->scopeState($state ?: self::SCOPE_SYSTEM) as $key => $value) {
                                    $set($key, $value);
                                }
                            }),
                        TextInput::make('overflow_per_kg')
                            ->label('Above the last slab: extra per kg (Rs)')
                            ->helperText('Charged for each extra kg (rounded up) beyond the last row.')
                            ->numeric()
                            ->minValue(0)
                            ->default(0),
                        Repeater::make('slabs')
                            ->label('Slabs')
                            ->schema([
                                TextInput::make('max_kg')->label('Up to (kg)')->numeric()->minValue(0.001)->step(0.001)->required(),
                                TextInput::make('fee')->label('Fee (Rs)')->numeric()->minValue(0)->required(),
                            ])
                            ->columns(2)
                            ->reorderable(false)
                            ->addActionLabel('Add slab')
                            ->defaultItems(0)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $managedCityId = CityScope::managedCityId();

        if ($managedCityId !== null) {
            $scope = (string) $managedCityId;
            $cityId = $managedCityId;
        } else {
            $scope = (string) ($state['scope'] ?? self::SCOPE_SYSTEM);
            $cityId = $scope === self::SCOPE_SYSTEM ? null : (int) $scope;
        }

        $city = $cityId ? City::findOrFail($cityId) : null;

        $slabs = collect($state['slabs'] ?? [])
            ->map(fn (array $row) => ['max_kg' => round((float) $row['max_kg'], 3), 'fee' => round((float) $row['fee'], 2)])
            ->sortBy('max_kg')
            ->values();

        if ($slabs->pluck('max_kg')->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages(['data.slabs' => 'Each slab needs a different "up to" weight.']);
        }

        $overflow = max(0.0, (float) ($state['overflow_per_kg'] ?? 0));
        $before = $this->auditSnapshot($cityId);

        DB::transaction(function () use ($state, $managedCityId, $cityId, $city, $slabs, $overflow) {
            if ($managedCityId === null) {
                $this->putSetting(DeliveryFeeCalculator::SETTING_MODE, $state['mode']);
                $this->putSetting(DeliveryFeeCalculator::SETTING_DEFAULT_WEIGHT, (string) (float) $state['default_weight_kg']);
            }

            DeliveryWeightSlab::forScope($cityId)->delete();
            foreach ($slabs as $slab) {
                DeliveryWeightSlab::create(['city_id' => $cityId, ...$slab]);
            }

            if ($city) {
                $city->update(['weight_overflow_per_kg' => $overflow]);
            } else {
                $this->putSetting(DeliveryFeeCalculator::SETTING_OVERFLOW, (string) $overflow);
            }
        });

        AuditLog::record(
            'delivery_charges_updated',
            $city ?? Setting::where('key', DeliveryFeeCalculator::SETTING_MODE)->first(),
            $before,
            $this->auditSnapshot($cityId),
            $city ? "Weight slabs for {$city->name}" : 'Delivery charge mode / system weight slabs',
        );

        // Re-sort the rows on screen to match what was stored.
        $this->form->fill([...$this->form->getRawState(), ...$this->scopeState($scope)]);

        Notification::make()->title('Delivery charges saved')->success()->send();
    }

    /** Warning shown when weight mode is live but there is no system-wide fallback set. */
    public function getMissingSystemSlabsProperty(): bool
    {
        return app(DeliveryFeeCalculator::class)->mode() === DeliveryFeeCalculator::MODE_WEIGHT
            && ! DeliveryWeightSlab::whereNull('city_id')->exists();
    }

    /** @return Collection<int, string> names of cities with their own slab set */
    public function getCitiesWithOwnSlabsProperty(): Collection
    {
        return City::whereHas('weightSlabs')->orderBy('name')->pluck('name');
    }

    /** @return array<string, string> */
    protected function scopeOptions(): array
    {
        if ($cityId = CityScope::managedCityId()) {
            return [(string) $cityId => CityScope::managedCityName() ?? 'City'];
        }

        return [self::SCOPE_SYSTEM => 'System default (all cities without their own)']
            + City::orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($name, $id) => [(string) $id => $name])->all();
    }

    /** @return array{overflow_per_kg: float, slabs: array<int, array{max_kg: float, fee: float}>} */
    protected function scopeState(string $scope): array
    {
        $cityId = $scope === self::SCOPE_SYSTEM ? null : (int) $scope;

        $overflow = $cityId
            ? (float) (City::find($cityId)?->weight_overflow_per_kg ?? 0)
            : (float) Setting::get(DeliveryFeeCalculator::SETTING_OVERFLOW, 0);

        return [
            'overflow_per_kg' => $overflow,
            'slabs' => DeliveryWeightSlab::forScope($cityId)->get()
                ->map(fn (DeliveryWeightSlab $slab) => ['max_kg' => (float) $slab->max_kg, 'fee' => (float) $slab->fee])
                ->all(),
        ];
    }

    protected function putSetting(string $key, string $value): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => $value, 'type' => 'text', 'group' => 'delivery']);
    }

    protected function auditSnapshot(?int $cityId): array
    {
        return [
            'mode' => Setting::get(DeliveryFeeCalculator::SETTING_MODE, DeliveryFeeCalculator::MODE_AREA),
            'default_weight_kg' => Setting::get(DeliveryFeeCalculator::SETTING_DEFAULT_WEIGHT),
            'scope' => $cityId ?? self::SCOPE_SYSTEM,
            ...$this->scopeState($cityId ? (string) $cityId : self::SCOPE_SYSTEM),
        ];
    }
}
