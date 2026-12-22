<?php

namespace App\Filament\Resources\VendorPayouts\Pages;

use App\Filament\Resources\VendorPayouts\VendorPayoutResource;
use App\Models\AuditLog;
use App\Models\Vendor;
use App\Models\VendorPayout;
use App\Support\CityScope;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageVendorPayouts extends ManageRecords
{
    protected static string $resource = VendorPayoutResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Record payout')
                ->mutateDataUsing(function (array $data): array {
                    if ($cityId = CityScope::managedCityId()) {
                        $inCity = Vendor::query()->whereKey($data['vendor_id'] ?? null)->where('city_id', $cityId)->exists();
                        abort_unless($inCity, 403);
                    }

                    return array_merge($data, ['recorded_by' => auth()->id()]);
                })
                ->after(fn (VendorPayout $record) => AuditLog::record('vendor_payout_recorded', $record, null, [
                    'vendor_id' => $record->vendor_id,
                    'amount' => (string) $record->amount,
                    'reference' => $record->reference,
                ])),
        ];
    }
}
