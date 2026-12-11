<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cita. starts_at / ends_at están en UTC; usa localStart()/localEnd() para mostrarlas.
 */
class Booking extends Model
{
    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_NO_SHOW = 'no_show';

    public const SOURCE_ONLINE = 'online';

    public const SOURCE_PANEL = 'panel';

    /** Todo se asigna explícitamente desde BookingService. */
    protected $guarded = ['*'];

    protected $hidden = ['manage_token'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
            'reminder_opt_out' => 'boolean',
            'duration_minutes' => 'integer',
            'price_cents' => 'integer',
            'sequence' => 'integer',
        ];
    }

    public function barbershop(): BelongsTo
    {
        return $this->belongsTo(Barbershop::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function isConfirmed(): bool
    {
        return $this->status === self::STATUS_CONFIRMED;
    }

    public function localStart(?Barbershop $shop = null): CarbonImmutable
    {
        return CarbonImmutable::instance($this->starts_at)->setTimezone(($shop ?? $this->barbershop)->bookingTimezone());
    }

    public function localEnd(?Barbershop $shop = null): CarbonImmutable
    {
        return CarbonImmutable::instance($this->ends_at)->setTimezone(($shop ?? $this->barbershop)->bookingTimezone());
    }

    /** ¿Todavía se puede cancelar/cambiar desde el enlace público (límite de horas antes de la cita)? */
    public function isChangeableByCustomer(?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now('UTC');

        return $this->isConfirmed()
            && CarbonImmutable::instance($this->starts_at)->subHours((int) $this->barbershop->booking_cancel_hours)->greaterThan($now);
    }

    /** «Mar 16 mar · 10:00 · Corte» en la zona horaria de la barbería (para los Wallets). */
    public function walletLabel(?Barbershop $shop = null): string
    {
        $start = $this->localStart($shop)->locale('es');

        return ucfirst(str_replace('.', '', $start->translatedFormat('D j M'))).' · '.$start->format('H:i').' · '.$this->service_name;
    }

    public function manageUrl(): string
    {
        return route('booking.show', $this->manage_token);
    }

    public function priceLabel(): ?string
    {
        return Service::formatPrice($this->price_cents);
    }
}
