<?php

namespace Tests\Feature\BarberPass;

use App\Services\Booking\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Support\BarberPassHelpers;
use Tests\Support\BookingHelpers;
use Tests\TestCase;

/** La integración con calendarios externos (personal y cliente) se ha retirado por completo. */
class CalendarRemovedTest extends TestCase
{
    use BarberPassHelpers, BookingHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeNow();
    }

    public function test_calendar_routes_no_longer_exist(): void
    {
        $shop = $this->bookingShop();
        $service = $this->service($shop);
        $barber = $this->bookable($shop, [$service]);
        $booking = $this->makeBooking($shop, $service, $barber, '2027-03-16 10:00');

        $this->actingAs($this->owner($shop))->get('/admin/reservas/calendario')->assertNotFound();
        $this->actingAs($barber)->get('/admin/agenda/calendario')->assertNotFound();
        $this->get('/calendario/'.str_repeat('a', 48).'.ics')->assertNotFound();

        // La cita del cliente sí conserva su .ics.
        $this->assertTrue(Route::has('booking.ics'));
        $this->get('/cita/'.$booking->manage_token.'/cita.ics')->assertOk();

        foreach (['admin.booking.calendar', 'admin.agenda.calendar', 'admin.google.connect', 'admin.google.sa.update', 'platform.google.update', 'calendar.feed'] as $name) {
            $this->assertFalse(Route::has($name), $name);
        }
    }

    public function test_booking_page_has_customer_calendar_options_only_when_confirmed(): void
    {
        $shop = $this->bookingShop();
        $service = $this->service($shop);
        $barber = $this->bookable($shop, [$service]);
        $booking = $this->makeBooking($shop, $service, $barber, '2027-03-16 10:00');

        $this->get(route('booking.show', $booking->manage_token))->assertOk()
            ->assertSee('calendar.google.com', false)->assertSee('.ics', false)
            ->assertSee('Añadir a Google Calendar')->assertSee('Añadir a otro calendario');

        app(BookingService::class)->cancel($booking);
        $this->get(route('booking.show', $booking->manage_token))->assertOk()->assertDontSee('calendar.google.com', false)->assertDontSee('otro calendario');
    }
}
