<?php

namespace App\Models;

use Database\Factories\BarbershopFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property int $stamps_required
 * @property int $cooldown_hours
 * @property int $referral_bonus
 * @property int $reminder_days
 */
class Barbershop extends Model
{
    /** @use HasFactory<BarbershopFactory> */
    use HasFactory;

    protected $fillable = [
        'slug', 'name', 'bg_color', 'fg_color', 'accent_color', 'stamps_required',
        'reward_text', 'cooldown_hours', 'referral_bonus', 'reminder_days', 'address',
        'maps_url', 'phone', 'booking_url', 'review_url', 'hours', 'lat', 'lng',
    ];

    protected function casts(): array
    {
        return [
            'stamps_required' => 'integer',
            'cooldown_hours' => 'integer',
            'referral_bonus' => 'integer',
            'reminder_days' => 'integer',
            'lat' => 'float',
            'lng' => 'float',
            'suspended_at' => 'datetime',
            'max_customers' => 'integer',
            'booking_enabled' => 'boolean',
            'booking_min_notice' => 'integer',
            'booking_max_days' => 'integer',
            'booking_slot_interval' => 'integer',
            'booking_buffer' => 'integer',
            'booking_allow_choose_staff' => 'boolean',
            'booking_cancel_hours' => 'integer',
            'booking_max_active_per_phone' => 'integer',
        ];
    }

    /** Límite de clientes (0 = sin límite). Lo fija solo el administrador de la plataforma: no es asignable en masa. */
    public function hasCustomerLimit(): bool
    {
        return (int) $this->max_customers > 0;
    }

    public function isFull(?int $count = null): bool
    {
        return $this->hasCustomerLimit() && ($count ?? $this->customers()->count()) >= $this->max_customers;
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function passes(): HasMany
    {
        return $this->hasMany(LoyaltyPass::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /** Reservas activadas por la plataforma (no es asignable en masa; no lo toca el dueño). */
    public function bookingEnabled(): bool
    {
        return (bool) $this->booking_enabled;
    }

    /**
     * Enlace de reservas para tarjeta, Wallets y web: el módulo interno si está activo (y la barbería no
     * está suspendida); si no, el enlace externo configurado (puede ser null).
     */
    public function bookingLinkUrl(): ?string
    {
        if ($this->bookingEnabled() && ! $this->isSuspended()) {
            return route('booking.create', $this);
        }

        return $this->booking_url ?: null;
    }

    public function bookingTimezone(): string
    {
        return $this->booking_timezone ?: 'Europe/Madrid';
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function closures(): HasMany
    {
        return $this->hasMany(ShopClosure::class);
    }

    /** Miembros del equipo que pueden recibir citas (solo dueños y barberos de esta barbería). */
    public function bookableStaff(): HasMany
    {
        return $this->hasMany(User::class)
            ->whereIn('role', [User::ROLE_OWNER, User::ROLE_BARBER])
            ->where('accepts_bookings', true);
    }

    public function hasLocation(): bool
    {
        return $this->lat !== null && $this->lng !== null;
    }

    /** Lista de horarios (una línea por franja). */
    public function hoursLines(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $this->hours))));
    }
}
