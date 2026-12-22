<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class City extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'province',
        'status',
        'cod_enabled',
        'prepaid_enabled',
        'default_delivery_fee',
        'free_delivery_minimum',
        'weight_overflow_per_kg',
        'estimated_delivery_minutes',
        'banners',
        'featured_products',
        'rider_base_pay',
        'rider_pay_boost',
        'rider_pay_max',
        'offer_boost_minutes',
    ];

    protected function casts(): array
    {
        return [
            'cod_enabled' => 'boolean',
            'prepaid_enabled' => 'boolean',
            'default_delivery_fee' => 'decimal:2',
            'free_delivery_minimum' => 'decimal:2',
            'weight_overflow_per_kg' => 'decimal:2',
            'estimated_delivery_minutes' => 'integer',
            'banners' => 'array',
            'featured_products' => 'array',
            'rider_base_pay' => 'decimal:2',
            'rider_pay_boost' => 'decimal:2',
            'rider_pay_max' => 'decimal:2',
            'offer_boost_minutes' => 'integer',
        ];
    }

    public function warehouses(): BelongsToMany
    {
        return $this->belongsToMany(Warehouse::class, 'warehouse_city')
            ->withPivot(['id', 'priority', 'delivery_minutes', 'delivery_fee', 'status'])
            ->withTimestamps()
            ->orderByPivot('priority', 'asc');
    }

    public function activeWarehouses(): BelongsToMany
    {
        return $this->warehouses()
            ->wherePivot('status', 'active')
            ->where('warehouses.status', 'active');
    }

    public function deliveryZones(): HasMany
    {
        return $this->hasMany(DeliveryZone::class);
    }

    public function weightSlabs(): HasMany
    {
        return $this->hasMany(DeliveryWeightSlab::class)->orderBy('max_kg');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function deliveryAgents(): HasMany
    {
        return $this->hasMany(DeliveryAgent::class);
    }

    public function admins(): HasMany
    {
        return $this->hasMany(User::class)->where('role', UserRole::Admin);
    }

    public function staff(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }
}
