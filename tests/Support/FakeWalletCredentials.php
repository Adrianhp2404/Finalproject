<?php

namespace Tests\Support;

use App\Services\Wallet\AppleWalletConfig;

/**
 * Genera certificados/claves de PRUEBA (autofirmados) en un directorio temporal.
 * Nunca se usan credenciales reales en los tests.
 */
trait FakeWalletCredentials
{
    private ?string $walletDir = null;

    private function opensslConfig(): array
    {
        return ['config' => resource_path('certs/openssl.cnf')];
    }

    private function walletDir(): string
    {
        return $this->walletDir ??= tap(sys_get_temp_dir().'/bp-test-'.bin2hex(random_bytes(4)), fn ($d) => mkdir($d));
    }

    protected function fakeAppleCredentials(): void
    {
        $dir = $this->walletDir();
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA] + $this->opensslConfig());
        $csr = openssl_csr_new(['commonName' => 'Pass Type ID: pass.test.barberpass'], $key, $this->opensslConfig());
        $cert = openssl_csr_sign($csr, null, $key, 1, $this->opensslConfig());
        openssl_x509_export_to_file($cert, "$dir/cert.pem");
        openssl_pkey_export_to_file($key, "$dir/key.pem", null, $this->opensslConfig());
        copy("$dir/cert.pem", "$dir/wwdr.pem");

        config(['barberpass.apple' => [
            'pass_type_id' => 'pass.test.barberpass',
            'team_id' => 'TEAMID1234',
            'certificate' => "$dir/cert.pem",
            'private_key' => "$dir/key.pem",
            'key_password' => '',
            'wwdr' => "$dir/wwdr.pem",
            'apns_host' => 'https://api.sandbox.push.apple.com',
        ]]);
        $this->app->forgetInstance(AppleWalletConfig::class);
    }

    protected function fakeGoogleCredentials(): array
    {
        $dir = $this->walletDir();
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA] + $this->opensslConfig());
        openssl_pkey_export($key, $pem, null, $this->opensslConfig());
        $json = ['type' => 'service_account', 'client_email' => 'wallet@test.iam.gserviceaccount.com', 'private_key' => $pem, 'private_key_id' => 'kid1'];
        file_put_contents("$dir/google.json", json_encode($json));

        config(['barberpass.google.issuer_id' => '3388000000000000000', 'barberpass.google.service_account' => "$dir/google.json"]);

        return ['public_key' => openssl_pkey_get_details($key)['key']];
    }

    protected function tearDown(): void
    {
        if ($this->walletDir && is_dir($this->walletDir)) {
            array_map('unlink', glob($this->walletDir.'/*'));
            rmdir($this->walletDir);
        }
        parent::tearDown();
    }
}
