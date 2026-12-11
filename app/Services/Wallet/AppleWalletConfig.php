<?php

namespace App\Services\Wallet;

use App\Exceptions\WalletNotConfiguredException;
use App\Models\WalletSettings;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Credenciales de Apple Wallet. Prioridad:
 *  1) Las subidas desde el panel de empresa (tabla wallet_settings, cifradas).
 *  2) Las rutas a ficheros PEM del .env (APPLE_PASS_CERT_PATH, ...).
 * El certificado intermedio Apple WWDR G4 va incluido en resources/certs.
 */
final class AppleWalletConfig
{
    /** @var list<string> */
    private array $tempFiles = [];

    public function __construct(private readonly array $config) {}

    public static function fromConfig(): self
    {
        $env = (array) config('barberpass.apple');
        $wwdr = self::resolvePath($env['wwdr'] ?? null) ?: resource_path('certs/AppleWWDRCAG4.pem');

        $settings = self::settings();
        if ($settings?->hasApple()) {
            return new self([
                'source' => 'panel',
                'pass_type_id' => $settings->apple_pass_type_id,
                'team_id' => $settings->apple_team_id,
                'certificate' => $settings->apple_certificate,
                'private_key' => $settings->apple_private_key,
                'key_password' => '',
                'wwdr' => $wwdr,
                'apns_host' => $settings->apple_sandbox ? 'https://api.sandbox.push.apple.com' : 'https://api.push.apple.com',
                'expires_at' => $settings->apple_certificate_expires_at,
            ]);
        }

        $read = fn (?string $p) => ($p = self::resolvePath($p)) && is_readable($p) ? (string) file_get_contents($p) : null;

        return new self([
            'source' => 'env',
            'pass_type_id' => $env['pass_type_id'] ?? null,
            'team_id' => $env['team_id'] ?? null,
            'certificate' => $read($env['certificate'] ?? null),
            'private_key' => $read($env['private_key'] ?? null),
            'key_password' => (string) ($env['key_password'] ?? ''),
            'wwdr' => $wwdr,
            'apns_host' => $env['apns_host'] ?? 'https://api.push.apple.com',
        ]);
    }

    public static function settings(): ?WalletSettings
    {
        try {
            return Schema::hasTable('wallet_settings') ? WalletSettings::find(1) : null;
        } catch (Throwable) {
            return null;
        }
    }

    public function isConfigured(): bool
    {
        foreach (['pass_type_id', 'team_id', 'certificate', 'private_key'] as $k) {
            if (empty($this->config[$k])) {
                return false;
            }
        }

        return is_readable($this->wwdrPath());
    }

    public function ensureConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new WalletNotConfiguredException('apple');
        }
    }

    public function source(): string
    {
        return $this->config['source'] ?? 'env';
    }

    public function passTypeId(): string
    {
        return (string) $this->config['pass_type_id'];
    }

    public function teamId(): string
    {
        return (string) $this->config['team_id'];
    }

    public function certificatePem(): string
    {
        return (string) $this->config['certificate'];
    }

    public function privateKeyPem(): string
    {
        return (string) $this->config['private_key'];
    }

    public function keyPassword(): string
    {
        return (string) ($this->config['key_password'] ?? '');
    }

    public function wwdrPath(): string
    {
        return (string) $this->config['wwdr'];
    }

    public function apnsHost(): string
    {
        return rtrim((string) ($this->config['apns_host'] ?? 'https://api.push.apple.com'), '/');
    }

    /** cURL necesita ficheros: se crean temporales (0600) y se borran al terminar. */
    public function certificateFile(): string
    {
        return $this->tempFile($this->certificatePem());
    }

    public function privateKeyFile(): string
    {
        return $this->tempFile($this->privateKeyPem());
    }

    private function tempFile(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'bpk');
        file_put_contents($path, $contents);
        @chmod($path, 0600);
        $this->tempFiles[] = $path;

        return $path;
    }

    public function __destruct()
    {
        foreach ($this->tempFiles as $f) {
            @unlink($f);
        }
    }

    private static function resolvePath(?string $p): ?string
    {
        if (! $p) {
            return null;
        }

        return preg_match('#^([a-zA-Z]:)?[\\\\/]#', $p) ? $p : base_path($p);
    }
}
