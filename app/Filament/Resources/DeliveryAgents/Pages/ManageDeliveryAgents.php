<?php

namespace App\Filament\Resources\DeliveryAgents\Pages;

use App\Filament\Resources\DeliveryAgents\DeliveryAgentResource;
use App\Filament\Shared\VerificationTabs;
use App\Support\CityScope;
use App\Support\WarehouseScope;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageDeliveryAgents extends ManageRecords
{
    protected static string $resource = DeliveryAgentResource::class;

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

    public function getTabs(): array
    {
        return VerificationTabs::make();
    }

    public static function canAccess(array $parameters = []): bool
    {
        return ! WarehouseScope::managedOnly() && parent::canAccess($parameters);
    }
}
