<?php

namespace Tests\Feature\BarberPass;

use App\Models\Barbershop;
use App\Models\Booking;
use App\Models\ShopClosure;
use App\Models\StaffSchedule;
use App\Models\StaffTimeOff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BarberPassHelpers;
use Tests\Support\BookingHelpers;
use Tests\TestCase;

class BookingAdminTest extends TestCase
{
    use BarberPassHelpers, BookingHelpers, RefreshDatabase;

    public function test_only_the_platform_toggles_the_flag(): void
    {
        $shop = $this->shop();
        $platform = User::factory()->create(['is_platform_admin' => true]);

        $this->actingAs($this->owner($shop))->post("/empresa/barberias/{$shop->slug}/reservas", ['booking_enabled' => 1])->assertForbidden();
        $this->assertFalse($shop->fresh()->bookingEnabled());

        $this->actingAs($platform)->post("/empresa/barberias/{$shop->slug}/reservas", ['booking_enabled' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($shop->fresh()->bookingEnabled());
        $this->actingAs($platform)->get("/empresa/barberias/{$shop->slug}")->assertOk()->assertSee('Reservas de citas');

        $this->actingAs($platform)->post("/empresa/barberias/{$shop->slug}/reservas", [])->assertSessionHasNoErrors();
        $this->assertFalse($shop->fresh()->bookingEnabled());
    }

    public function test_flag_is_not_mass_assignable_and_owner_settings_cannot_change_it(): void
    {
        $this->assertNotContains('booking_enabled', (new Barbershop)->getFillable());

        $shop = $this->bookingShop();
        $this->actingAs($this->owner($shop))->put('/admin/reservas', $this->settings(['booking_enabled' => 0]))->assertSessionHasNoErrors();
        $this->assertTrue($shop->fresh()->bookingEnabled());

        $off = $this->shop();
        $this->actingAs($this->owner($off))->put('/admin/reservas', $this->settings(['booking_enabled' => 1]))->assertNotFound();
        $this->assertFalse($off->fresh()->bookingEnabled());
    }

    private function settings(array $over = []): array
    {
        return $over + [
            'min_notice' => 60, 'max_days' => 30, 'slot_interval' => 30, 'buffer' => 10, 'cancel_hours' => 5,
            'timezone' => 'Europe/Lisbon', 'max_active_per_phone' => 4, 'allow_choose_staff' => 1,
        ];
    }

    public function test_owner_saves_settings_with_validation(): void
    {
        $shop = $this->bookingShop();
        $owner = $this->owner($shop);

        $this->actingAs($owner)->get('/admin/reservas')->assertOk()->assertSee('Ajustes de reservas');
        $this->actingAs($owner)->put('/admin/reservas', $this->settings())->assertSessionHasNoErrors();
        $fresh = $shop->fresh();
        $this->assertSame([60, 30, 30, 10, 5, 'Europe/Lisbon', 4, true], [
            $fresh->booking_min_notice, $fresh->booking_max_days, $fresh->booking_slot_interval, $fresh->booking_buffer,
            $fresh->booking_cancel_hours, $fresh->booking_timezone, $fresh->booking_max_active_per_phone, $fresh->booking_allow_choose_staff,
        ]);

        // Sin el checkbox, el cliente no puede elegir barbero.
        $data = $this->settings();
        unset($data['allow_choose_staff']);
        $this->actingAs($owner)->put('/admin/reservas', $data)->assertSessionHasNoErrors();
        $this->assertFalse($shop->fresh()->booking_allow_choose_staff);

        foreach ([['slot_interval' => 20], ['timezone' => 'Marte/Olimpo'], ['buffer' => 61], ['min_notice' => -1], ['max_days' => 0]] as $bad) {
            $this->actingAs($owner)->put('/admin/reservas', $this->settings($bad))->assertSessionHasErrors(array_key_first($bad));
        }
    }

    public function test_barber_cannot_touch_booking_configuration(): void
    {
        $shop = $this->bookingShop();
        $barber = $this->barber($shop);
        $service = $this->service($shop);

        $this->actingAs($barber)->get('/admin/reservas')->assertForbidden();
        $this->actingAs($barber)->put('/admin/reservas', $this->settings())->assertForbidden();
        $this->actingAs($barber)->get('/admin/reservas/servicios')->assertForbidden();
        $this->actingAs($barber)->post('/admin/reservas/servicios', ['name' => 'X', 'duration_minutes' => 30])->assertForbidden();
        $this->actingAs($barber)->put("/admin/reservas/servicios/{$service->id}", ['name' => 'X', 'duration_minutes' => 30])->assertForbidden();
        $this->actingAs($barber)->delete("/admin/reservas/servicios/{$service->id}")->assertForbidden();
        $this->actingAs($barber)->get('/admin/reservas/equipo')->assertForbidden();
        $this->actingAs($barber)->put("/admin/reservas/equipo/{$barber->id}", ['accepts_bookings' => 1])->assertForbidden();
        $this->actingAs($barber)->post('/admin/reservas/cierres', ['starts_on' => '2027-04-01', 'ends_on' => '2027-04-02'])->assertForbidden();
        $this->assertSame('Corte', $service->fresh()->name);
    }

    public function test_service_crud_and_validation(): void
    {
        $shop = $this->bookingShop();
        $owner = $this->owner($shop);

        $this->actingAs($owner)->post('/admin/reservas/servicios', [
            'name' => 'Corte + barba', 'description' => 'Completo', 'duration_minutes' => 45, 'price' => '17,50', 'active' => 1, 'sort_order' => 2,
        ])->assertSessionHasNoErrors();
        $service = $shop->services()->firstOrFail();
        $this->assertSame([45, 1750, true], [$service->duration_minutes, $service->price_cents, $service->active]);
        $this->actingAs($owner)->get('/admin/reservas/servicios')->assertOk()->assertSee('Corte + barba');

        $this->actingAs($owner)->put("/admin/reservas/servicios/{$service->id}", ['name' => 'Corte', 'duration_minutes' => 30, 'price' => '', 'sort_order' => 0])->assertSessionHasNoErrors();
        $service->refresh();
        $this->assertSame(['Corte', 30, null, false], [$service->name, $service->duration_minutes, $service->price_cents, $service->active]);

        foreach ([['duration_minutes' => 7], ['duration_minutes' => 3], ['duration_minutes' => 485], ['name' => ''], ['name' => str_repeat('a', 81)],
            ['description' => str_repeat('a', 201)], ['price' => '12,345'], ['price' => 'gratis']] as $bad) {
            $this->actingAs($owner)->post('/admin/reservas/servicios', $bad + ['name' => 'N', 'duration_minutes' => 30])->assertSessionHasErrors(array_key_first($bad));
        }

        $this->actingAs($owner)->delete("/admin/reservas/servicios/{$service->id}")->assertSessionHasNoErrors();
        $this->assertSame(0, $shop->services()->count());
    }

    public function test_service_with_future_bookings_cannot_be_deleted_and_other_shop_is_404(): void
    {
        $this->freezeNow();
        $shop = $this->bookingShop();
        $service = $this->service($shop);
        $barber = $this->bookable($shop, [$service]);
        $this->makeBooking($shop, $service, $barber, '2027-03-16 10:00');

        $this->actingAs($this->owner($shop))->delete("/admin/reservas/servicios/{$service->id}")->assertSessionHasErrors('service');
        $this->assertSame(1, $shop->services()->count());

        $otherOwner = $this->owner($this->bookingShop());
        $this->actingAs($otherOwner)->put("/admin/reservas/servicios/{$service->id}", ['name' => 'Hack', 'duration_minutes' => 30])->assertNotFound();
        $this->actingAs($otherOwner)->delete("/admin/reservas/servicios/{$service->id}")->assertNotFound();
    }

    public function test_owner_configures_staff_services_schedule_and_time_off(): void
    {
        $shop = $this->bookingShop();
        $owner = $this->owner($shop);
        $barber = $this->barber($shop);
        $service = $this->service($shop);
        $foreignService = $this->service($this->bookingShop());

        $this->actingAs($owner)->get('/admin/reservas/equipo')->assertOk()->assertSee($barber->name);
        $this->actingAs($owner)->get("/admin/reservas/equipo/{$barber->id}")->assertOk()->assertSee('Horario semanal');

        $this->actingAs($owner)->put("/admin/reservas/equipo/{$barber->id}", ['accepts_bookings' => 1, 'services' => [$service->id, $foreignService->id]])->assertSessionHasNoErrors();
        $this->assertTrue($barber->fresh()->accepts_bookings);
        $this->assertSame([$service->id], $barber->services()->pluck('services.id')->all()); // el de otra barbería se ignora

        $this->actingAs($owner)->put("/admin/reservas/equipo/{$barber->id}/horario", ['schedule' => [
            '1' => [['start' => '10:00', 'end' => '14:00'], ['start' => '16:00', 'end' => '20:00']],
            '6' => [['start' => '10:00', 'end' => '13:00']],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(3, StaffSchedule::where('user_id', $barber->id)->count());
        $this->assertSame(2, StaffSchedule::where('user_id', $barber->id)->where('weekday', 1)->count());

        // Se sustituye por completo.
        $this->actingAs($owner)->put("/admin/reservas/equipo/{$barber->id}/horario", ['schedule' => []])->assertSessionHasNoErrors();
        $this->assertSame(0, StaffSchedule::where('user_id', $barber->id)->count());

        foreach ([
            ['1' => [['start' => '14:00', 'end' => '10:00']]],
            ['1' => [['start' => '10:00', 'end' => '14:00'], ['start' => '13:00', 'end' => '15:00']]],
            ['9' => [['start' => '10:00', 'end' => '14:00']]],
            ['1' => [['start' => '25:00', 'end' => '26:00']]],
        ] as $bad) {
            $this->actingAs($owner)->put("/admin/reservas/equipo/{$barber->id}/horario", ['schedule' => $bad])->assertSessionHasErrors();
        }
        $this->assertSame(0, StaffSchedule::where('user_id', $barber->id)->count());

        $this->actingAs($owner)->post("/admin/reservas/equipo/{$barber->id}/ausencias", ['starts_at' => '2027-03-20T10:00', 'ends_at' => '2027-03-22T20:00', 'note' => 'Vacaciones'])->assertSessionHasNoErrors();
        $off = StaffTimeOff::firstOrFail();
        $this->assertSame('2027-03-20 09:00:00', $off->getRawOriginal('starts_at')); // Madrid CET -> UTC
        $this->actingAs($owner)->post("/admin/reservas/equipo/{$barber->id}/ausencias", ['starts_at' => '2027-03-20T10:00', 'ends_at' => '2027-03-20T09:00'])->assertSessionHasErrors('ends_at');
        $this->actingAs($owner)->delete("/admin/reservas/equipo/{$barber->id}/ausencias/{$off->id}")->assertSessionHasNoErrors();
        $this->assertSame(0, StaffTimeOff::count());
    }

    public function test_only_own_team_members_can_be_configured(): void
    {
        $shop = $this->bookingShop();
        $owner = $this->owner($shop);
        $foreign = $this->barber($this->bookingShop());
        $platform = User::factory()->create(['is_platform_admin' => true, 'barbershop_id' => $shop->id, 'role' => 'barber']);

        $this->actingAs($owner)->get("/admin/reservas/equipo/{$foreign->id}")->assertNotFound();
        $this->actingAs($owner)->put("/admin/reservas/equipo/{$foreign->id}", ['accepts_bookings' => 1])->assertNotFound();
        $this->actingAs($owner)->put("/admin/reservas/equipo/{$platform->id}", ['accepts_bookings' => 1])->assertNotFound();
        $this->assertFalse($foreign->fresh()->accepts_bookings);
    }

    public function test_closures_crud(): void
    {
        $this->freezeNow();
        $shop = $this->bookingShop();
        $owner = $this->owner($shop);

        $this->actingAs($owner)->post('/admin/reservas/cierres', ['starts_on' => '2027-04-01', 'ends_on' => '2027-04-05', 'note' => 'Semana Santa'])->assertSessionHasNoErrors();
        $this->actingAs($owner)->post('/admin/reservas/cierres', ['starts_on' => '2027-04-05', 'ends_on' => '2027-04-01'])->assertSessionHasErrors('ends_on');
        $closure = ShopClosure::firstOrFail();
        $this->actingAs($owner)->get('/admin/reservas')->assertSee('Semana Santa');

        $this->actingAs($this->owner($this->bookingShop()))->delete("/admin/reservas/cierres/{$closure->id}")->assertNotFound();
        $this->actingAs($owner)->delete("/admin/reservas/cierres/{$closure->id}")->assertSessionHasNoErrors();
        $this->assertSame(0, ShopClosure::count());
    }

    public function test_agenda_visibility_barber_sees_only_own_and_owner_sees_all(): void
    {
        $this->freezeNow();
        $shop = $this->bookingShop();
        $service = $this->service($shop);
        $ana = $this->bookable($shop, [$service]);
        $bea = $this->bookable($shop, [$service]);
        $this->makeBooking($shop, $service, $ana, '2027-03-16 10:00', ['name' => 'Clienta DeAna']);
        $this->makeBooking($shop, $service, $bea, '2027-03-16 11:00', ['name' => 'Clienta DeBea']);

        $this->actingAs($ana)->get('/admin/agenda?fecha=2027-03-16')->assertOk()->assertSee('Clienta DeAna')->assertDontSee('Clienta DeBea');
        // Un barbero no puede ver la de otro ni forzando el filtro.
        $this->actingAs($ana)->get("/admin/agenda?fecha=2027-03-16&barbero={$bea->id}")->assertOk()->assertDontSee('Clienta DeBea');

        $owner = $this->owner($shop);
        $this->actingAs($owner)->get('/admin/agenda?fecha=2027-03-16')->assertOk()->assertSee('Clienta DeAna')->assertSee('Clienta DeBea');
        $this->actingAs($owner)->get("/admin/agenda?fecha=2027-03-16&barbero={$bea->id}")->assertOk()->assertDontSee('Clienta DeAna')->assertSee('Clienta DeBea');
        $this->actingAs($owner)->get('/admin/agenda?fecha=2027-03-16&vista=semana')->assertOk()->assertSee('Clienta DeAna');
        $this->actingAs($owner)->get('/admin/agenda?fecha=basura')->assertOk();
    }

    public function test_booking_actions_respect_roles_and_shops(): void
    {
        $this->freezeNow();
        $shop = $this->bookingShop();
        $service = $this->service($shop);
        $ana = $this->bookable($shop, [$service]);
        $bea = $this->bookable($shop, [$service]);
        $owner = $this->owner($shop);
        $stranger = $this->owner($this->bookingShop());
        $beas = $this->makeBooking($shop, $service, $bea, '2027-03-16 10:00');

        foreach (['cancelar', 'completar', 'ausente', 'sellar'] as $action) {
            $this->actingAs($ana)->post("/admin/agenda/{$beas->id}/{$action}")->assertForbidden();
            $this->actingAs($stranger)->post("/admin/agenda/{$beas->id}/{$action}")->assertNotFound();
        }
        $this->actingAs($ana)->post("/admin/agenda/{$beas->id}/mover", ['date' => '2027-03-17', 'time' => '10:00'])->assertForbidden();
        $this->actingAs($stranger)->post("/admin/agenda/{$beas->id}/mover", ['date' => '2027-03-17', 'time' => '10:00'])->assertNotFound();
        $this->assertSame('confirmed', $beas->fresh()->status);

        // Dueño y la propia barbera sí.
        $this->actingAs($bea)->post("/admin/agenda/{$beas->id}/completar")->assertSessionHasNoErrors();
        $this->assertSame('completed', $beas->fresh()->status);
        $other = $this->makeBooking($shop, $service, $bea, '2027-03-16 11:00');
        $this->actingAs($owner)->post("/admin/agenda/{$other->id}/cancelar")->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $other->fresh()->status);
        $noShow = $this->makeBooking($shop, $service, $bea, '2027-03-16 12:00');
        $this->actingAs($owner)->post("/admin/agenda/{$noShow->id}/ausente")->assertSessionHasNoErrors();
        $this->assertSame('no_show', $noShow->fresh()->status);

        // Una cita cancelada no se puede marcar como realizada.
        $this->actingAs($owner)->post("/admin/agenda/{$other->id}/completar")->assertSessionHasErrors('booking');
    }

    public function test_manual_booking_and_move_from_panel(): void
    {
        $this->freezeNow();
        $shop = $this->bookingShop();
        $service = $this->service($shop);
        $ana = $this->bookable($shop, [$service]);
        $bea = $this->bookable($shop, [$service]);
        $owner = $this->owner($shop);
        $pass = $this->passFor($shop);
        $pass->customer->forceFill(['phone' => '655443322'])->save();

        $payload = ['service_id' => $service->id, 'staff_id' => $ana->id, 'date' => '2027-03-16', 'time' => '10:00', 'name' => 'Pepe', 'phone' => '655443322'];
        $this->actingAs($owner)->post('/admin/agenda', $payload)->assertSessionHasNoErrors();
        $booking = Booking::firstOrFail();
        $this->assertSame('panel', $booking->source);
        $this->assertSame($pass->customer_id, $booking->customer_id); // enlaza con el cliente del mismo teléfono

        // Solape: rechazado, también con «forzar».
        $this->actingAs($owner)->post('/admin/agenda', ['time' => '10:15'] + $payload)->assertSessionHasErrors('booking');
        $this->actingAs($owner)->post('/admin/agenda', ['time' => '10:15', 'force' => 1] + $payload)->assertSessionHasErrors('booking');
        // Fuera de horario: solo con forzar (y solo el dueño).
        $this->actingAs($owner)->post('/admin/agenda', ['time' => '22:00'] + $payload)->assertSessionHasErrors('booking');
        $this->actingAs($ana)->post('/admin/agenda', ['time' => '22:00', 'force' => 1] + $payload)->assertSessionHasErrors('booking');
        $this->actingAs($owner)->post('/admin/agenda', ['time' => '22:00', 'force' => 1] + $payload)->assertSessionHasNoErrors();
        $this->assertSame(2, Booking::count());

        // Un barbero solo crea en su propia agenda aunque mande otro staff_id.
        $this->actingAs($bea)->post('/admin/agenda', ['staff_id' => $ana->id, 'time' => '12:00', 'phone' => ''] + $payload)->assertSessionHasNoErrors();
        $this->assertSame($bea->id, Booking::latest('id')->first()->staff_id);

        // Mover.
        $this->actingAs($owner)->post("/admin/agenda/{$booking->id}/mover", ['date' => '2027-03-17', 'time' => '12:00'])->assertSessionHasNoErrors();
        $this->assertSame(1, $booking->fresh()->sequence);
        $this->assertSame('2027-03-17 11:00:00', $booking->fresh()->getRawOriginal('starts_at'));
        $this->actingAs($owner)->post("/admin/agenda/{$booking->id}/mover", ['date' => '2027-03-17', 'time' => '23:00'])->assertSessionHasErrors('booking');

        // Huecos JSON para el formulario.
        $this->actingAs($owner)->getJson("/admin/agenda/huecos?service={$service->id}&date=2027-03-16&staff={$ana->id}")->assertOk()->assertJsonStructure(['times']);
    }

    public function test_stamping_a_completed_booking_is_idempotent(): void
    {
        $this->freezeNow();
        $shop = $this->bookingShop();
        $service = $this->service($shop);
        $barber = $this->bookable($shop, [$service]);
        $pass = $this->passFor($shop);
        $booking = $this->makeBooking($shop, $service, $barber, '2027-03-16 10:00', ['customer_id' => $pass->customer_id, 'name' => $pass->customer->name]);

        // Aún no realizada: no sella.
        $this->actingAs($barber)->post("/admin/agenda/{$booking->id}/sellar")->assertSessionHasErrors('stamp');

        $this->actingAs($barber)->post("/admin/agenda/{$booking->id}/completar");
        $this->actingAs($barber)->get('/admin/agenda?fecha=2027-03-16')->assertOk()->assertSee('Sellar tarjeta');
        $this->actingAs($barber)->post("/admin/agenda/{$booking->id}/sellar")->assertSessionHasNoErrors();
        $this->assertSame(1, $pass->fresh()->stamps);
        $this->actingAs($barber)->post("/admin/agenda/{$booking->id}/sellar");
        $this->assertSame(1, $pass->fresh()->stamps);
        $this->actingAs($barber)->get('/admin/agenda?fecha=2027-03-16')->assertSee('Tarjeta sellada');
    }

    public function test_member_with_future_bookings_cannot_be_deleted(): void
    {
        $this->freezeNow();
        $shop = $this->bookingShop();
        $service = $this->service($shop);
        $owner = $this->owner($shop);
        $busy = $this->bookable($shop, [$service]);
        $free = $this->barber($shop);
        $booking = $this->makeBooking($shop, $service, $busy, '2027-03-16 10:00');

        $this->actingAs($owner)->delete("/admin/equipo/{$busy->id}")->assertSessionHasErrors('team');
        $this->assertNotNull($busy->fresh());

        $this->actingAs($owner)->delete("/admin/equipo/{$free->id}")->assertSessionHasNoErrors();
        $this->assertNull($free->fresh());

        // Tras cancelar sus citas ya se puede eliminar, y el histórico se conserva.
        $this->actingAs($owner)->post("/admin/agenda/{$booking->id}/cancelar");
        $this->actingAs($owner)->delete("/admin/equipo/{$busy->id}")->assertSessionHasNoErrors();
        $this->assertNull($busy->fresh());
        $this->assertNull($booking->fresh()->staff_id);
    }
}
