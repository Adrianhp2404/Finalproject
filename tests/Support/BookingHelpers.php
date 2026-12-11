<?php

namespace Tests\Support;

use App\Models\Barbershop;
use App\Models\Booking;
use App\Models\Service;
use App\Models\StaffSchedule;
use App\Models\User;
use App\Services\Booking\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** Utilidades para los tests de reservas. «Ahora» fijo: lunes 15-03-2027, 08:00 en Madrid (07:00 UTC). */
trait BookingHelpers
{
    protected function freezeNow(string $utc = '2027-03-15 07:00:00'): void
    {
        $this->travelTo(CarbonImmutable::parse($utc, 'UTC'));
    }

    protected function bookingShop(array $attrs = []): Barbershop
    {
        // fresh(): recarga los valores por defecto de la base de datos (intervalo, antelación, zona…).
        return $this->shop($attrs + ['booking_enabled' => true])->fresh();
    }

    protected function service(Barbershop $shop, int $minutes = 30, array $attrs = []): Service
    {
        $service = new Service($attrs + ['name' => 'Corte', 'duration_minutes' => $minutes, 'price_cents' => 1500, 'active' => true, 'sort_order' => 0]);
        $service->barbershop_id = $shop->id;
        $service->save();

        return $service;
    }

    /**
     * Barbero que acepta citas, hace los servicios dados y trabaja todos los días 10-14 y 16-20.
     *
     * @param  list<Service>  $services
     */
    protected function bookable(Barbershop $shop, array $services, bool $owner = false, ?array $ranges = null): User
    {
        $user = $owner ? $this->owner($shop) : $this->barber($shop);
        $user->forceFill(['accepts_bookings' => true])->save();
        $user->services()->sync(array_map(fn ($s) => $s->id, $services));
        foreach ($ranges ?? [['10:00', '14:00'], ['16:00', '20:00']] as [$start, $end]) {
            foreach (range(1, 7) as $weekday) {
                StaffSchedule::create(['barbershop_id' => $shop->id, 'user_id' => $user->id, 'weekday' => $weekday, 'start_time' => $start, 'end_time' => $end]);
            }
        }

        return $user;
    }

    /** Crea una cita directamente con la hora local de Madrid dada. */
    protected function makeBooking(Barbershop $shop, Service $service, User $staff, string $localDateTime, array $client = []): Booking
    {
        return app(BookingService::class)->book(
            $shop, $service, $staff->id, CarbonImmutable::parse($localDateTime, $shop->bookingTimezone())->utc(),
            $client + ['name' => 'Cliente Prueba', 'phone' => '600111222', 'email' => null, 'customer_id' => null],
        );
    }

    protected function bookingPayload(Service $service, ?User $staff, string $date = '2027-03-16', string $time = '10:00', array $extra = []): array
    {
        return $extra + [
            'service_id' => $service->id, 'staff_id' => $staff?->id, 'date' => $date, 'time' => $time,
            'name' => 'Álex García', 'phone' => '600123456', 'idempotency_key' => (string) Str::uuid(),
        ];
    }
}
