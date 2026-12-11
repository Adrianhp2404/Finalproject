<?php

namespace Tests\Feature\BarberPass;

use App\Models\User;
use App\Models\WalletSettings;
use App\Services\Wallet\AppleWalletConfig;
use App\Services\Wallet\GoogleWalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\BarberPassHelpers;
use Tests\TestCase;

/**
 * Alta de credenciales desde el panel de empresa. Se genera una CA de prueba
 * que hace de "Apple WWDR" para poder validar la cadena sin certificados reales.
 */
class WalletSetupTest extends TestCase
{
    use BarberPassHelpers, RefreshDatabase;

    private array $cnf;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cnf = ['config' => resource_path('certs/openssl.cnf')];
        $this->dir = sys_get_temp_dir().'/bp-setup-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*'));
        rmdir($this->dir);
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::factory()->create(['is_platform_admin' => true]);
    }

    /** @return array{p12: string, wwdr: string} */
    private function makeCertificates(bool $signedByCa = true): array
    {
        $caKey = openssl_pkey_new(['private_key_bits' => 2048] + $this->cnf);
        $caCert = openssl_csr_sign(openssl_csr_new(['commonName' => 'Test WWDR'], $caKey, $this->cnf), null, $caKey, 30, $this->cnf);
        openssl_x509_export_to_file($caCert, $this->dir.'/wwdr.pem');

        $key = openssl_pkey_new(['private_key_bits' => 2048] + $this->cnf);
        $csr = openssl_csr_new(['UID' => 'pass.es.prueba.fidelidad', 'commonName' => 'Pass Type ID: pass.es.prueba.fidelidad', 'OU' => 'TEAM123456', 'O' => 'Prueba', 'C' => 'ES'], $key, $this->cnf);
        $cert = $signedByCa
            ? openssl_csr_sign($csr, $caCert, $caKey, 365, $this->cnf)
            : openssl_csr_sign($csr, null, $key, 365, $this->cnf);

        openssl_pkcs12_export($cert, $p12, $key, 'secreto');
        file_put_contents($this->dir.'/pass.p12', $p12);
        config(['barberpass.apple.wwdr' => $this->dir.'/wwdr.pem']);

        return ['p12' => $this->dir.'/pass.p12', 'wwdr' => $this->dir.'/wwdr.pem'];
    }

    public function test_apple_p12_is_validated_stored_encrypted_and_checked_with_apns(): void
    {
        $files = $this->makeCertificates();
        Http::fake(['*/3/device/*' => Http::response(['reason' => 'BadDeviceToken'], 400)]);

        $this->actingAs($this->admin())->post('/empresa/wallet/apple', [
            'apple_p12' => new UploadedFile($files['p12'], 'pass.p12', null, null, true),
            'apple_password' => 'secreto',
        ])->assertSessionHas('status', fn ($s) => str_contains($s, 'Apple acepta el certificado'));

        $settings = WalletSettings::find(1);
        $this->assertSame('pass.es.prueba.fidelidad', $settings->apple_pass_type_id);
        $this->assertSame('TEAM123456', $settings->apple_team_id);
        $raw = DB::table('wallet_settings')->value('apple_private_key');
        $this->assertStringNotContainsString('PRIVATE KEY', $raw, 'La clave se guarda cifrada');

        $config = AppleWalletConfig::fromConfig();
        $this->assertTrue($config->isConfigured());
        $this->assertSame('panel', $config->source());

        // Con esas credenciales ya se genera un .pkpass firmado.
        $pass = $this->passFor($this->shop());
        $this->get("/c/{$pass->public_id}/apple.pkpass")->assertOk()->assertHeader('Content-Type', 'application/vnd.apple.pkpass');
    }

    public function test_apple_rejects_wrong_password_and_untrusted_certificates(): void
    {
        $files = $this->makeCertificates(signedByCa: false);
        $admin = $this->admin();

        $this->actingAs($admin)->post('/empresa/wallet/apple', [
            'apple_p12' => new UploadedFile($files['p12'], 'pass.p12', null, null, true),
            'apple_password' => 'mala',
        ])->assertSessionHasErrors('apple_p12');

        $this->actingAs($admin)->post('/empresa/wallet/apple', [
            'apple_p12' => new UploadedFile($files['p12'], 'pass.p12', null, null, true),
            'apple_password' => 'secreto',
        ])->assertSessionHasErrors('apple');

        $this->assertFalse(WalletSettings::current()->hasApple());
    }

    public function test_google_credentials_are_stored_and_verified(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048] + $this->cnf);
        openssl_pkey_export($key, $pem, null, $this->cnf);
        file_put_contents($this->dir.'/sa.json', json_encode(['type' => 'service_account', 'client_email' => 'wallet@proyecto.iam.gserviceaccount.com', 'private_key' => $pem, 'private_key_id' => 'k1']));
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'tkn']),
            'walletobjects.googleapis.com/*/issuer/*' => Http::response(['name' => 'Mi Empresa']),
        ]);

        $this->actingAs($this->admin())->post('/empresa/wallet/google', [
            'google_issuer_id' => '3388000000022222222',
            'google_json' => new UploadedFile($this->dir.'/sa.json', 'sa.json', 'application/json', null, true),
        ])->assertSessionHas('status', fn ($s) => str_contains($s, 'Emisor: Mi Empresa'));

        $google = app(GoogleWalletService::class);
        $this->assertTrue($google->isConfigured());
        $this->assertSame('3388000000022222222', $google->issuerId());
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/issuer/3388000000022222222'));
    }

    public function test_google_rejects_invalid_json(): void
    {
        file_put_contents($this->dir.'/bad.json', '{"type":"authorized_user"}');
        $this->actingAs($this->admin())->post('/empresa/wallet/google', [
            'google_issuer_id' => '3388000000022222222',
            'google_json' => new UploadedFile($this->dir.'/bad.json', 'bad.json', 'application/json', null, true),
        ])->assertSessionHasErrors('google_json');
    }

    public function test_wallet_settings_page_is_admin_only(): void
    {
        $this->actingAs($this->owner($this->shop()))->get('/empresa/wallet')->assertForbidden();
        $this->actingAs($this->admin())->get('/empresa/wallet')->assertOk()->assertSee('Apple Wallet');
    }
}
