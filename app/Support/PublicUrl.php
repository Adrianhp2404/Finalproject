<?php

namespace App\Support;

/**
 * Apple y Google descargan imágenes y llaman al servidor: APP_URL tiene que ser
 * HTTPS y accesible desde Internet (no .test, localhost ni IP privada).
 */
final class PublicUrl
{
    /** @return array{ok: bool, url: string, reason: ?string} */
    public static function check(): array
    {
        $url = (string) config('app.url');
        $host = (string) parse_url($url, PHP_URL_HOST);
        $reason = match (true) {
            ! str_starts_with($url, 'https://') => 'APP_URL no usa HTTPS.',
            $host === 'localhost' || str_ends_with($host, '.test') || str_ends_with($host, '.local') || str_ends_with($host, '.localhost') => "«{$host}» solo existe en este ordenador: Apple y Google no pueden acceder.",
            filter_var($host, FILTER_VALIDATE_IP) && ! filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) => 'APP_URL es una IP privada.',
            default => null,
        };

        return ['ok' => $reason === null, 'url' => $url, 'reason' => $reason];
    }
}
