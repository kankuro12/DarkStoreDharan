<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;

/**
 * Single-warehouse confinement for warehouse managers.
 *
 * A staff user with the warehouse_manager role and an assigned warehouse_id may
 * only ever see and touch that warehouse's data. Everyone else (super admins,
 * other staff roles, console, guests) is unrestricted and gets null here.
 */
class WarehouseScope
{
    public static function managedWarehouseId(): ?int
    {
        $user = auth()->user();

        if (! $user instanceof User || $user->role !== UserRole::WarehouseManager) {
            return null;
        }

        return $user->warehouse_id;
    }

    public static function managedOnly(): bool
    {
        return self::managedWarehouseId() !== null;
    }

    public static function canAccessWarehouse(?int $warehouseId): bool
    {
        $managed = self::managedWarehouseId();

        if ($managed !== null && (int) $warehouseId !== $managed) {
            return false;
        }

        return CityScope::canAccessWarehouse($warehouseId);
    }

    public static function managedWarehouseName(): ?string
    {
        $id = self::managedWarehouseId();

        return $id ? (string) Warehouse::whereKey($id)->value('name') : null;
    }

    /**
     * Whether the given (or authenticated) staff user is allowed to change stock
     * for the given warehouse:
     * - Super Admins: any warehouse
     * - Users assigned to a specific warehouse_id: only that warehouse
     * - Users assigned to a city_id (e.g. City Admins): only warehouses linked to that city
     */
    public static function canManageStock(?int $warehouseId, ?User $user = null): bool
    {
        $actor = $user ?? auth()->user();

        if (! $actor instanceof User) {
            return true;
        }

        if ($actor->isSuperAdmin()) {
            return true;
        }

        if (! $warehouseId) {
            return false;
        }

        if ($actor->warehouse_id !== null && (int) $warehouseId !== (int) $actor->warehouse_id) {
            return false;
        }

        if ($actor->city_id !== null) {
            return Warehouse::query()
                ->whereKey($warehouseId)
                ->whereHas('cities', fn ($query) => $query->whereKey($actor->city_id))
                ->exists();
        }

        return true;
    }

    /**
     * Scope a Warehouse query to warehouses the current user is allowed to manage stock for.
     */
    public static function scopeManageableWarehouses(Builder $query, ?User $user = null): Builder
    {
        $actor = $user ?? auth()->user();

        if (! $actor instanceof User || $actor->isSuperAdmin()) {
            return $query;
        }

        if ($actor->warehouse_id !== null) {
            $query->whereKey($actor->warehouse_id);
        }

        if ($actor->city_id !== null) {
            $query->whereHas('cities', fn (Builder $cities) => $cities->whereKey($actor->city_id));
        }

        return $query;
    }
}
