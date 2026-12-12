<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;

/**
 * A QR code or bank account customers pay into after ordering (post-payment mode).
 * Attached to one or more cities; with no cities attached it is shown everywhere.
 */
class PaymentAccount extends Model
{
    public const TYPE_QR = 'qr';

    public const TYPE_BANK = 'bank';

    protected $fillable = [
        'type', 'title', 'qr_image', 'bank_name', 'account_name', 'account_number',
        'branch', 'instructions', 'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function cities(): BelongsToMany
    {
        return $this->belongsToMany(City::class, 'city_payment_account');
    }

    /** Active accounts customers in this city can pay into: the city's own plus the all-city ones. */
    public function scopeForCity(Builder $query, int $cityId): Builder
    {
        return $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereDoesntHave('cities')
                ->orWhereHas('cities', fn (Builder $c) => $c->whereKey($cityId)))
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function qrImageUrl(): ?string
    {
        return $this->qr_image ? Storage::disk('public')->url($this->qr_image) : null;
    }

    /** @return array<string, mixed> shape shared by the web page and the API */
    public function toInstruction(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'title' => $this->title,
            'qr_image_url' => $this->qrImageUrl(),
            'bank_name' => $this->bank_name,
            'account_name' => $this->account_name,
            'account_number' => $this->account_number,
            'branch' => $this->branch,
            'instructions' => $this->instructions,
        ];
    }
}
