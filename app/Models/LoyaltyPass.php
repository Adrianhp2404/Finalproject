<?php

namespace App\Models;

use Database\Factories\LoyaltyPassFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Tarjeta de fidelidad de un cliente (tabla `passes`).
 *
 * @property int $id
 * @property string $public_id
 * @property int $stamps
 * @property int $version
 * @property Barbershop $barbershop
 * @property Customer $customer
 */
class LoyaltyPass extends Model
{
    /** @use HasFactory<LoyaltyPassFactory> */
    use HasFactory;

    protected $table = 'passes';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'stamps' => 'integer',
            'total_stamps' => 'integer',
            'rewards_redeemed' => 'integer',
            'version' => 'integer',
            'google_app_link' => 'boolean',
            'pending_referral_stamps' => 'integer',
            'last_stamp_at' => 'datetime',
            'last_reminder_at' => 'datetime',
            'message_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (LoyaltyPass $pass) {
            $pass->public_id ??= bin2hex(random_bytes(16)); // 128 bits
            $pass->referral_code ??= self::newReferralCode();
        });
    }

    /** Próxima cita confirmada y futura del cliente en esta barbería. */
    public function nextBooking(): ?Booking
    {
        if (! $this->customer_id) {
            return null;
        }

        return Booking::where('barbershop_id', $this->barbershop_id)
            ->where('customer_id', $this->customer_id)
            ->where('status', Booking::STATUS_CONFIRMED)
            ->where('starts_at', '>', now()->utc())
            ->orderBy('starts_at')
            ->first();
    }

    public static function newReferralCode(): string
    {
        // Sin caracteres ambiguos (0/O, 1/I).
        do {
            $code = '';
            $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
            for ($i = 0; $i < 7; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (self::where('referral_code', $code)->exists());

        return $code;
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function barbershop(): BelongsTo
    {
        return $this->belongsTo(Barbershop::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'pass_id');
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(self::class, 'referred_by');
    }

    public function appleDevices(): BelongsToMany
    {
        return $this->belongsToMany(AppleDevice::class, 'apple_registrations', 'pass_id', 'apple_device_id')
            ->withTimestamps();
    }

    public function isComplete(): bool
    {
        return $this->stamps >= $this->barbershop->stamps_required;
    }

    public function remaining(): int
    {
        return max(0, $this->barbershop->stamps_required - $this->stamps);
    }

    /** Identificador corto legible (para mostrar bajo el QR). */
    public function shortId(): string
    {
        return Str::upper(substr($this->public_id, 0, 8));
    }

    public function bumpVersion(): void
    {
        $this->version++;
    }

    public function referralUrl(): string
    {
        return route('onboarding.show', ['barbershop' => $this->barbershop->slug, 'ref' => $this->referral_code]);
    }

    /** Texto de estado que también se usa en Wallet. */
    public function statusText(): string
    {
        if ($this->isComplete()) {
            return '¡Tarjeta completa! Pide tu premio';
        }
        $left = $this->remaining();

        return $left === 1 ? 'Te falta 1 sello para el premio' : "Te faltan {$left} sellos para el premio";
    }
}
