<?php

namespace App\Services\Delivery;

use App\Models\City;
use App\Models\DeliveryWeightSlab;
use App\Models\DeliveryZone;
use App\Models\Setting;

/**
 * The base delivery fee before any free-delivery waiver. A super admin picks the mode system-wide
 * (Admin › Delivery Charges):
 *  - area:   the address's area (delivery zone) fee, else the city's default fee.
 *  - weight: the cart's total weight matched against the city's weight slabs, else the system slabs.
 */
class DeliveryFeeCalculator
{
    public const MODE_AREA = 'area';

    public const MODE_WEIGHT = 'weight';

    public const SETTING_MODE = 'delivery_charge_mode';

    public const SETTING_DEFAULT_WEIGHT = 'delivery_default_weight_kg';

    public const SETTING_OVERFLOW = 'delivery_weight_overflow_per_kg';

    public const DEFAULT_WEIGHT_KG = 0.5;

    public function mode(): string
    {
        return Setting::get(self::SETTING_MODE) === self::MODE_WEIGHT ? self::MODE_WEIGHT : self::MODE_AREA;
    }

    public function defaultWeightKg(): float
    {
        $value = (float) Setting::get(self::SETTING_DEFAULT_WEIGHT, self::DEFAULT_WEIGHT_KG);

        return $value > 0 ? $value : self::DEFAULT_WEIGHT_KG;
    }

    /**
     * Total cart weight; an item with no (or zero) weight counts as the admin's default weight.
     *
     * @param  array<int, array{weight_kg?: float|string|null, quantity: int}>  $items
     */
    public function cartWeight(array $items): float
    {
        $default = $this->defaultWeightKg();
        $total = 0.0;

        foreach ($items as $item) {
            $weight = (float) ($item['weight_kg'] ?? 0);
            $total += ($weight > 0 ? $weight : $default) * max(1, (int) $item['quantity']);
        }

        return round($total, 3);
    }

    /**
     * @param  array<int, array{weight_kg?: float|string|null, quantity: int}>  $items
     * @return array{fee: float, mode: string, weight_kg: ?float}
     */
    public function calculate(City $city, ?DeliveryZone $zone, array $items): array
    {
        if ($this->mode() === self::MODE_AREA) {
            $fee = $zone ? (float) $zone->delivery_fee : (float) $city->default_delivery_fee;

            return ['fee' => $fee, 'mode' => self::MODE_AREA, 'weight_kg' => null];
        }

        $weight = $this->cartWeight($items);

        return ['fee' => $this->feeForWeight($city, $weight), 'mode' => self::MODE_WEIGHT, 'weight_kg' => $weight];
    }

    public function feeForWeight(City $city, float $weight): float
    {
        // A city with its own slabs uses them wholesale (including its own overflow rate);
        // otherwise the system-wide set applies.
        $slabs = DeliveryWeightSlab::forScope($city->id)->get();
        $overflowPerKg = (float) ($city->weight_overflow_per_kg ?? 0);

        if ($slabs->isEmpty()) {
            $slabs = DeliveryWeightSlab::forScope(null)->get();
            $overflowPerKg = (float) Setting::get(self::SETTING_OVERFLOW, 0);
        }

        if ($slabs->isEmpty()) {
            // Misconfigured weight mode must never mean free delivery.
            return (float) $city->default_delivery_fee;
        }

        $slab = $slabs->first(fn (DeliveryWeightSlab $slab) => $weight <= (float) $slab->max_kg);
        if ($slab) {
            return (float) $slab->fee;
        }

        $top = $slabs->last();
        $extraKg = (int) ceil(round($weight - (float) $top->max_kg, 3));

        return round((float) $top->fee + $extraKg * max(0.0, $overflowPerKg), 2);
    }
}
