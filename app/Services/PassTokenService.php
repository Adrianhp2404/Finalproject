<?php

namespace App\Services;

use App\Exceptions\InvalidPassTokenException;
use Illuminate\Support\Str;

/**
 * Tokens firmados (HMAC-SHA256) que se codifican en los QR de las tarjetas.
 *
 * Formato: BP1.{public_id}.{ventana}.{mac}
 *  - Dinámico (tarjeta web): ventana = floor(time / 30). Caduca en ~60 s.
 *  - Estático (Apple/Google Wallet): ventana = 0 y mac sobre "{public_id}.static".
 *    No caduca: el escáner pide confirmación al barbero antes de sellar.
 *
 * Cada pase tiene su propia clave derivada de APP_KEY, por lo que filtrar el
 * token de un pase no permite fabricar tokens de otro.
 */
class PassTokenService
{
    public const PREFIX = 'BP1';

    private const MAC_LENGTH = 22; // ~128 bits en base64url

    public function __construct(private readonly string $appKey) {}

    public function window(?int $timestamp = null): int
    {
        return intdiv($timestamp ?? time(), (int) config('barberpass.token_window', 30));
    }

    public function dynamic(string $publicId, ?int $timestamp = null): string
    {
        $window = $this->window($timestamp);

        return implode('.', [self::PREFIX, $publicId, $window, $this->mac($publicId, (string) $window)]);
    }

    public function static(string $publicId): string
    {
        return implode('.', [self::PREFIX, $publicId, 0, $this->mac($publicId, 'static')]);
    }

    /**
     * Valida un token y devuelve sus partes.
     *
     * @return array{public_id: string, window: int, static: bool}
     *
     * @throws InvalidPassTokenException
     */
    public function parse(string $token, ?int $now = null): array
    {
        $parts = explode('.', trim($token));
        if (count($parts) !== 4 || $parts[0] !== self::PREFIX) {
            throw new InvalidPassTokenException('invalid');
        }
        [, $publicId, $window, $mac] = $parts;

        if (! preg_match('/^[a-f0-9]{32}$/', $publicId) || ! ctype_digit($window) || strlen($window) > 12) {
            throw new InvalidPassTokenException('invalid');
        }

        if ($window === '0') {
            if (! hash_equals($this->mac($publicId, 'static'), $mac)) {
                throw new InvalidPassTokenException('invalid');
            }

            return ['public_id' => $publicId, 'window' => 0, 'static' => true];
        }

        if (! hash_equals($this->mac($publicId, $window), $mac)) {
            throw new InvalidPassTokenException('invalid');
        }

        $current = $this->window($now);
        $w = (int) $window;
        if ($w > $current || $w < $current - 1) {
            throw new InvalidPassTokenException('expired');
        }

        return ['public_id' => $publicId, 'window' => $w, 'static' => false];
    }

    /** Token de autenticación del web service de Apple Wallet para un pase. */
    public function appleAuthToken(string $publicId): string
    {
        return hash_hmac('sha256', 'apple-auth:'.$publicId, $this->baseKey());
    }

    private function mac(string $publicId, string $payload): string
    {
        $passKey = hash_hmac('sha256', 'pass:'.$publicId, $this->baseKey(), true);
        $raw = hash_hmac('sha256', $publicId.'.'.$payload, $passKey, true);

        return substr(rtrim(strtr(base64_encode($raw), '+/', '-_'), '='), 0, self::MAC_LENGTH);
    }

    private function baseKey(): string
    {
        $key = Str::startsWith($this->appKey, 'base64:')
            ? base64_decode(substr($this->appKey, 7))
            : $this->appKey;

        return hash_hmac('sha256', 'barberpass-tokens-v1', $key, true);
    }
}
