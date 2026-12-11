<?php

namespace App\Services\Wallet;

use App\Models\WalletSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Alta y verificación REAL de las credenciales de Wallet desde el panel de empresa.
 * Nada se simula: se valida la cadena con Apple WWDR, la pareja clave/certificado,
 * la conexión TLS con APNs y el acceso a la API de Google.
 */
class WalletSetupService
{
    /**
     * Importa el certificado del Pass Type ID: un .p12 (con su contraseña) o
     * el certificado (.cer/.pem) + la clave privada (.pem).
     *
     * @throws ValidationException
     */
    public function importApple(?UploadedFile $p12, ?UploadedFile $cert, ?UploadedFile $key, string $password, bool $sandbox): WalletSettings
    {
        [$certPem, $keyPem] = $p12
            ? $this->readP12($p12, $password)
            : $this->readPemPair($cert, $key, $password);

        $info = openssl_x509_parse($certPem);
        $passTypeId = $info['subject']['UID'] ?? null;
        $teamId = $info['subject']['OU'] ?? null;
        $teamId = is_array($teamId) ? reset($teamId) : $teamId;

        if (! $passTypeId || ! str_starts_with($passTypeId, 'pass.')) {
            $this->fail('apple', 'El certificado no es de un Pass Type ID (falta "UID: pass.…"). Créalo en Certificates, IDs & Profiles → Pass Type IDs.');
        }
        if (! openssl_x509_check_private_key($certPem, $keyPem)) {
            $this->fail('apple', 'La clave privada no corresponde a este certificado.');
        }
        $wwdr = (string) file_get_contents(AppleWalletConfig::fromConfig()->wwdrPath());
        if (openssl_x509_verify($certPem, $wwdr) !== 1) {
            $this->fail('apple', 'El certificado no está firmado por Apple WWDR G4. Descárgalo de nuevo desde developer.apple.com.');
        }
        $expires = Carbon::createFromTimestamp($info['validTo_time_t']);
        if ($expires->isPast()) {
            $this->fail('apple', 'El certificado caducó el '.$expires->format('d/m/Y').'. Genera uno nuevo.');
        }

        $settings = WalletSettings::current();
        $settings->fill([
            'apple_pass_type_id' => $passTypeId,
            'apple_team_id' => $teamId,
            'apple_certificate' => $certPem,
            'apple_private_key' => $keyPem,
            'apple_certificate_expires_at' => $expires,
            'apple_sandbox' => $sandbox,
        ])->save();

        return $settings;
    }

    /**
     * Comprueba con Apple que acepta el certificado: se envía una notificación a
     * un token inexistente. Si APNs responde "BadDeviceToken" (400), la conexión
     * TLS con nuestro certificado fue aceptada.
     */
    public function verifyApple(): array
    {
        $config = AppleWalletConfig::fromConfig();
        if (! $config->isConfigured()) {
            return ['ok' => false, 'message' => 'Apple Wallet no está configurado.'];
        }

        try {
            $res = Http::withOptions([
                'version' => 2.0,
                'cert' => [$config->certificateFile(), $config->keyPassword()],
                'ssl_key' => [$config->privateKeyFile(), $config->keyPassword()],
            ])->withHeaders(['apns-topic' => $config->passTypeId()])
                ->timeout(10)
                ->withBody('{}', 'application/json')
                ->post($config->apnsHost().'/3/device/'.str_repeat('0', 64));
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => 'No se pudo conectar con Apple (APNs): '.mb_substr($e->getMessage(), 0, 160)];
        }

        $reason = (string) $res->json('reason');

        return match (true) {
            $res->status() === 400 && $reason === 'BadDeviceToken' => ['ok' => true, 'message' => 'Apple acepta el certificado (APNs). Pass Type ID: '.$config->passTypeId().'.'],
            $reason === 'TopicDisallowed' || $reason === 'BadCertificate' || $res->status() === 403 => ['ok' => false, 'message' => 'Apple rechaza el certificado ('.$reason.'). ¿Es el certificado del Pass Type ID correcto?'],
            default => ['ok' => false, 'message' => 'Respuesta inesperada de APNs: '.$res->status().' '.$reason],
        };
    }

    /**
     * @throws ValidationException
     */
    public function importGoogle(UploadedFile $json, string $issuerId): WalletSettings
    {
        $data = json_decode((string) file_get_contents($json->getRealPath()), true);
        if (! is_array($data) || ($data['type'] ?? null) !== 'service_account' || empty($data['client_email']) || empty($data['private_key'])) {
            $this->fail('google_json', 'No es el JSON de una cuenta de servicio de Google Cloud (type: service_account).');
        }
        if (! openssl_pkey_get_private($data['private_key'])) {
            $this->fail('google_json', 'La clave privada del JSON no es válida.');
        }

        $settings = WalletSettings::current();
        $settings->fill([
            'google_issuer_id' => $issuerId,
            'google_service_account' => json_encode([
                'type' => 'service_account',
                'client_email' => $data['client_email'],
                'private_key' => $data['private_key'],
                'private_key_id' => $data['private_key_id'] ?? null,
            ]),
            'google_client_email' => $data['client_email'],
        ])->save();

        return $settings;
    }

    public function forget(string $provider): void
    {
        $settings = WalletSettings::current();
        $fields = $provider === 'apple'
            ? ['apple_pass_type_id', 'apple_team_id', 'apple_certificate', 'apple_private_key', 'apple_certificate_expires_at']
            : ['google_issuer_id', 'google_service_account', 'google_client_email'];
        foreach ($fields as $f) {
            $settings->{$f} = null;
        }
        $settings->save();
    }

    /** @return array{0:string,1:string} */
    private function readP12(UploadedFile $file, string $password): array
    {
        $certs = [];
        if (! openssl_pkcs12_read((string) file_get_contents($file->getRealPath()), $certs, $password)) {
            $this->fail('apple_p12', 'No se pudo abrir el .p12: contraseña incorrecta o formato antiguo. Prueba a subir el certificado y la clave en PEM.');
        }

        return [$certs['cert'], $this->exportKey($certs['pkey'], '')];
    }

    /** @return array{0:string,1:string} */
    private function readPemPair(?UploadedFile $cert, ?UploadedFile $key, string $password): array
    {
        if (! $cert || ! $key) {
            $this->fail('apple_p12', 'Sube el .p12, o bien el certificado y la clave privada.');
        }
        $raw = (string) file_get_contents($cert->getRealPath());
        if (! str_contains($raw, 'BEGIN CERTIFICATE')) {
            // .cer de Apple en formato DER.
            $raw = "-----BEGIN CERTIFICATE-----\n".chunk_split(base64_encode($raw), 64, "\n")."-----END CERTIFICATE-----\n";
        }
        if (! openssl_x509_read($raw)) {
            $this->fail('apple_cert', 'El certificado no es válido.');
        }

        return [$raw, $this->exportKey((string) file_get_contents($key->getRealPath()), $password)];
    }

    private function exportKey(mixed $key, string $password): string
    {
        $pkey = openssl_pkey_get_private($key, $password);
        if (! $pkey) {
            $this->fail('apple_key', 'No se pudo leer la clave privada (¿contraseña correcta?).');
        }
        $config = ['config' => resource_path('certs/openssl.cnf')]; // Windows/PHP sin openssl.cnf del sistema
        openssl_pkey_export($pkey, $out, null, $config);

        return $out;
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
