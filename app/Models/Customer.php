<?php

namespace App\Models;

use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    protected $fillable = ['name', 'phone', 'email', 'password', 'consent_at'];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return ['consent_at' => 'datetime', 'password' => 'hashed'];
    }

    public function barbershop(): BelongsTo
    {
        return $this->belongsTo(Barbershop::class);
    }

    public function pass(): HasOne
    {
        return $this->hasOne(LoyaltyPass::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /** Próxima cita confirmada (si tiene). */
    public function upcomingBooking(): ?Booking
    {
        return $this->bookings()->where('status', Booking::STATUS_CONFIRMED)
            ->where('starts_at', '>', now())->orderBy('starts_at')->with('barbershop')->first();
    }

    /** Normaliza un teléfono: solo dígitos y un "+" inicial opcional. */
    public static function normalizePhone(string $phone): string
    {
        $phone = trim($phone);
        $plus = str_starts_with($phone, '+') ? '+' : '';

        return $plus.preg_replace('/\D+/', '', $phone);
    }

    /** Contacto enmascarado para mostrar sin exponer PII completa. */
    public function maskedContact(): string
    {
        if ($this->phone) {
            return str_repeat('•', max(0, strlen($this->phone) - 3)).substr($this->phone, -3);
        }
        if ($this->email) {
            [$user, $domain] = array_pad(explode('@', $this->email, 2), 2, '');

            return mb_substr($user, 0, 1).'•••@'.$domain;
        }

        return '';
    }
}
