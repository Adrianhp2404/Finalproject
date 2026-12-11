<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

/**
 * Como el cast "encrypted", pero si el valor se cifró con otra APP_KEY
 * (p. ej. tras reinstalar el servidor) devuelve null en vez de romper la web:
 * la credencial cuenta como "no configurada" y basta con volver a subirla.
 */
class SafeEncrypted implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            // Sin datos sensibles en el log: solo qué campo no se pudo leer.
            Log::warning('Credencial cifrada ilegible (¿APP_KEY cambiada?): se trata como no configurada.', ['model' => $model::class, 'field' => $key]);

            return null;
        }
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : Crypt::encryptString((string) $value);
    }
}
