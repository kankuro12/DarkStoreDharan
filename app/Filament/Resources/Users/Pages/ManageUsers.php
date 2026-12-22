<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\AuditLog;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageUsers extends ManageRecords
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Add staff / admin')
                ->mutateDataUsing(fn (array $data): array => UserResource::sanitizeStaffData($data))
                ->after(function (User $record): void {
                    AuditLog::record('staff_created', $record, null, [
                        'name' => $record->name,
                        'email' => $record->email,
                        'phone' => $record->phone,
                        'role' => $record->role->value,
                        'city_id' => $record->city_id,
                        'warehouse_id' => $record->warehouse_id,
                        'is_active' => $record->isActive(),
                    ]);
                }),
        ];
    }
}
