<?php

namespace Tests\Feature\BarberPass;

use App\Models\Barbershop;
use App\Models\Service;
use App\Models\ShopClosure;
use App\Models\StaffSchedule;
use App\Models\StaffTimeOff;
use App\Models\User;
use App\Services\Booking\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BarberPassHelpers;
use Tests\Support\BookingHelpers;
use Tests\TestCase;

/** Calendario mensual de disponibilidad (cliente) y vista mensual de la agenda (negocio). «Ahora»: lunes 15-03-2027. */
class BookingCalendarTest extends TestCase
{
    use BarberPassHelpers, BookingHelpers, RefreshDatabase;

    private int $phone = 0;

    /** @return array{0: Barbershop, 1: Service, 2: User} */
    private function scene(array $shopAttrs = []): array
    {
        $this->freezeNow();
        $shop = $this->bookingShop($shopAttrs + ['booking_slot_interval' => 30]);
        $service = $this->service($shop, 30);
        $barber = $this->bookable($shop, [$service]);

        return [$shop, $service, $barber];
    }

    /** Reserva las primeras $n horas (de las 16 de un día de 10-14 y 16-20). */
    private function fill(Barbershop $shop, Service $service, User $barber, string $date, int $n): void
    {
        $times = ['10:00', '10:30', '11:00', '11:30', '12:00', '12:30', '13:00', '13:30', '16:00', '16:30', '17:00', '17:30', '18:00', '18:30', '19:00', '19:30'];
        foreach (array_slice($times, 0, $n) as $t) {
            $this->makeBooking($shop, $service, $barber, "{$date} {$t}", ['phone' => '6000'.str_pad((string) ++$this->phone, 5, '0', STR_PAD_LEFT)]);
        }
    }

    private function month(Barbershop $shop, Service $service, string $month = '2027-03', string $extra = '')
    {
        return $this->getJson("/b/{$shop->slug}/reservar/mes?service={$service->id}&month={$month}{$extra}");
    }

    public function test_month_statuses_for_crafted_scenarios(): void
    {
        [$shop, $service, $barber] = $this->scene(['booking_max_days' => 10]);
        $this->fill($shop, $service, $barber, '2027-03-17', 14); // 2 libres -> pocas
        $this->fill($shop, $service, $barber, '2027-03-18', 16); // completo
        $this->fill($shop, $service, $barber, '2027-03-19', 8);  // 8/16 = 50 % -> pocas
        $this->fill($shop, $service, $barber, '2027-03-20', 4);  // 12/16 -> libre
        ShopClosure::create(['barbershop_id' => $shop->id, 'starts_on' => '2027-03-22', 'ends_on' => '2027-03-22']);
        StaffSchedule::where('user_id', $barber->id)->where('weekday', 2)->delete(); // martes sin horario

        $res = $this->month($shop, $service)->assertOk()->assertHeader('Cache-Control');
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
        $days = $res->json('days');

        $this->assertCount(31, $days);
        $this->assertSame('2027-03', $res->json('month'));
        $this->assertSame(['status' => 'closed', 'free' => 0], $days['2027-03-14']); // pasado
        $this->assertSame('green', $days['2027-03-15']['status']); // hoy: las horas pasadas no cuentan como ocupadas
        $this->assertSame('closed', $days['2027-03-16']['status']); // martes sin horario
        $this->assertSame('yellow', $days['2027-03-17']['status']);
        $this->assertSame(2, $days['2027-03-17']['free']);
        $this->assertSame('red', $days['2027-03-18']['status']);
        $this->assertSame('yellow', $days['2027-03-19']['status']);
        $this->assertSame('green', $days['2027-03-20']['status']);
        $this->assertSame(12, $days['2027-03-20']['free']);
        $this->assertSame('closed', $days['2027-03-22']['status']); // cierre
        $this->assertSame('green', $days['2027-03-24']['status']);
        $this->assertSame('green', $days['2027-03-25']['status']); // último día permitido
        $this->assertSame('closed', $days['2027-03-26']['status']); // más allá de max_days
        $this->assertSame('closed', $days['2027-03-31']['status']);
    }

    public function test_few_free_slots_is_yellow_even_above_half(): void
    {
        [$shop, $service, $barber] = $this->scene();
        $this->fill($shop, $service, $barber, '2027-03-17', 4); // 12 de 16 libres -> verde
        $this->assertSame('green', $this->month($shop, $service)->json('days.2027-03-17.status'));

        // Servicio de 4 h: solo 2 huecos al día (todos libres, 100 %) pero <= 3 -> pocas horas.
        $long = $this->service($shop, 240, ['name' => 'Largo']);
        $barber->services()->attach($long->id);
        $res = $this->month($shop, $long)->json('days.2027-03-18');
        $this->assertSame(2, $res['free']);
        $this->assertSame('yellow', $res['status']);
    }

    public function test_staff_filter_is_respected_and_json_has_no_customer_data(): void
    {
        [$shop, $service, $ana] = $this->scene();
        $bea = $this->bookable($shop, [$service]);
        $this->makeBooking($shop, $service, $ana, '2027-03-17 10:00', ['name' => 'Secreta Clienta', 'phone' => '600999888']);
        $this->fill($shop, $service, $ana, '2027-03-18', 16);

        $this->assertSame('red', $this->month($shop, $service, '2027-03', "&staff={$ana->id}")->json('days.2027-03-18.status'));
        $this->assertSame('green', $this->month($shop, $service, '2027-03', "&staff={$bea->id}")->json('days.2027-03-18.status'));
        $this->assertSame('yellow', $this->month($shop, $service)->json('days.2027-03-18.status')); // 16 de 32 libres

        $res = $this->month($shop, $service)->assertOk();
        $this->assertStringNotContainsString('Secreta', $res->getContent());
        $this->assertStringNotContainsString('600999888', $res->getContent());
        $this->assertEqualsCanonicalizing(['month', 'min', 'max', 'today', 'days'], array_keys($res->json()));
    }

    public function test_month_endpoint_errors(): void
    {
        [$shop, $service] = $this->scene();
        $off = $this->bookingShop();
        $offService = $this->service($off);
        $off->forceFill(['booking_enabled' => false])->save();

        $this->getJson("/b/{$shop->slug}/reservar/mes?service={$service->id}&month=2027-13")->assertStatus(422);
        $this->getJson("/b/{$shop->slug}/reservar/mes?service={$service->id}&month=basura")->assertStatus(422);
        $this->getJson("/b/{$shop->slug}/reservar/mes?service={$service->id}")->assertStatus(422);
        $this->getJson("/b/{$shop->slug}/reservar/mes?month=2027-03")->assertStatus(422);
        $this->getJson("/b/{$off->slug}/reservar/mes?service={$offService->id}&month=2027-03")->assertNotFound();
        $this->getJson("/b/{$shop->slug}/reservar/mes?service={$offService->id}&month=2027-03")->assertNotFound(); // servicio ajeno
    }

    public function test_dst_month_is_safe(): void
    {
        [$shop, $service] = $this->scene();
        $days = $this->month($shop, $service, '2027-03')->assertOk()->json('days');

        $this->assertSame('green', $days['2027-03-27']['status']);
        $this->assertSame('green', $days['2027-03-28']['status']); // cambio de hora
        $this->assertSame(16, $days['2027-03-28']['free']);
        $this->assertSame('green', $days['2027-03-29']['status']);

        $oct = $this->month($shop, $service, '2027-10')->assertOk()->json('days');
        $this->assertSame([], array_filter($oct, fn ($d) => $d['status'] !== 'closed')); // fuera de max_days (60)
    }

    public function test_reschedule_month_ignores_own_booking_and_booking_page_renders_calendar(): void
    {
        [$shop, $service, $barber] = $this->scene();
        $this->fill($shop, $service, $barber, '2027-03-18', 15);
        $mine = $this->makeBooking($shop, $service, $barber, '2027-03-18 19:30', ['phone' => '600777666']);

        $this->assertSame('red', $this->month($shop, $service, '2027-03', "&staff={$barber->id}")->json('days.2027-03-18.status'));
        $res = $this->getJson("/cita/{$mine->manage_token}/mes?month=2027-03")->assertOk();
        $this->assertSame(1, $res->json('days.2027-03-18.free')); // su propia hora cuenta como libre
        $this->getJson("/cita/{$mine->manage_token}/mes?month=nada")->assertStatus(422);

        $this->get("/b/{$shop->slug}/reservar")->assertOk()->assertSee('Mes anterior')->assertSee('Pocas horas');
        $this->get("/cita/{$mine->manage_token}/cambiar")->assertOk()->assertSee('Mes siguiente');
    }

    public function test_admin_month_view_shows_counts_and_colors_and_is_the_default(): void
    {
        [$shop, $service, $ana] = $this->scene();
        $owner = $this->owner($shop);
        $this->fill($shop, $service, $ana, '2027-03-17', 3);
        $this->fill($shop, $service, $ana, '2027-03-18', 16);
        $cancelled = $this->makeBooking($shop, $service, $ana, '2027-03-19 10:00', ['phone' => '600555444']);
        app(BookingService::class)->cancel($cancelled);

        $res = $this->actingAs($owner)->get('/admin/agenda')->assertOk()->assertSee('Calendario del mes');
        $res->assertSee('data-day="2027-03-17" data-status="green" data-count="3"', false);
        $res->assertSee('data-day="2027-03-18" data-status="red" data-count="16"', false);
        $res->assertSee('data-day="2027-03-19" data-status="green" data-count="0"', false); // la cancelada no cuenta
        $res->assertSee('data-day="2027-03-10" data-status="past"', false);
        $res->assertSee('/admin/agenda?fecha=2027-03-18', false); // enlace al día

        // Con fecha: calendario del mes + ese día debajo.
        $this->actingAs($owner)->get('/admin/agenda?fecha=2027-03-16')->assertOk()->assertSee('Calendario del mes')->assertSee('Martes 16 de marzo');
        $this->actingAs($owner)->get('/admin/agenda?vista=mes&fecha=2027-04-10')->assertOk()->assertSee('data-day="2027-04-30"', false);
    }

    public function test_admin_month_barber_sees_only_own_counts_and_shops_are_isolated(): void
    {
        [$shop, $service, $ana] = $this->scene();
        $bea = $this->bookable($shop, [$service]);
        $owner = $this->owner($shop);
        $this->fill($shop, $service, $ana, '2027-03-17', 3);
        $this->fill($shop, $service, $bea, '2027-03-17', 2);

        $other = $this->bookingShop();
        $otherService = $this->service($other);
        $otherBarber = $this->bookable($other, [$otherService]);
        $this->fill($other, $otherService, $otherBarber, '2027-03-17', 7);

        $count = fn ($user, string $q = '') => $this->actingAs($user)->get('/admin/agenda?vista=mes&fecha=2027-03-16'.$q)->assertOk();

        $count($owner)->assertSee('data-day="2027-03-17" data-status="green" data-count="5"', false);
        $count($owner, "&barbero={$bea->id}")->assertSee('data-day="2027-03-17" data-status="green" data-count="2"', false);
        $count($ana)->assertSee('data-day="2027-03-17" data-status="green" data-count="3"', false);
        // Un barbero no puede ver los de otro forzando el filtro.
        $count($ana, "&barbero={$bea->id}")->assertSee('data-day="2027-03-17" data-status="green" data-count="3"', false);
        $this->actingAs($this->owner($other))->get('/admin/agenda?vista=mes&fecha=2027-03-16')->assertSee('data-day="2027-03-17" data-status="green" data-count="7"', false);
    }

    public function test_agenda_shows_calendar_and_selected_day_with_free_and_occupied_times(): void
    {
        [$shop, $service, $ana] = $this->scene();
        $owner = $this->owner($shop);
        $this->makeBooking($shop, $service, $ana, '2027-03-16 10:30', ['name' => 'Clienta Visible', 'phone' => '611222333']);
        $cancelled = $this->makeBooking($shop, $service, $ana, '2027-03-16 11:00', ['name' => 'Clienta Cancelada', 'phone' => '611222334']);
        app(BookingService::class)->cancel($cancelled);

        $res = $this->actingAs($owner)->get('/admin/agenda?fecha=2027-03-16&vista=semana')->assertOk();
        $res->assertSee('Calendario del mes')->assertSee('Martes 16 de marzo')->assertSee('Clienta Visible')->assertSee('Libre')
            ->assertSee('Canceladas (1)')->assertSee('data-selected="1"', false)->assertSee('+ Reservar aquí')
            ->assertDontSee('Semana</a>', false);

        // Sin sesión: no se ve nada del cliente.
        auth()->logout();
        $this->get('/admin/agenda?fecha=2027-03-16')->assertRedirect();
    }

    public function test_agenda_day_shows_breaks_and_closed_days(): void
    {
        [$shop, $service, $ana] = $this->scene();
        StaffTimeOff::create(['barbershop_id' => $shop->id, 'user_id' => $ana->id, 'starts_at' => '2027-03-16 09:00:00', 'ends_at' => '2027-03-16 10:00:00', 'note' => 'Médico']);
        ShopClosure::create(['barbershop_id' => $shop->id, 'starts_on' => '2027-03-17', 'ends_on' => '2027-03-17']);
        $owner = $this->owner($shop);

        $this->actingAs($owner)->get('/admin/agenda?fecha=2027-03-16')->assertOk()->assertSee('Descanso / Ausencia')->assertSee('Médico');
        $this->actingAs($owner)->get('/admin/agenda?fecha=2027-03-17')->assertOk()->assertSee('Cerrado (sin horario este día)')->assertDontSee('+ Reservar aquí');
    }

    public function test_agenda_prefill_params_open_the_manual_form(): void
    {
        [$shop, $service, $ana] = $this->scene();
        $owner = $this->owner($shop);

        $res = $this->actingAs($owner)->get("/admin/agenda?fecha=2027-03-16&hora=11:30&con={$ana->id}")->assertOk();
        $res->assertSee('id="nueva"', false)->assertSee('11:30')->assertSeeInOrder(['<details id="nueva"', 'open'], false);
        $this->assertStringContainsString('\u0022time\u0022:\u002211:30\u0022', $res->getContent());
        $this->actingAs($owner)->get('/admin/agenda?fecha=2027-03-16&hora=basura')->assertOk()->assertDontSee('basura', false);
    }

    public function test_agenda_barber_day_shows_only_own_times(): void
    {
        [$shop, $service, $ana] = $this->scene();
        $bea = $this->bookable($shop, [$service]);
        $this->makeBooking($shop, $service, $bea, '2027-03-16 12:00', ['name' => 'Clienta DeBea']);

        $this->actingAs($ana)->get('/admin/agenda?fecha=2027-03-16')->assertOk()->assertDontSee('Clienta DeBea')->assertDontSee($bea->name);
    }
}
