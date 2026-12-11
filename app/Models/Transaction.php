<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transaction extends Model
{
    public const UPDATED_AT = null;

    public const TYPE_STAMP = 'stamp';

    public const TYPE_ADJUST = 'adjust';

    public const TYPE_REDEEM = 'redeem';

    public const TYPE_REFERRAL = 'referral_bonus';

    /** Métodos actuales. Los registros antiguos pueden tener 'nfc_tag' o 'web_nfc' (NFC ya retirado). */
    public const METHODS = ['scanner', 'manual', 'referral'];

    protected $fillable = [
        'pass_id', 'barbershop_id', 'type', 'method', 'delta', 'staff_id', 'note', 'idempotency_key',
    ];

    protected function casts(): array
    {
        return ['delta' => 'integer', 'created_at' => 'datetime'];
    }

    public function pass(): BelongsTo
    {
        return $this->belongsTo(LoyaltyPass::class, 'pass_id');
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }

    public function label(): string
    {
        return match ($this->type) {
            self::TYPE_STAMP => 'Sello',
            self::TYPE_ADJUST => $this->delta >= 0 ? 'Ajuste +' : 'Ajuste −',
            self::TYPE_REDEEM => 'Premio canjeado',
            self::TYPE_REFERRAL => 'Bonus referido',
            default => $this->type,
        };
    }

    public function methodLabel(): string
    {
        return match ($this->method) {
            'scanner' => 'Escáner QR',
            'nfc_tag', 'web_nfc' => 'NFC (antiguo)',
            'manual' => 'Manual',
            'referral' => 'Referido',
            default => $this->method,
        };
    }
}
