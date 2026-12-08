<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Address extends Model
{
    use HasFactory;

    protected $fillable = [
        'customer_id',
        'city_id',
        'delivery_zone_id',
        'full_name',
        'phone',
        'area',
        'street',
        'landmark',
        'latitude',
        'longitude',
        'delivery_notes',
    ];

    protected function casts(): array
    {
        return [
            'phone' => 'encrypted',
            'latitude' => 'encrypted',
            'longitude' => 'encrypted',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function deliveryZone(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Google Maps link for the customer's shared GPS pin, or null when none was shared.
     */
    public function getMapUrlAttribute(): ?string
    {
        if (blank($this->latitude) || blank($this->longitude)) {
            return null;
        }

        return 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($this->latitude.','.$this->longitude);
    }

    public function getFormattedAddressAttribute(): string
    {
        $parts = array_filter([$this->street, $this->area, $this->landmark, $this->city?->name]);

        return implode(', ', $parts);
    }
}
