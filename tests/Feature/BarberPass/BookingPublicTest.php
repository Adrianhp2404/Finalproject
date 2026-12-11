<?php

namespace Tests\Feature\BarberPass;

use App\Models\Booking;
use App\Models\Service;
use App\Services\Wallet\PassRemoval;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\BarberPassHelpers;
use Tests\Support\BookingHelpers;
use Tests\TestCase;

class BookingPublicTest extends TestCase
{
    use BarberPassHelpers, BookingHelpers, RefreshDatabase;

    private function setup3(array $shopAttrs = []): array
    {
        $this->freezeNow();
        $shop = $this->bookingShop($shopAttrs);
        $service = $this->service($shop, 30);
        $barber = $this->bookable($shop, [$service]);

        return [$shop, $service, $barber];
    }

    public function test_everything_is_404_when_the_flag_is_off(): void
    {
        $this->freezeNow();
        $shop = $this->shop()->fresh(); // booking_enabled = false por defecto
        $service = $this->service($shop);
        $barber = $this->bookable($shop, [$service]);
        $booking = $this->makeBooking($shop, $service, $barber, '2027-03-16 10:00');
        $owner = $this->owner($shop);

        $this->get("/b/{$shop->slug}/reservar")->assertNotFound();
        $this->getJson("/b/{$shop->slug}/reservar/huecos?service={$service->id}")->assertNotFound();
        $this->post("/b/{$shop->slug}/reservar", $this->bookingPayload($service, $barber))->assertNotFound();
        $this->get("/cita/{$booking->manage_token}")->assertNotFound();
        $this->post("/cita/{$booking->manage_token}/cancelar")->assertNotFound();

        $this->actingAs($owner)->get('/admin/agenda')->assertNotFound();
        $this->actingAs($owner)->get('/admin/reservas')->assertNotFound();
        $this->actingAs($owner)->get('/admin/reservas/servicios')->assertNotFound();
        $this->actingAs($owner)->post('/admin/agenda', [])->assertNotFound();

        // Y nada visible en la interfaz.
        $this->actingAs($owner)->get('/admin')->assertOk()->assertDontSee('Agenda')->assertDontSee('Reservas');
        $this->get("/b/{$shop->slug}")->assertOk()->assertDontSee('/reservar');
    }

    public function test_enabled_shop_shows_menu_and_buttons(): void
    {
        [$shop] = $this->setup3();
        $owner = $this->owner($shop);

        $this->actingAs($owner)->get('/admin')->assertOk()->assertSee('Agenda')->assertSee('Reservas');
        $this->get("/b/{$shop->slug}")->assertOk()->assertSee("/b/{$shop->slug}/reservar", false);

        $pass = $this->passFor($shop);
        $this->asCardOwner($pass)->get("/c/{$pass->public_id}")->assertOk()->assertSee("/b/{$shop->slug}/reservar", false)
            ->assertDontSee('example.com/reservas'); // el enlace externo se sustituye
    }

    public function test_suspended_shop_booking_is_404(): void
    {
        [$shop] = $this->setup3();
        $shop->forceFill(['suspended_at' => now()])->save();
        $this->get("/b/{$shop->slug}/reservar")->assertNotFound();
    }

    public function test_booking_page_lists_services_and_slots_endpoint_returns_only_times(): void
    {
        [$shop, $service, $barber] = $this->setup3();
        $this->makeBooking($shop, $service, $barber, '2027-03-16 10:00', ['name' => 'Secreto Privado']);

        $this->get("/b/{$shop->slug}/reservar")->assertOk()->assertSee($service->name);

        $res = $this->getJson("/b/{$shop->slug}/reservar/huecos?service={$service->id}&date=2027-03-16")->assertOk();
        $this->assertNotContains('10:00', $res->json('times'));
        $this->assertContains('10:30', $res->json('times'));
        $this->assertStringNotContainsString('Secreto', $res->getContent());
        $this->assertStringNotContainsString('600111222', $res->getContent());

        $all = $this->getJson("/b/{$shop->slug}/reservar/huecos?service={$service->id}")->assertOk()->json('days');
        $this->assertArrayHasKey('2027-03-16', $all);
    }

    public function test_slots_endpoint_rejects_foreign_or_inactive_service(): void
    {
        [$shop, $service] = $this->setup3();
        $other = $this->bookingShop();
        $foreign = $this->service($other);
        $inactive = $this->service($shop, 30, ['active' => false]);

        $this->getJson("/b/{$shop->slug}/reservar/huecos?service={$foreign->id}")->assertNotFound();
        $this->getJson("/b/{$shop->slug}/reservar/huecos?service={$inactive->id}")->assertNotFound();
        $this->getJson("/b/{$shop->slug}/reservar/huecos?service={$service->id}&date=hoy")->assertStatus(422);
    }

    public function test_guest_books_and_sees_confirmation(): void
    {
        [$shop, $service, $barber] = $this->setup3();

        $res = $this->post("/b/{$shop->slug}/reservar", $this->bookingPayload($service, $barber))->assertSessionHasNoErrors();
        $booking = Booking::firstOrFail();
        $res->assertRedirect("/cita/{$booking->manage_token}");

        $this->assertSame(40, strlen($booking->manage_token));
        $this->assertSame('2027-03-16 09:00:00', $booking->getRawOriginal('starts_at')); // 10:00 CET = 09:00 UTC
        $this->assertSame('2027-03-16 09:30:00', $booking->getRawOriginal('ends_at'));
        $this->assertSame('Álex García', $booking->customer_name);
        $this->assertNull($booking->customer_id);
        $this->assertSame('online', $booking->source);
        $this->assertSame($barber->id, $booking->staff_id);

        $this->get("/cita/{$booking->manage_token}")->assertOk()->assertSee('Corte')->assertSee('10:00')->assertSee('Cancelar cita')->assertSee('Cambiar hora');
    }

    public function test_card_cookie_customer_is_linked_without_asking_for_details(): void
    {
        [$shop, $service, $barber] = $this->setup3();
        $pass = $this->passFor($shop);
        $payload = $this->bookingPayload($service, $barber);
        unset($payload['name'], $payload['phone']);
        $existing = $this->makeBooking($shop, $service, $barber, '2027-03-17 10:00', ['customer_id' => $pass->customer_id, 'name' => $pass->customer->name]);

        // Sin cookie de tarjeta, el nombre y el teléfono son obligatorios y la cita ajena no se enlaza.
        $this->post("/b/{$shop->slug}/reservar", $payload)->assertSessionHasErrors(['name', 'phone']);
        $this->get("/c/{$pass->public_id}")->assertOk()->assertDontSee("/cita/{$existing->manage_token}", false);

        // Con la cookie (el móvil del cliente) se usa su tarjeta.
        $this->asCardOwner($pass)->post("/b/{$shop->slug}/reservar", $payload)->assertSessionHasNoErrors();
        $booking = Booking::where('id', '!=', $existing->id)->firstOrFail();
        $this->assertSame($pass->customer_id, $booking->customer_id);
        $this->assertSame($pass->customer->name, $booking->customer_name);

        // La tarjeta muestra la próxima cita (la más cercana) con su enlace.
        $this->asCardOwner($pass)->get("/c/{$pass->public_id}")->assertOk()->assertSee("/cita/{$booking->manage_token}", false);
    }

    public function test_validation_errors(): void
    {
        [$shop, $service, $barber] = $this->setup3();
        $other = $this->bookingShop();
        $foreignService = $this->service($other);
        $foreignBarber = $this->bookable($other, [$foreignService]);
        $url = "/b/{$shop->slug}/reservar";

        $this->post($url, $this->bookingPayload($service, $barber, extra: ['phone' => '+34600123456']))->assertSessionHasErrors(['phone' => 'Escribe solo los 9 números, sin +34.']);
        $this->post($url, $this->bookingPayload($service, $barber, extra: ['phone' => '123456789']))->assertSessionHasErrors('phone');
        $this->post($url, $this->bookingPayload($service, $barber, extra: ['name' => 'Álex']))->assertSessionHasErrors('name');
        $this->post($url, $this->bookingPayload($service, $barber, '2027-03-10'))->assertSessionHasErrors('date');          // fecha pasada
        $this->post($url, $this->bookingPayload($foreignService, $barber))->assertSessionHasErrors('service_id');           // servicio de otra barbería
        $this->post($url, $this->bookingPayload($service, $foreignBarber))->assertSessionHasErrors('staff_id');             // barbero de otra barbería
        $this->post($url, $this->bookingPayload($service, $barber, extra: ['idempotency_key' => 'x']))->assertSessionHasErrors('idempotency_key');
        $this->post($url, $this->bookingPayload($service, $barber, extra: ['website' => 'bot']))->assertSessionHasErrors('website');
        $this->post($url, $this->bookingPayload($service, $barber, '2027-03-16', '25:99'))->assertSessionHasErrors('time');
        $inactive = $this->service($shop, 30, ['active' => false]);
        $this->post($url, $this->bookingPayload($inactive, $barber))->assertSessionHasErrors('service_id');

        $this->assertSame(0, Booking::count());
    }

    public function test_hour_outside_schedule_or_beyond_limits_is_rejected(): void
    {
        [$shop, $service, $barber] = $this->setup3(['booking_max_days' => 5]);
        $url = "/b/{$shop->slug}/reservar";

        $this->post($url, $this->bookingPayload($service, $barber, '2027-03-16', '14:30'))->assertSessionHasErrors('booking');
        $this->post($url, $this->bookingPayload($service, $barber, '2027-03-16', '10:10'))->assertSessionHasErrors('booking'); // no encaja en el paso
        $this->post($url, $this->bookingPayload($service, $barber, '2027-04-30', '10:00'))->assertSessionHasErrors('booking'); // más allá del máximo
        $this->post($url, $this->bookingPayload($service, $barber, '2027-03-15', '09:00'))->assertSessionHasErrors('booking'); // antes del horario / sin antelación
        $this->assertSame(0, Booking::count());
    }

    public function test_second_booking_on_same_slot_fails_with_friendly_error(): void
    {
        [$shop, $service, $barber] = $this->setup3();
        $url = "/b/{$shop->slug}/reservar";

        $this->post($url, $this->bookingPayload($service, $barber))->assertSessionHasNoErrors();
        $this->post($url, $this->bookingPayload($service, $barber, extra: ['phone' => '611222333']))
            ->assertSessionHasErrors(['booking' => 'Ese hueco acaba de ocuparse o ya no está disponible. Elige otra hora.']);
        $this->post($url, $this->bookingPayload($service, $barber, '2027-03-16', '10:15', ['phone' => '611222333']))->assertSessionHasErrors('booking');
        $this->assertSame(1, Booking::count());
    }

    public function test_any_barber_option_assigns_a_free_one(): void
    {
        [$shop, $service, $a] = $this->setup3();
        $b = $this->bookable($shop, [$service]);
        $url = "/b/{$shop->slug}/reservar";

        $this->post($url, $this->bookingPayload($service, $a))->assertSessionHasNoErrors();
        $this->post($url, $this->bookingPayload($service, null, extra: ['phone' => '611222333']))->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing([$a->id, $b->id], Booking::pluck('staff_id')->all());
    }

    public function test_choose_barber_setting_off_ignores_requested_barber(): void
    {
        [$shop, $service, $a] = $this->setup3(['booking_allow_choose_staff' => false]);
        $b = $this->bookable($shop, [$service]);

        $this->post("/b/{$shop->slug}/reservar", $this->bookingPayload($service, $b))->assertSessionHasNoErrors();
        // Con la opción desactivada se asigna «cualquiera»: gana el de menor id.
        $this->assertSame($a->id, Booking::firstOrFail()->staff_id);
    }

    public function test_idempotent_double_submit_creates_one_booking(): void
    {
        [$shop, $service, $barber] = $this->setup3();
        $payload = $this->bookingPayload($service, $barber);

        $first = $this->post("/b/{$shop->slug}/reservar", $payload);
        $second = $this->post("/b/{$shop->slug}/reservar", $payload);

        $this->assertSame(1, Booking::count());
        $second->assertRedirect($first->headers->get('Location'));
        $second->assertSessionHasNoErrors();
    }

    public function test_max_active_bookings_per_phone(): void
    {
        [$shop, $service, $barber] = $this->setup3(['booking_max_active_per_phone' => 2]);
        $url = "/b/{$shop->slug}/reservar";

        $this->post($url, $this->bookingPayload($service, $barber, '2027-03-16', '10:00'))->assertSessionHasNoErrors();
        $this->post($url, $this->bookingPayload($service, $barber, '2027-03-16', '11:00'))->assertSessionHasNoErrors();
        $this->post($url, $this->bookingPayload($service, $barber, '2027-03-16', '12:00'))->assertSessionHasErrors('booking');
        $this->assertSame(2, Booking::count());

        // Otro teléfono sí puede.
        $this->post($url, $this->bookingPayload($service, $barber, '2027-03-16', '12:00', ['phone' => '699888777']))->assertSessionHasNoErrors();

        // Y al cancelar una, queda hueco.
        $first = Booking::where('customer_phone', '600123456')->first();
        $this->post("/cita/{$first->manage_token}/cancelar")->assertSessionHasNoErrors();
        $this->post($url, $this->bookingPayload($service, $barber, '2027-03-16', '13:00', ['phone' => '600123456']))->assertSessionHasNoErrors();
    }

    public function test_booking_post_is_rate_limited_by_ip(): void
    {
        [$shop, $service, $barber] = $this->setup3();
        $url = "/b/{$shop->slug}/reservar";
        $bad = $this->bookingPayload($service, $barber, extra: ['phone' => 'mal']);

        for ($i = 0; $i < 10; $i++) {
            $this->post($url, $bad)->assertStatus(302);
        }
        $this->post($url, $bad)->assertStatus(429);
    }

    public function test_manage_token_works_and_wrong_token_is_404(): void
    {
        [$shop, $service, $barber] = $this->setup3();
        $booking = $this->makeBooking($shop, $service, $barber, '2027-03-16 10:00');

        $this->get("/cita/{$booking->manage_token}")->assertOk();
        $this->get('/cita/'.Str::random(40))->assertNotFound();
        $this->get('/cita/'.$booking->id)->assertNotFound();
        $this->get('/cita/corto')->assertNotFound();
        $this->post('/cita/'.Str::random(40).'/cancelar')->assertNotFound();
        $this->assertStringNotContainsString($booking->manage_token, json_encode($booking->toArray())); // oculto en serialización
    }

    public function test_customer_cancels_within_the_limit(): void
    {
        [$shop, $service, $barber] = $this->setup3();
        $booking = $this->makeBooking($shop, $service, $barber, '2027-03-16 10:00');

        $this->post("/cita/{$booking->manage_token}/cancelar")->assertRedirect("/cita/{$booking->manage_token}");
        $this->assertSame('cancelled', $booking->fresh()->status);
        $this->assertNotNull($booking->fresh()->cancelled_at);
        $this->get("/cita/{$booking->manage_token}")->assertOk()->assertSee('Cancelada')->assertDontSee('Cancelar cita');

        // El hueco vuelve a estar libre.
        $this->post("/b/{$shop->slug}/reservar", $this->bookingPayload($service, $barber))->assertSessionHasNoErrors();
    }

    public function test_cancellation_limit_is_enforced(): void
    {
        [$shop, $service, $barber] = $this->setup3(['booking_cancel_hours' => 4]);
        $booking = $this->makeBooking($shop, $service, $barber, '2027-03-16 10:00');

        $this->travelTo($booking->starts_at->copy()->subHours(3)); // faltan 3 h < 4 h
        $this->post("/cita/{$booking->manage_token}/cancelar")->assertSessionHasErrors('booking');
        $this->assertSame('confirmed', $booking->fresh()->status);
        $this->get("/cita/{$booking->manage_token}/cambiar")->assertRedirect("/cita/{$booking->manage_token}");
        $this->post("/cita/{$booking->manage_token}/cambiar", ['date' => '2027-03-17', 'time' => '10:00'])->assertSessionHasErrors('booking');
        $this->get("/cita/{$booking->manage_token}")->assertOk()->assertDontSee('Cancelar cita');

        $this->travelTo($booking->starts_at->copy()->subHours(5));
        $this->post("/cita/{$booking->manage_token}/cancelar")->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $booking->fresh()->status);
    }

    public function test_reschedule_keeps_id_and_increments_sequence(): void
    {
        [$shop, $service, $barber] = $this->setup3();
        $booking = $this->makeBooking($shop, $service, $barber, '2027-03-16 10:00');
        $this->makeBooking($shop, $service, $barber, '2027-03-17 10:00', ['phone' => '611000111']);

        $this->get("/cita/{$booking->manage_token}/cambiar")->assertOk();
        $slots = $this->getJson("/cita/{$booking->manage_token}/huecos?date=2027-03-16")->assertOk()->json('times');
        $this->assertContains('10:00', $slots); // su propia hora cuenta como libre
        $this->assertContains('10:15', $slots);

        // Hueco ocupado: falla.
        $this->post("/cita/{$booking->manage_token}/cambiar", ['date' => '2027-03-17', 'time' => '10:00'])->assertSessionHasErrors('booking');
        // Hueco libre: vale.
        $this->post("/cita/{$booking->manage_token}/cambiar", ['date' => '2027-03-17', 'time' => '12:00'])->assertRedirect("/cita/{$booking->manage_token}");

        $fresh = $booking->fresh();
        $this->assertSame($booking->id, $fresh->id);
        $this->assertSame(1, $fresh->sequence);
        $this->assertSame('2027-03-17 11:00:00', $fresh->getRawOriginal('starts_at'));
        $this->assertSame(2, Booking::count());
    }

    public function test_deleting_a_customer_anonymizes_their_bookings(): void
    {
        [$shop, $service, $barber] = $this->setup3();
        $pass = $this->passFor($shop);
        $booking = $this->makeBooking($shop, $service, $barber, '2027-03-16 10:00', [
            'name' => $pass->customer->name, 'phone' => $pass->customer->phone, 'email' => 'a@b.es', 'customer_id' => $pass->customer_id,
        ]);

        app(PassRemoval::class)->deleteCustomer($pass->customer);

        $fresh = $booking->fresh();
        $this->assertNotNull($fresh);
        $this->assertSame('Cliente eliminado', $fresh->customer_name);
        $this->assertNull($fresh->customer_phone);
        $this->assertNull($fresh->customer_email);
        $this->assertNull($fresh->customer_id);
    }

    public function test_deleting_a_shop_removes_its_bookings(): void
    {
        [$shop, $service, $barber] = $this->setup3();
        $this->makeBooking($shop, $service, $barber, '2027-03-16 10:00');

        app(PassRemoval::class)->deleteBarbershop($shop);

        $this->assertSame(0, Booking::count());
        $this->assertSame(0, Service::count());
    }
}
