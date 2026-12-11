<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One weight band for weight-based delivery: carts weighing up to `max_kg` pay `fee`.
 * The band's lower bound is the previous slab's max_kg, so a set can never overlap or gap.
 * A null city_id belongs to the system-wide set.
 */
class DeliveryWeightSlab extends Model
{
    protected $fillable = ['city_id', 'max_kg', 'fee'];

    protected function casts(): array
    {
        return [
            'max_kg' => 'decimal:3',
            'fee' => 'decimal:2',
        ];
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /** The slab set for one scope: a city id, or null for the system set. */
    public function scopeForScope(Builder $query, ?int $cityId): Builder
    {
        return ($cityId ? $query->where('city_id', $cityId) : $query->whereNull('city_id'))
            ->orderBy('max_kg');
    }
}
