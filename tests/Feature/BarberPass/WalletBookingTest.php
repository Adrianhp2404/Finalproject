<?php

namespace Tests\Feature\BarberPass;

use App\Jobs\PushApplePassUpdate;
use App\Jobs\SyncGooglePass;
use App\Models\Booking;
use App\Models\LoyaltyPass;
use App\Models\User;
use App\Services\Booking\BookingService;
use App\Services\Wallet\ApplePassBuilder;
use App\Services\Wallet\GoogleWalletService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\BarberPassHelpers;
use Tests\Support\BookingHelpers;
use Tests\Support\FakeWalletCredentials;
use Tests\TestCase;

class WalletBookingTest extends TestCase
{
    use BarberPassHelpers, BookingHelpers, FakeWalletCredentials, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeNow();
    }

    private function google(LoyaltyPass $pass): array
    {
        return app(GoogleWalletService::class)->objectPayload($pass->fresh(['barbershop', 'customer']));
    }

    private function apple(LoyaltyPass $pass): array
    {
        return app(ApplePassBuilder::class)->passJson($pass->fresh(['barbershop', 'customer']));
    }

    private function ids(array $items, string $key = 'id'): array
    {
        return array_column($items, $key);
    }

    private function book($shop, $service, User $barber, LoyaltyPass $pass, string $local = '2027-03-16 10:00'): Booking
    {
        return $this->makeBooking($shop, $service, $barber, $local, ['customer_id' => $pass->customer_id]);
    }

    public function test_internal_booking_link_when_enabled(): void
    {
        $shop = $this->bookingShop(['booking_url' => 'https://externo.test/r']);
        $pass = $this->passFor($shop);
        $internal = route('booking.create', $shop);

        $links = collect($this->google($pass)['linksModuleData']['uris'])->firstWhere('id', 'booking');
        $this->assertSame($internal, $links['uri']);
        $this->assertSame('Reservar cita', $links['description']);

        $back = collect($this->apple($pass)['storeCard']['backFields'])->firstWhere('key', 'booking');
        $this->assertSame($internal, $back['value']);
        $this->assertStringContainsString('Reservar ahora', $back['attributedValue']);
        $this->assertStringEndsWith('/reservar', $internal);
    }

    public function test_external_url_when_disabled_and_none_without_it(): void
    {
        $shop = $this->shop(['booking_enabled' => false, 'booking_url' => 'https://externo.test/r']);
        $pass = $this->passFor($shop);
        $this->assertSame('https://externo.test/r', collect($this->google($pass)['linksModuleData']['uris'])->firstWhere('id', 'booking')['uri']);
        $this->assertSame('https://externo.test/r', collect($this->apple($pass)['storeCard']['backFields'])->firstWhere('key', 'booking')['value']);

        $shop->forceFill(['booking_url' => null])->save();
        $this->assertNotContains('booking', $this->ids($this->google($pass)['linksModuleData']['uris']));
        $this->assertNotContains('booking', $this->ids($this->apple($pass)['storeCard']['backFields'], 'key'));
    }

    public function test_suspended_shop_does_not_expose_internal_link(): void
    {
        $shop = $this->bookingShop(['suspended_at' => now(), 'booking_url' => null]);
        $this->assertNull($shop->bookingLinkUrl());
    }

    public function test_next_booking_appears_updates_and_disappears(): void
    {
        $shop = $this->bookingShop();
        $service = $this->service($shop, 30, ['name' => 'Corte']);
        $barber = $this->bookable($shop, [$service]);
        $pass = $this->passFor($shop);

        $this->assertNotContains('next_booking', $this->ids($this->google($pass)['textModulesData']));
        $this->assertNotContains('next_booking', $this->ids($this->apple($pass)['storeCard']['backFields'], 'key'));

        $booking = $this->book($shop, $service, $barber, $pass);
        $text = 'Mar 16 mar · 10:00 · Corte';

        $g = $this->google($pass);
        $this->assertSame($text, collect($g['textModulesData'])->firstWhere('id', 'next_booking')['body']);
        $this->assertSame('Próxima cita', collect($g['textModulesData'])->firstWhere('id', 'next_booking')['header']);
        $link = collect($g['linksModuleData']['uris'])->firstWhere('id', 'next_booking');
        $this->assertSame(route('booking.show', $booking->manage_token), $link['uri']);
        $this->assertSame('Ver / cambiar mi cita', $link['description']);

        $appleBack = collect($this->apple($pass)['storeCard']['backFields']);
        $this->assertSame($text, $appleBack->firstWhere('key', 'next_booking')['value']);
        $this->assertSame(route('booking.show', $booking->manage_token), $appleBack->firstWhere('key', 'next_booking_link')['value']);

        app(BookingService::class)->reschedule($booking, CarbonImmutable::parse('2027-03-17 11:00', 'Europe/Madrid')->utc());
        $this->assertSame('Mié 17 mar · 11:00 · Corte', collect($this->google($pass)['textModulesData'])->firstWhere('id', 'next_booking')['body']);

        app(BookingService::class)->cancel($booking);
        $this->assertNotContains('next_booking', $this->ids($this->google($pass)['textModulesData']));
        $this->assertNotContains('next_booking', $this->ids($this->google($pass)['linksModuleData']['uris']));
        $this->assertNotContains('next_booking', $this->ids($this->apple($pass)['storeCard']['backFields'], 'key'));
    }

    public function test_other_customers_bookings_are_not_shown(): void
    {
        $shop = $this->bookingShop();
        $service = $this->service($shop);
        $barber = $this->bookable($shop, [$service]);
        $pass = $this->passFor($shop);
        $other = $this->passFor($shop);
        $this->book($shop, $service, $barber, $other);

        $this->assertNotContains('next_booking', $this->ids($this->google($pass)['textModulesData']));
    }

    public function test_booking_changes_trigger_wallet_update_for_the_customers_pass(): void
    {
        $this->fakeAppleCredentials();
        $this->fakeGoogleCredentials();
        $shop = $this->bookingShop();
        $service = $this->service($shop);
        $barber = $this->bookable($shop, [$service]);
        $pass = $this->passFor($shop);
        Queue::fake();

        $booking = $this->book($shop, $service, $barber, $pass);
        Queue::assertPushed(PushApplePassUpdate::class, fn ($j) => $j->passId === $pass->id);
        Queue::assertPushed(SyncGooglePass::class, fn ($j) => $j->passId === $pass->id);

        app(BookingService::class)->cancel($booking);
        Queue::assertPushed(SyncGooglePass::class, 2);
    }

    public function test_booking_without_customer_does_not_push(): void
    {
        $this->fakeGoogleCredentials();
        $shop = $this->bookingShop();
        $service = $this->service($shop);
        $barber = $this->bookable($shop, [$service]);
        Queue::fake();

        $this->makeBooking($shop, $service, $barber, '2027-03-16 10:00');
        Queue::assertNothingPushed();
    }

    public function test_google_failure_does_not_break_booking(): void
    {
        config(['queue.default' => 'sync']);
        $this->fakeGoogleCredentials();
        $shop = $this->bookingShop();
        $service = $this->service($shop);
        $barber = $this->bookable($shop, [$service]);
        $pass = $this->passFor($shop);
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'tkn']),
            'walletobjects.googleapis.com/*' => Http::response(['error' => 'boom'], 500),
        ]);

        $booking = $this->book($shop, $service, $barber, $pass);

        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->fresh()->status);
        Http::assertSent(fn (Request $r) => $r->method() === 'PATCH' && str_contains($r->url(), '/loyaltyObject/'));
    }

    public function test_toggle_booking_refreshes_all_passes_and_survives_without_wallet(): void
    {
        $admin = User::factory()->create(['is_platform_admin' => true]);
        $shop = $this->shop(['booking_enabled' => false]);
        $this->passFor($shop);
        $this->passFor($shop);

        // Sin Wallet configurado: no falla.
        $this->actingAs($admin)->post(route('platform.shops.booking', $shop), ['booking_enabled' => 1])->assertRedirect();
        $this->assertTrue($shop->fresh()->bookingEnabled());

        // Con Wallet configurado: un trabajo por pase.
        $this->fakeGoogleCredentials();
        Queue::fake();
        $this->actingAs($admin)->post(route('platform.shops.booking', $shop), ['booking_enabled' => 0])->assertRedirect();
        Queue::assertPushed(SyncGooglePass::class, 2);
    }
}
