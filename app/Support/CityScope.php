<?php

namespace App\Support;

use App\Models\City;
use App\Models\User;
use App\Models\Warehouse;

/**
 * Single-city confinement for city admins and any non-SuperAdmin staff bound to a city.
 *
 * Super admins and unscoped legacy staff (city_id = null) receive null here.
 */
class CityScope
{
    public static function managedCityId(): ?int
    {
        $user = auth()->user();

        if (! $user instanceof User || $user->isSuperAdmin() || $user->city_id === null) {
            return null;
        }

        return (int) $user->city_id;
    }

    public static function managedOnly(): bool
    {
        return self::managedCityId() !== null;
    }

    public static function isCityAdmin(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isCityAdmin();
    }

    public static function canAccessCity(?int $cityId): bool
    {
        $managed = self::managedCityId();

        return $managed === null || ($cityId !== null && (int) $cityId === $managed);
    }

    public static function managedCityName(): ?string
    {
        $id = self::managedCityId();

        return $id ? (string) City::whereKey($id)->value('name') : null;
    }

    /**
     * @return list<int>|null
     */
    public static function managedWarehouseIds(): ?array
    {
        $cityId = self::managedCityId();

        if ($cityId === null) {
            return null;
        }

        return Warehouse::query()
            ->whereHas('cities', fn ($query) => $query->whereKey($cityId))
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    public static function canAccessWarehouse(?int $warehouseId): bool
    {
        $cityId = self::managedCityId();

        if ($cityId === null) {
            return true;
        }

        if (! $warehouseId) {
            return false;
        }

        return Warehouse::query()
            ->whereKey($warehouseId)
            ->whereHas('cities', fn ($query) => $query->whereKey($cityId))
            ->exists();
    }

    public static function isWarehouseSharedWithOtherCity(int $warehouseId, int $cityId): bool
    {
        return Warehouse::query()
            ->whereKey($warehouseId)
            ->whereHas('cities', fn ($query) => $query->whereKeyNot($cityId))
            ->exists();
    }
}
