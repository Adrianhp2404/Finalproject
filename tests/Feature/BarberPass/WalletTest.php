<?php

namespace Tests\Feature\BarberPass;

use App\Jobs\PushApplePassUpdate;
use App\Jobs\SyncGooglePass;
use App\Services\PassTokenService;
use App\Services\Stamps\StampService;
use App\Services\Wallet\ApplePushService;
use App\Services\Wallet\GoogleWalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\BarberPassHelpers;
use Tests\Support\FakeWalletCredentials;
use Tests\TestCase;
use ZipArchive;

class WalletTest extends TestCase
{
    use BarberPassHelpers, FakeWalletCredentials, RefreshDatabase;

    public function test_wallet_endpoints_return_503_without_credentials(): void
    {
        $pass = $this->passFor($this->shop());

        $this->get("/c/{$pass->public_id}/apple.pkpass")->assertStatus(503)->assertSee('Apple Wallet no está configurado');
        $this->get("/wallet/google/{$pass->public_id}")->assertStatus(503)->assertSee('Google Wallet no está configurado');
        $this->getJson('/wallet/apple/v1/passes/pass.x/'.$pass->public_id)->assertStatus(503)->assertJson(['code' => 'wallet_not_configured']);
    }

    public function test_strip_image_is_a_png_of_the_right_size(): void
    {
        $pass = $this->passFor($this->shop(), 3);

        foreach ([1 => [375, 123], 2 => [750, 246], 3 => [1125, 369]] as $scale => [$w, $h]) {
            $res = $this->get("/strip/{$pass->public_id}.png?s={$scale}&v={$pass->version}")->assertOk()->assertHeader('Content-Type', 'image/png');
            [$iw, $ih] = getimagesizefromstring($res->getContent());
            $this->assertSame([$w, $h], [$iw, $ih]);
        }
    }

    public function test_signed_pkpass_contains_expected_files_and_fields(): void
    {
        $this->fakeAppleCredentials();
        $shop = $this->shop(['name' => 'Navaja Fina', 'stamps_required' => 8]);
        $pass = $this->passFor($shop, 5);

        $res = $this->get("/c/{$pass->public_id}/apple.pkpass")->assertOk()->assertHeader('Content-Type', 'application/vnd.apple.pkpass');

        $file = tempnam(sys_get_temp_dir(), 'pk');
        file_put_contents($file, $res->getContent());
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($file) === true);

        foreach (['pass.json', 'manifest.json', 'signature', 'icon.png', 'icon@2x.png', 'strip.png', 'strip@2x.png', 'strip@3x.png'] as $name) {
            $this->assertNotFalse($zip->locateName($name), "Falta $name");
        }

        $manifest = json_decode($zip->getFromName('manifest.json'), true);
        $this->assertSame(sha1($zip->getFromName('pass.json')), $manifest['pass.json']);
        $this->assertSame("\x30", $zip->getFromName('signature')[0], 'Firma DER (SEQUENCE)');

        $json = json_decode($zip->getFromName('pass.json'), true);
        $this->assertSame($pass->public_id, $json['serialNumber']);
        $this->assertSame('5/8', $json['storeCard']['headerFields'][0]['value']);
        $this->assertSame(app(PassTokenService::class)->static($pass->public_id), $json['barcodes'][0]['message']);
        $this->assertSame(40.4168, $json['locations'][0]['latitude']);
        $this->assertSame(url('/wallet/apple'), $json['webServiceURL']);
        $zip->close();
        unlink($file);
    }

    public function test_apple_web_service_registration_flow(): void
    {
        $this->fakeAppleCredentials();
        $pass = $this->passFor($this->shop());
        $base = '/wallet/apple/v1';
        $auth = ['Authorization' => 'ApplePass '.app(PassTokenService::class)->appleAuthToken($pass->public_id)];
        $regUrl = "$base/devices/device123abc/registrations/pass.test.barberpass/{$pass->public_id}";

        $this->postJson($regUrl, ['pushToken' => str_repeat('ab', 32)])->assertUnauthorized();
        $this->postJson($regUrl, ['pushToken' => str_repeat('ab', 32)], ['Authorization' => 'ApplePass nope'])->assertUnauthorized();
        $this->postJson($regUrl, ['pushToken' => str_repeat('ab', 32)], $auth)->assertStatus(201);
        $this->postJson($regUrl, ['pushToken' => str_repeat('ab', 32)], $auth)->assertStatus(200);
        $this->assertSame(1, $pass->appleDevices()->count());

        $this->getJson("$base/devices/device123abc/registrations/pass.test.barberpass")
            ->assertOk()->assertJson(['serialNumbers' => [$pass->public_id]]);
        $this->getJson("$base/devices/device123abc/registrations/pass.test.barberpass?passesUpdatedSince=".(time() + 10))
            ->assertNoContent();

        $this->get("$base/passes/pass.test.barberpass/{$pass->public_id}", $auth)->assertOk();
        $this->get("$base/passes/pass.test.barberpass/{$pass->public_id}", $auth + ['If-Modified-Since' => now()->addMinute()->toRfc7231String()])->assertStatus(304);

        $this->deleteJson($regUrl, [], $auth)->assertOk();
        $this->assertSame(0, $pass->appleDevices()->count());
    }

    public function test_stamping_queues_wallet_sync_and_apns_push(): void
    {
        $this->fakeAppleCredentials();
        $this->fakeGoogleCredentials();
        Queue::fake();
        $pass = $this->passFor($this->shop());

        app(StampService::class)->stamp($pass, null, 'scanner', 'k');

        Queue::assertPushed(PushApplePassUpdate::class, fn ($job) => $job->passId === $pass->id);
        Queue::assertPushed(SyncGooglePass::class, fn ($job) => $job->passId === $pass->id);
    }

    public function test_apns_push_hits_device_and_drops_unregistered_tokens(): void
    {
        $this->fakeAppleCredentials();
        $pass = $this->passFor($this->shop());
        $pass->appleDevices()->create(['device_id' => 'devok', 'push_token' => 'aaaa']);
        $pass->appleDevices()->create(['device_id' => 'devgone', 'push_token' => 'bbbb']);

        Http::fake([
            '*/3/device/aaaa' => Http::response('', 200),
            '*/3/device/bbbb' => Http::response(['reason' => 'Unregistered'], 410),
        ]);

        (new PushApplePassUpdate($pass->id))->handle(app(ApplePushService::class));

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/3/device/aaaa') && $r->header('apns-topic')[0] === 'pass.test.barberpass');
        $this->assertDatabaseMissing('apple_devices', ['device_id' => 'devgone']);
        $this->assertDatabaseHas('apple_devices', ['device_id' => 'devok']);
    }

    public function test_google_save_link_is_a_valid_signed_jwt(): void
    {
        ['public_key' => $publicKey] = $this->fakeGoogleCredentials();
        $pass = $this->passFor($this->shop(), 2);

        $location = $this->get("/wallet/google/{$pass->public_id}")->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://pay.google.com/gp/v/save/', $location);

        [$h, $p, $s] = explode('.', substr($location, strlen('https://pay.google.com/gp/v/save/')));
        $dec = fn ($x) => base64_decode(strtr($x, '-_', '+/'));
        $this->assertSame(1, openssl_verify("$h.$p", $dec($s), $publicKey, OPENSSL_ALGO_SHA256));

        $claims = json_decode($dec($p), true);
        $this->assertSame('savetowallet', $claims['typ']);
        $object = $claims['payload']['loyaltyObjects'][0];
        $this->assertSame('3388000000000000000.'.$pass->public_id, $object['id']);
        $this->assertSame('2/10', $object['loyaltyPoints']['balance']['string']);
        $this->assertSame('QR_CODE', $object['barcode']['type']);
        $this->assertSame($object['classId'], $claims['payload']['loyaltyClasses'][0]['id']);
    }

    public function test_google_object_sync_patches_and_sends_message(): void
    {
        $this->fakeGoogleCredentials();
        $pass = $this->passFor($this->shop());
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'tkn', 'expires_in' => 3600]),
            'walletobjects.googleapis.com/*' => Http::response(['id' => 'ok']),
        ]);

        $this->assertTrue(app(GoogleWalletService::class)->syncObject($pass, ['header' => 'Promo', 'body' => '2x1']));

        Http::assertSent(fn (Request $r) => $r->method() === 'PATCH' && str_contains($r->url(), '/loyaltyObject/3388000000000000000.'.$pass->public_id) && $r->hasHeader('Authorization', 'Bearer tkn'));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/addMessage') && $r['message']['messageType'] === 'TEXT_AND_NOTIFY');
    }

    public function test_google_object_not_yet_saved_is_skipped(): void
    {
        $this->fakeGoogleCredentials();
        $pass = $this->passFor($this->shop());
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'tkn']),
            'walletobjects.googleapis.com/*' => Http::response(['error' => 'not found'], 404),
        ]);

        $this->assertFalse(app(GoogleWalletService::class)->syncObject($pass, ['header' => 'x', 'body' => 'y']));
        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/addMessage'));
    }

    public function test_google_sync_retries_without_hero_image_when_google_cannot_load_it(): void
    {
        $this->fakeGoogleCredentials();
        $pass = $this->passFor($this->shop());
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'tkn']),
            'walletobjects.googleapis.com/*' => Http::sequence()
                ->push(['error' => ['code' => 400, 'message' => 'Image cannot be loaded. Invalid image URL: https://x']], 400)
                ->push(['id' => 'ok']),
        ]);

        $this->assertTrue(app(GoogleWalletService::class)->syncObject($pass));
        Http::assertSent(fn (Request $r) => $r->method() === 'PATCH' && ! isset($r['heroImage']));
    }

    public function test_google_failure_never_breaks_request_with_sync_queue(): void
    {
        config(['queue.default' => 'sync']);
        $this->fakeGoogleCredentials();
        $pass = $this->passFor($this->shop());
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'tkn']),
            'walletobjects.googleapis.com/*' => Http::response(['error' => 'boom'], 500),
        ]);

        SyncGooglePass::dispatchSync($pass->id); // no lanza excepción
        $this->assertTrue(true);
    }
}
