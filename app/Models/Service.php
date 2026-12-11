<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Servicio reservable (corte, barba…). El precio es solo informativo. */
class Service extends Model
{
    protected $fillable = ['name', 'description', 'duration_minutes', 'price_cents', 'active', 'sort_order'];

    protected function casts(): array
    {
        return [
            'duration_minutes' => 'integer',
            'price_cents' => 'integer',
            'active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function barbershop(): BelongsTo
    {
        return $this->belongsTo(Barbershop::class);
    }

    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function priceLabel(): ?string
    {
        return $this->price_cents === null ? null : self::formatPrice($this->price_cents);
    }

    public static function formatPrice(?int $cents): ?string
    {
        return $cents === null ? null : number_format($cents / 100, 2, ',', '.').' €';
    }
}
