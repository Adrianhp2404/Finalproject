<?php

namespace Tests\Feature\BarberPass;

use App\Services\Booking\BookingService;
use App\Services\Calendar\GoogleCalendarLink;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BarberPassHelpers;
use Tests\Support\BookingHelpers;
use Tests\TestCase;

/** «Añadir a mi calendario» del cliente: enlace de Google Calendar y descarga .ics. */
class BookingAddToCalendarTest extends TestCase
{
    use BarberPassHelpers, BookingHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeNow();
    }

    private function unfold(string $ics): string
    {
        return str_replace("\r\n ", '', $ics);
    }

    // ---------------------------------------------------------------- ICS del cliente

    public function test_customer_ics_download_is_valid(): void
    {
        $shop = $this->bookingShop(['address' => str_repeat('Calle de Ñandú, número 12; ', 8)]);
        $service = $this->service($shop, 30, ['name' => 'Corte, barba; extra']);
        $barber = $this->bookable($shop, [$service]);
        $booking = $this->makeBooking($shop, $service, $barber, '2027-03-16 10:00');

        $res = $this->get(route('booking.ics', $booking->manage_token))->assertOk();
        $this->assertSame('text/calendar; charset=utf-8', $res->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', $res->headers->get('Content-Disposition'));

        $body = $res->getContent();
        $this->assertStringStartsWith("BEGIN:VCALENDAR\r\n", $body);
        $this->assertStringEndsWith("END:VCALENDAR\r\n", $body);
        $this->assertSame(1, substr_count($body, 'BEGIN:VEVENT'));
        $this->assertDoesNotMatchRegularExpression('/(?<!\r)\n/', $body, 'Solo CRLF');
        foreach (explode("\r\n", $body) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line), "Línea demasiado larga: {$line}");
        }

        $flat = $this->unfold($body);
        $this->assertStringContainsString("UID:booking-{$booking->id}@", $flat);
        $this->assertStringContainsString('DTSTART:20270316T090000Z', $flat);   // 10:00 Madrid (CET) = 09:00Z
        $this->assertStringContainsString('DTEND:20270316T093000Z', $flat);
        $this->assertStringContainsString('SEQUENCE:0', $flat);
        $this->assertStringContainsString('STATUS:CONFIRMED', $flat);
        $this->assertMatchesRegularExpression('/DTSTAMP:\d{8}T\d{6}Z/', $flat);
        $this->assertStringContainsString('SUMMARY:Corte\\, barba\\; extra', $flat);
        $this->assertStringContainsString('LOCATION:Calle de Ñandú\\, número 12\\; Calle', $flat);
        $this->assertStringContainsString(route('booking.show', $booking->manage_token), $flat);
        // El plegado no parte caracteres multibyte: el texto desplegado sigue siendo UTF-8 válido.
        $this->assertTrue(mb_check_encoding($body, 'UTF-8'));
    }

    public function test_customer_ics_reflects_cancellation_and_sequence(): void
    {
        $shop = $this->bookingShop();
        $service = $this->service($shop);
        $barber = $this->bookable($shop, [$service]);
        $booking = $this->makeBooking($shop, $service, $barber, '2027-03-16 10:00');
        app(BookingService::class)->cancel($booking);

        $body = $this->get(route('booking.ics', $booking->manage_token))->assertOk()->getContent();
        $this->assertStringContainsString('STATUS:CANCELLED', $body);
        $this->assertStringContainsString('SEQUENCE:1', $body);
    }

    public function test_customer_ics_needs_valid_token_and_enabled_booking(): void
    {
        $shop = $this->bookingShop();
        $service = $this->service($shop);
        $barber = $this->bookable($shop, [$service]);
        $booking = $this->makeBooking($shop, $service, $barber, '2027-03-16 10:00');

        $this->get('/cita/'.str_repeat('a', 40).'/cita.ics')->assertNotFound();
        $shop->forceFill(['booking_enabled' => false])->save();
        $this->get(route('booking.ics', $booking->manage_token))->assertNotFound();
    }

    public function test_public_page_shows_the_calendar_button(): void
    {
        $shop = $this->bookingShop();
        $service = $this->service($shop);
        $barber = $this->bookable($shop, [$service]);
        $booking = $this->makeBooking($shop, $service, $barber, '2027-03-16 10:00');

        $this->get(route('booking.show', $booking->manage_token))->assertOk()
            ->assertSee('Añadir a otro calendario')->assertSee(route('booking.ics', $booking->manage_token));
    }

    // ---------------------------------------------------------------- Google Calendar

    private function templateParams(string $html): array
    {
        $this->assertSame(1, preg_match('#href="(https://calendar\.google\.com/calendar/render\?action=TEMPLATE[^"]*)"#', $html, $m));
        $url = html_entity_decode($m[1]);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $params);
        $this->assertStringNotContainsString('+', (string) parse_url($url, PHP_URL_QUERY), 'RFC3986: espacios como %20');

        return $params;
    }

    public function test_booking_page_has_google_calendar_template_link(): void
    {
        $shop = $this->bookingShop(['address' => 'Calle Mayor 1']);
        $service = $this->service($shop, 30, ['name' => 'Corte & <b>barba</b>']);
        $barber = $this->bookable($shop, [$service]);
        $booking = $this->makeBooking($shop, $service, $barber, '2027-03-16 10:00');

        $res = $this->get(route('booking.show', $booking->manage_token))->assertOk()
            ->assertSee('Añadir a Google Calendar')->assertSee('Añadir a otro calendario');
        $html = $res->getContent();
        $this->assertStringNotContainsString('<b>barba</b>', $html);

        $p = $this->templateParams($html);
        $this->assertSame('20270316T090000Z/20270316T093000Z', $p['dates']);
        $this->assertSame('Corte & <b>barba</b> · '.$shop->name, $p['text']);
        $this->assertSame('Calle Mayor 1', $p['location']);
        $this->assertSame('Europe/Madrid', $p['ctz']);
        $this->assertStringContainsString(route('booking.show', $booking->manage_token), $p['details']);
        $this->assertStringContainsString('target="_blank" rel="noopener noreferrer"', $html);
    }

    public function test_google_link_dates_are_utc_across_dst_and_encode_special_chars(): void
    {
        $shop = $this->bookingShop();
        $service = $this->service($shop, 30, ['name' => 'Corte & #1 áé?=']);
        $barber = $this->bookable($shop, [$service]);

        $booking = $this->makeBooking($shop, $service, $barber, '2027-03-16 10:00');
        $at = fn (string $local) => CarbonImmutable::parse($local, 'Europe/Madrid')->utc();
        $winter = $booking->replicate()->forceFill(['starts_at' => $at('2027-01-19 10:00'), 'ends_at' => $at('2027-01-19 10:30')]);
        $summer = $booking->replicate()->forceFill(['starts_at' => $at('2027-07-20 10:00'), 'ends_at' => $at('2027-07-20 10:30')]);

        $w = GoogleCalendarLink::forBooking($winter, $shop);
        $s = GoogleCalendarLink::forBooking($summer, $shop);
        $this->assertStringContainsString('dates=20270119T090000Z/20270119T093000Z', $w);
        $this->assertStringContainsString('dates=20270720T080000Z/20270720T083000Z', $s);
        $this->assertStringContainsString('text=Corte%20%26%20%231%20%C3%A1%C3%A9%3F%3D%20%C2%B7%20', $w);
        $this->assertStringNotContainsString('+', $w);
    }

    public function test_google_link_hidden_for_cancelled_and_past_bookings(): void
    {
        $shop = $this->bookingShop();
        $service = $this->service($shop);
        $barber = $this->bookable($shop, [$service]);

        $cancelled = $this->makeBooking($shop, $service, $barber, '2027-03-16 10:00');
        app(BookingService::class)->cancel($cancelled);
        $this->get(route('booking.show', $cancelled->manage_token))->assertOk()->assertDontSee('calendar.google.com', false);

        $past = $this->makeBooking($shop, $service, $barber, '2027-03-17 10:00');
        $past->forceFill(['starts_at' => now()->subDay(), 'ends_at' => now()->subDay()->addMinutes(30)])->save();
        $this->get(route('booking.show', $past->manage_token))->assertOk()->assertDontSee('calendar.google.com', false);
    }
}
