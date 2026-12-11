<?php

namespace Tests\Feature\BarberPass;

use App\Exceptions\BookingException;
use App\Models\ShopClosure;
use App\Models\StaffTimeOff;
use App\Services\Booking\Availability;
use App\Services\Booking\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BarberPassHelpers;
use Tests\Support\BookingHelpers;
use Tests\TestCase;

class BookingAvailabilityTest extends TestCase
{
    use BarberPassHelpers, BookingHelpers, RefreshDatabase;

    private function times($shop, $service, ?int $staffId, string $date, bool $panel = false): array
    {
        $slots = app(Availability::class)->slots($shop, $service, $staffId, $date, $date, $panel);

        return Availability::times($slots[$date] ?? []);
    }

    public function test_slots_follow_schedule_ranges_duration_and_break(): void
    {
        $this->freezeNow();
        $shop = $this->bookingShop();
        $service = $this->service($shop, 60);
        $barber = $this->bookable($shop, [$service]);

        $times = $this->times($shop, $service, $barber->id, '2027-03-16');

        $this->assertSame('10:00', $times[0]);
        $this->assertContains('13:00', $times);          // 13:00-14:00 cabe justo
        $this->assertNotContains('13:15', $times);       // 13:15-14:15 se sale de la franja
        $this->assertNotContains('14:00', $times);       // pausa
        $this->assertNotContains('15:45', $times);
        $this->assertContains('16:00', $times);
        $this->assertContains('19:00', $times);
        $this->assertNotContains('19:15', $times);
        $this->assertSame(array_values(array_unique($times)), $times);
    }

    public function test_slot_interval_is_respected(): void
    {
        $this->freezeNow();
        $shop = $this->bookingShop(['booking_slot_interval' => 30]);
        $service = $this->service($shop, 30);
        $barber = $this->bookable($shop, [$service]);

        $times = $this->times($shop, $service, $barber->id, '2027-03-16');
        $this->assertContains('10:30', $times);
        $this->assertNotContains('10:15', $times);
    }

    public function test_staff_must_accept_bookings_and_perform_the_service(): void
    {
        $this->freezeNow();
        $shop = $this->bookingShop();
        $cut = $this->service($shop, 30);
        $beard = $this->service($shop, 30, ['name' => 'Barba']);
        $barber = $this->bookable($shop, [$cut]);

        $this->assertNotEmpty($this->times($shop, $cut, $barber->id, '2027-03-16'));
        $this->assertSame([], $this->times($shop, $beard, $barber->id, '2027-03-16'));

        $barber->forceFill(['accepts_bookings' => false])->save();
        $this->assertSame([], $this->times($shop, $cut, $barber->id, '2027-03-16'));
    }

    public function test_existing_bookings_block_slots_and_buffer_extends_the_block(): void
    {
        $this->freezeNow();
        $shop = $this->bookingShop();
        $service = $this->service($shop, 30);
        $barber = $this->bookable($shop, [$service]);
        $this->makeBooking($shop, $service, $barber, '2027-03-16 10:00');

        $times = $this->times($shop, $service, $barber->id, '2027-03-16');
        $this->assertNotContains('10:00', $times);
        $this->assertNotContains('10:15', $times);
        $this->assertContains('10:30', $times);

        $shop->forceFill(['booking_buffer' => 15])->save();
        $times = $this->times($shop->fresh(), $service, $barber->id, '2027-03-16');
        $this->assertNotContains('10:30', $times);       // 15 min de margen después
        $this->assertContains('10:45', $times);
        $this->assertNotContains('09:45', $times);
    }

    public function test_cancelled_bookings_do_not_block(): void
    {
        $this->freezeNow();
        $shop = $this->bookingShop();
        $service = $this->service($shop, 30);
        $barber = $this->bookable($shop, [$service]);
        $booking = $this->makeBooking($shop, $service, $barber, '2027-03-16 10:00');
        app(BookingService::class)->cancel($booking);

        $this->assertContains('10:00', $this->times($shop, $service, $barber->id, '2027-03-16'));
    }

    public function test_time_off_blocks_overlapping_slots(): void
    {
        $this->freezeNow();
        $shop = $this->bookingShop();
        $service = $this->service($shop, 30);
        $barber = $this->bookable($shop, [$service]);
        StaffTimeOff::create([
            'barbershop_id' => $shop->id, 'user_id' => $barber->id,
            'starts_at' => CarbonImmutable::parse('2027-03-16 11:00', 'Europe/Madrid')->utc(),
            'ends_at' => CarbonImmutable::parse('2027-03-16 12:00', 'Europe/Madrid')->utc(),
        ]);

        $times = $this->times($shop, $service, $barber->id, '2027-03-16');
        $this->assertContains('10:30', $times);      // termina justo a las 11:00
        $this->assertNotContains('10:45', $times);
        $this->assertNotContains('11:45', $times);
        $this->assertContains('12:00', $times);
    }

    public function test_shop_closures_remove_whole_days(): void
    {
        $this->freezeNow();
        $shop = $this->bookingShop();
        $service = $this->service($shop, 30);
        $barber = $this->bookable($shop, [$service]);
        ShopClosure::create(['barbershop_id' => $shop->id, 'starts_on' => '2027-03-16', 'ends_on' => '2027-03-17']);

        $this->assertSame([], $this->times($shop, $service, $barber->id, '2027-03-16'));
        $this->assertSame([], $this->times($shop, $service, $barber->id, '2027-03-17'));
        $this->assertNotEmpty($this->times($shop, $service, $barber->id, '2027-03-18'));
    }

    public function test_min_notice_and_past_times_are_excluded(): void
    {
        $this->freezeNow('2027-03-16 08:30:00'); // 09:30 en Madrid
        $shop = $this->bookingShop(['booking_min_notice' => 120]);
        $service = $this->service($shop, 30);
        $barber = $this->bookable($shop, [$service]);

        $times = $this->times($shop, $service, $barber->id, '2027-03-16');
        $this->assertSame('11:30', $times[0]);
        $this->assertNotContains('11:15', $times);

        // El panel no aplica antelación mínima, pero tampoco permite el pasado.
        $panel = $this->times($shop, $service, $barber->id, '2027-03-16', true);
        $this->assertSame('10:00', $panel[0]);
        $this->assertNotContains('09:45', $panel);
    }

    public function test_max_days_ahead_is_respected(): void
    {
        $this->freezeNow(); // lunes 15-03
        $shop = $this->bookingShop(['booking_max_days' => 3]);
        $service = $this->service($shop, 30);
        $barber = $this->bookable($shop, [$service]);

        $this->assertNotEmpty($this->times($shop, $service, $barber->id, '2027-03-18'));
        $this->assertSame([], $this->times($shop, $service, $barber->id, '2027-03-19'));
        $this->assertNotEmpty($this->times($shop, $service, $barber->id, '2027-03-19', true)); // panel: sin límite
    }

    public function test_dst_spring_forward_produces_correct_utc(): void
    {
        $this->freezeNow();
        $shop = $this->bookingShop();
        $service = $this->service($shop, 30);
        $barber = $this->bookable($shop, [$service]);
        $availability = app(Availability::class);

        // Sábado 27-03: CET (UTC+1). Domingo 28-03: CEST (UTC+2).
        $sat = $availability->slots($shop, $service, $barber->id, '2027-03-27', '2027-03-27')['2027-03-27'][$barber->id];
        $sun = $availability->slots($shop, $service, $barber->id, '2027-03-28', '2027-03-28')['2027-03-28'][$barber->id];
        $this->assertSame('2027-03-27 09:00:00', $sat['10:00']->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2027-03-28 08:00:00', $sun['10:00']->utc()->format('Y-m-d H:i:s'));
    }

    public function test_dst_spring_forward_skips_the_nonexistent_hour(): void
    {
        $this->freezeNow();
        $shop = $this->bookingShop();
        $service = $this->service($shop, 60);
        $barber = $this->bookable($shop, [$service], false, [['01:00', '04:00']]);

        // 28-03-2027: a las 02:00 los relojes pasan a las 03:00. Solo hay 2 horas reales entre 01:00 y 04:00.
        $times = $this->times($shop, $service, $barber->id, '2027-03-28');
        $this->assertSame(['01:00', '01:15', '01:30', '01:45', '03:00'], $times);
        $this->assertNotContains('02:00', $times);
        $this->assertNotContains('02:30', $times);
    }

    public function test_dst_fall_back_produces_correct_utc(): void
    {
        $this->freezeNow('2027-10-20 07:00:00');
        $shop = $this->bookingShop();
        $service = $this->service($shop, 30);
        $barber = $this->bookable($shop, [$service]);
        $availability = app(Availability::class);

        // Sábado 30-10: CEST (UTC+2). Domingo 31-10: CET (UTC+1).
        $sat = $availability->slots($shop, $service, $barber->id, '2027-10-30', '2027-10-30')['2027-10-30'][$barber->id];
        $sun = $availability->slots($shop, $service, $barber->id, '2027-10-31', '2027-10-31')['2027-10-31'][$barber->id];
        $this->assertSame('2027-10-30 08:00:00', $sat['10:00']->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2027-10-31 09:00:00', $sun['10:00']->utc()->format('Y-m-d H:i:s'));
    }

    public function test_booking_stored_in_utc_for_a_dst_day(): void
    {
        $this->freezeNow();
        $shop = $this->bookingShop();
        $service = $this->service($shop, 30);
        $barber = $this->bookable($shop, [$service]);

        $booking = $this->makeBooking($shop, $service, $barber, '2027-03-28 10:00');

        $this->assertSame('2027-03-28 08:00:00', $booking->fresh()->getRawOriginal('starts_at'));
        $this->assertSame('10:00', $booking->fresh()->localStart($shop)->format('H:i'));
    }

    public function test_different_timezone_setting_is_used(): void
    {
        $this->freezeNow();
        $shop = $this->bookingShop(['booking_timezone' => 'Atlantic/Canary']);
        $service = $this->service($shop, 30);
        $barber = $this->bookable($shop, [$service]);

        $slots = app(Availability::class)->slots($shop, $service, $barber->id, '2027-03-16', '2027-03-16')['2027-03-16'][$barber->id];
        $this->assertSame('10:00', $slots['10:00']->utc()->format('H:i')); // Canarias en marzo: UTC+0
    }

    public function test_double_booking_is_rejected_for_same_and_overlapping_start(): void
    {
        $this->freezeNow();
        $shop = $this->bookingShop();
        $service = $this->service($shop, 30);
        $barber = $this->bookable($shop, [$service]);
        $this->makeBooking($shop, $service, $barber, '2027-03-16 10:00');

        foreach (['2027-03-16 10:00', '2027-03-16 10:15', '2027-03-16 09:45'] as $when) {
            try {
                $this->makeBooking($shop, $service, $barber, $when);
                $this->fail("Debió rechazar {$when}");
            } catch (BookingException $e) {
                $this->assertStringContainsString('ocuparse', $e->getMessage());
            }
        }
        $this->assertSame(1, $shop->bookings()->count());
        $this->makeBooking($shop, $service, $barber, '2027-03-16 10:30'); // contigua: vale
        $this->assertSame(2, $shop->bookings()->count());
    }

    public function test_any_barber_assigns_the_one_with_fewest_bookings_that_day(): void
    {
        $this->freezeNow();
        $shop = $this->bookingShop();
        $service = $this->service($shop, 30);
        $a = $this->bookable($shop, [$service]);
        $b = $this->bookable($shop, [$service]);
        $this->makeBooking($shop, $service, $a, '2027-03-16 12:00');

        $booking = app(BookingService::class)->book(
            $shop, $service, null, CarbonImmutable::parse('2027-03-16 10:00', 'Europe/Madrid')->utc(),
            ['name' => 'Cliente Prueba', 'phone' => '600111222', 'email' => null, 'customer_id' => null],
        );
        $this->assertSame($b->id, $booking->staff_id);

        // Mismo hueco otra vez: ahora los dos tienen 1 cita; empata y gana el id menor (A, libre a esa hora).
        $second = app(BookingService::class)->book(
            $shop, $service, null, CarbonImmutable::parse('2027-03-16 10:00', 'Europe/Madrid')->utc(),
            ['name' => 'Otro Cliente', 'phone' => '600111333', 'email' => null, 'customer_id' => null],
        );
        $this->assertSame($a->id, $second->staff_id);

        // Tercero a la misma hora: nadie libre.
        $this->expectException(BookingException::class);
        app(BookingService::class)->book(
            $shop, $service, null, CarbonImmutable::parse('2027-03-16 10:00', 'Europe/Madrid')->utc(),
            ['name' => 'Tercer Cliente', 'phone' => '600111444', 'email' => null, 'customer_id' => null],
        );
    }

    public function test_union_of_slots_for_any_barber(): void
    {
        $this->freezeNow();
        $shop = $this->bookingShop();
        $service = $this->service($shop, 30);
        $a = $this->bookable($shop, [$service], false, [['10:00', '11:00']]);
        $this->bookable($shop, [$service], false, [['11:00', '12:00']]);

        $this->assertSame(['10:00', '10:15', '10:30', '11:00', '11:15', '11:30'], $this->times($shop, $service, null, '2027-03-16'));
        $this->assertSame(['10:00', '10:15', '10:30'], $this->times($shop, $service, $a->id, '2027-03-16'));
    }

    public function test_staff_from_another_shop_never_appears(): void
    {
        $this->freezeNow();
        $shop = $this->bookingShop();
        $other = $this->bookingShop();
        $service = $this->service($shop, 30);
        $this->bookable($other, [$service]); // servicio de otra barbería asignado por error

        $this->assertSame([], $this->times($shop, $service, null, '2027-03-16'));
    }
}
