<?php

namespace App\Filament\Resources\Warehouses\Pages;

use App\Filament\Resources\Warehouses\WarehouseResource;
use App\Models\Warehouse;
use App\Support\CityScope;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageWarehouses extends ManageRecords
{
    protected static string $resource = WarehouseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->after(function (Warehouse $record): void {
                    if ($cityId = CityScope::managedCityId()) {
                        $record->cities()->syncWithoutDetaching([
                            $cityId => ['status' => 'active', 'priority' => 1],
                        ]);
                    }
                }),
        ];
    }
}
