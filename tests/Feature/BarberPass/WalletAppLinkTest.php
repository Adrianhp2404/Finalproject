<?php

namespace Tests\Feature\BarberPass;

use App\Models\LoyaltyPass;
use App\Models\User;
use App\Services\Wallet\GoogleWalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\BarberPassHelpers;
use Tests\Support\BookingHelpers;
use Tests\Support\FakeWalletCredentials;
use Tests\TestCase;

class WalletAppLinkTest extends TestCase
{
    use BarberPassHelpers, BookingHelpers, FakeWalletCredentials, RefreshDatabase;

    private function payload(LoyaltyPass $pass): array
    {
        return app(GoogleWalletService::class)->objectPayload($pass->fresh(['barbershop', 'customer']));
    }

    private function uri(array $payload): string
    {
        return $payload['appLinkData']['webAppLinkInfo']['appTarget']['targetUri']['uri'];
    }

    public function test_app_link_uses_internal_booking_url_when_enabled(): void
    {
        $shop = $this->bookingShop(['booking_url' => 'https://externo.test/r']);
        $payload = $this->payload($this->passFor($shop));

        $this->assertSame(route('booking.create', $shop), $this->uri($payload));
        $this->assertSame('Reservar cita', $payload['appLinkData']['webAppLinkInfo']['title']['defaultValue']['value']);
        $this->assertArrayHasKey('linksModuleData', $payload);
    }

    public function test_app_link_absent_without_any_booking_url(): void
    {
        $shop = $this->shop(['booking_enabled' => false, 'booking_url' => null]);
        $this->assertArrayNotHasKey('appLinkData', $this->payload($this->passFor($shop)));
    }

    public function test_app_link_uses_external_url_when_disabled(): void
    {
        $shop = $this->shop(['booking_enabled' => false, 'booking_url' => 'https://externo.test/r']);
        $this->assertSame('https://externo.test/r', $this->uri($this->payload($this->passFor($shop))));
    }

    private function fakeOk(): void
    {
        $this->fakeGoogleCredentials();
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'tkn']),
            'walletobjects.googleapis.com/*' => Http::response([]),
        ]);
    }

    public function test_shop_that_never_had_a_link_keeps_using_patch(): void
    {
        $this->fakeOk();
        $pass = $this->passFor($this->shop(['booking_enabled' => false, 'booking_url' => null]));
        $this->assertTrue(app(GoogleWalletService::class)->syncObject($pass));
        Http::assertSent(fn (Request $r) => $r->method() === 'PATCH' && ! isset($r->data()['appLinkData']));
        Http::assertNotSent(fn (Request $r) => $r->method() === 'PUT');
        $this->assertFalse($pass->fresh()->google_app_link);
    }

    public function test_link_sets_flag_then_removal_uses_put_and_clears_flag(): void
    {
        $this->fakeOk();
        $shop = $this->shop(['booking_enabled' => false, 'booking_url' => 'https://externo.test/r']);
        $pass = $this->passFor($shop);
        app(GoogleWalletService::class)->syncObject($pass);
        Http::assertSent(fn (Request $r) => $r->method() === 'PATCH' && isset($r->data()['appLinkData']));
        $this->assertTrue($pass->fresh()->google_app_link);

        $shop->forceFill(['booking_url' => null])->save();
        app(GoogleWalletService::class)->syncObject($pass->fresh());
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && ! isset($r->data()['appLinkData']));
        $this->assertFalse($pass->fresh()->google_app_link);
    }

    public function test_put_failure_falls_back_to_patch_and_keeps_flag(): void
    {
        $this->fakeGoogleCredentials();
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'tkn']),
            'walletobjects.googleapis.com/*' => fn (Request $r) => $r->method() === 'PUT'
                ? Http::response(['error' => ['message' => 'nope']], 400)
                : Http::response([]),
        ]);
        $pass = $this->passFor($this->shop(['booking_enabled' => false, 'booking_url' => null]));
        $pass->forceFill(['google_app_link' => true])->save();

        $this->assertTrue(app(GoogleWalletService::class)->syncObject($pass->fresh()));
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT');
        Http::assertSent(fn (Request $r) => $r->method() === 'PATCH' && ! isset($r->data()['appLinkData']));
        $this->assertTrue($pass->fresh()->google_app_link);
    }

    public function test_400_mentioning_app_link_data_retries_without_it(): void
    {
        $this->fakeGoogleCredentials();
        $shop = $this->bookingShop();
        $pass = $this->passFor($shop);
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'tkn']),
            'walletobjects.googleapis.com/*' => Http::sequence()
                ->push(['error' => ['message' => 'Invalid value at appLinkData.displayText']], 400)
                ->push([], 200),
        ]);

        $this->assertTrue(app(GoogleWalletService::class)->syncObject($pass));

        $sent = Http::recorded(fn (Request $r) => str_contains($r->url(), '/loyaltyObject/'))->values();
        $this->assertCount(2, $sent);
        $this->assertArrayHasKey('appLinkData', $sent[0][0]->data());
        $this->assertArrayNotHasKey('appLinkData', $sent[1][0]->data());
    }

    public function test_refresh_permissions_and_throttle(): void
    {
        RateLimiter::clear('wallet-refresh:1');
        $shop = $this->bookingShop();
        $other = $this->bookingShop();
        $this->passFor($shop);
        $this->passFor($shop);
        $owner = $this->owner($shop);

        $this->actingAs($this->barber($shop))->post(route('admin.branding.wallet-refresh'))->assertForbidden();

        $this->actingAs($owner)->post(route('admin.branding.wallet-refresh'))
            ->assertRedirect()->assertSessionHas('status', fn ($m) => str_contains($m, 'Actualizando 2 tarjetas'));
        $this->actingAs($owner)->post(route('admin.branding.wallet-refresh'))->assertSessionHas('status');
        $this->actingAs($owner)->post(route('admin.branding.wallet-refresh'))->assertSessionHas('warning')->assertSessionMissing('status');

        // La otra barbería tiene su propio límite; la plataforma funciona y una barbería inexistente da 404.
        $admin = User::factory()->create(['is_platform_admin' => true]);
        $this->actingAs($admin)->post(route('platform.shops.wallet-refresh', $other))->assertSessionHas('status');
        $this->actingAs($admin)->post('/empresa/barberias/no-existe/actualizar-wallet')->assertNotFound();
        $this->actingAs($owner)->post('/empresa/barberias/'.$other->slug.'/actualizar-wallet')->assertForbidden();
    }
}
