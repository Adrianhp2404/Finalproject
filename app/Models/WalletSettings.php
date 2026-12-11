<?php

namespace App\Models;

use App\Casts\SafeEncrypted;
use Illuminate\Database\Eloquent\Model;

/**
 * Credenciales de Apple/Google Wallet configuradas desde el panel de empresa.
 * Los campos sensibles se cifran en la base de datos con APP_KEY.
 */
class WalletSettings extends Model
{
    protected $table = 'wallet_settings';

    /** Solo las usa código del panel de empresa (nunca datos de formularios sin validar). */
    protected $fillable = [
        'apple_team_id', 'apple_pass_type_id', 'apple_certificate', 'apple_private_key', 'apple_certificate_expires_at', 'apple_sandbox',
        'google_issuer_id', 'google_service_account', 'google_client_email',
        'mail_host', 'mail_port', 'mail_username', 'mail_password', 'mail_encryption', 'mail_from_address', 'mail_from_name',
    ];

    protected $hidden = ['apple_certificate', 'apple_private_key', 'google_service_account', 'mail_password', 'cron_token'];

    protected function casts(): array
    {
        return [
            'apple_certificate' => SafeEncrypted::class,
            'apple_private_key' => SafeEncrypted::class,
            'google_service_account' => SafeEncrypted::class,
            'mail_password' => SafeEncrypted::class,
            'cron_token' => SafeEncrypted::class,
            'mail_port' => 'integer',
            'apple_certificate_expires_at' => 'datetime',
            'apple_sandbox' => 'boolean',
        ];
    }

    public static function current(): self
    {
        return static::query()->find(1) ?? (new static)->forceFill(['id' => 1]);
    }

    /** Campos cifrados que tienen valor en la base de datos pero no se pueden descifrar (APP_KEY cambiada). */
    public function unreadableFields(): array
    {
        $labels = ['apple_certificate' => 'Apple: certificado', 'apple_private_key' => 'Apple: clave privada', 'google_service_account' => 'Google: clave JSON', 'mail_password' => 'Correo: contraseña SMTP'];

        return array_values(array_filter($labels, fn ($label, $field) => filled($this->getRawOriginal($field)) && $this->{$field} === null, ARRAY_FILTER_USE_BOTH));
    }

    public function hasApple(): bool
    {
        return filled($this->apple_team_id) && filled($this->apple_pass_type_id)
            && filled($this->apple_certificate) && filled($this->apple_private_key);
    }

    public function hasGoogle(): bool
    {
        return filled($this->google_issuer_id) && filled($this->google_service_account);
    }

    /** SMTP completo y con contraseña legible. */
    public function hasMail(): bool
    {
        return filled($this->mail_host) && filled($this->mail_port) && filled($this->mail_username)
            && filled($this->mail_password) && in_array($this->mail_encryption, ['tls', 'ssl'], true)
            && filled($this->mail_from_address);
    }
}
