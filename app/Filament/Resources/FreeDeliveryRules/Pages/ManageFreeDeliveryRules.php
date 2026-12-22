<?php

namespace App\Filament\Resources\FreeDeliveryRules\Pages;

use App\Filament\Resources\FreeDeliveryRules\FreeDeliveryRuleResource;
use App\Support\CityScope;
use App\Support\WarehouseScope;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageFreeDeliveryRules extends ManageRecords
{
    protected static string $resource = FreeDeliveryRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->mutateDataUsing(function (array $data): array {
                    if ($cityId = CityScope::managedCityId()) {
                        $data['city_id'] = $cityId;
                    }

                    return $data;
                }),
        ];
    }

    public static function canAccess(array $parameters = []): bool
    {
        return ! WarehouseScope::managedOnly();
    }
}
