<?php

namespace App\Services\Booking;

use App\Models\Barbershop;
use App\Models\Booking;
use App\Models\Service;
use App\Models\ShopClosure;
use App\Models\StaffSchedule;
use App\Models\StaffTimeOff;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Support\Collection;

/**
 * Cálculo de huecos libres.
 *
 * Todo se calcula con instantes en UTC; las horas «locales» (horarios, cierres) se construyen con
 * CarbonImmutable en la zona de la barbería y se convierten a UTC, de modo que los días de cambio
 * de hora (marzo/octubre) salen bien. Los pasos entre huecos son minutos reales transcurridos.
 *
 * Estructura devuelta por slots(): [ 'Y-m-d' (local) => [ staffId => [ 'H:i' (local) => CarbonImmutable (UTC) ] ] ]
 */
class Availability
{
    /** @return list<int> */
    public static function staffRoles(): array
    {
        return [User::ROLE_OWNER, User::ROLE_BARBER];
    }

    /**
     * @param  string  $from  Fecha local inicial (Y-m-d)
     * @param  string  $to  Fecha local final incluida (Y-m-d)
     * @param  bool  $panel  true = el personal reserva desde el panel: sin antelación mínima ni máximo de días
     * @return array<string, array<int, array<string, CarbonImmutable>>>
     */
    public function slots(
        Barbershop $shop,
        Service $service,
        ?int $staffId,
        string $from,
        string $to,
        bool $panel = false,
        ?int $excludeBookingId = null,
        ?CarbonImmutable $now = null,
        ?int $duration = null,
        bool $ignoreBookings = false,
    ): array {
        if ($service->barbershop_id !== $shop->id) {
            return [];
        }
        $tz = new DateTimeZone($shop->bookingTimezone());
        $now ??= CarbonImmutable::now('UTC');
        $duration ??= $service->duration_minutes;
        $interval = max(5, (int) $shop->booking_slot_interval);
        $buffer = max(0, (int) $shop->booking_buffer);

        $today = $now->setTimezone($tz)->startOfDay();
        $first = CarbonImmutable::createFromFormat('Y-m-d', $from, $tz)->startOfDay();
        $last = CarbonImmutable::createFromFormat('Y-m-d', $to, $tz)->startOfDay();
        if ($first->lessThan($today)) {
            $first = $today;
        }
        if (! $panel) {
            $limit = $today->addDays((int) $shop->booking_max_days);
            if ($last->greaterThan($limit)) {
                $last = $limit;
            }
        }
        if ($first->greaterThan($last)) {
            return [];
        }

        $staff = $this->staff($shop, $service, $staffId);
        if ($staff->isEmpty()) {
            return [];
        }
        $ids = $staff->pluck('id')->all();

        $rangeStart = $first->utc();
        $rangeEnd = $last->addDay()->utc();
        $schedules = StaffSchedule::whereIn('user_id', $ids)->get()->groupBy(fn ($s) => $s->user_id.'-'.$s->weekday);
        $bookings = $ignoreBookings ? collect() : Booking::whereIn('staff_id', $ids)
            ->where('status', '!=', Booking::STATUS_CANCELLED)
            ->when($excludeBookingId, fn ($q, $id) => $q->where('id', '!=', $id))
            ->where('starts_at', '<', $rangeEnd->addMinutes($buffer))
            ->where('ends_at', '>', $rangeStart->subMinutes($buffer))
            ->get(['staff_id', 'starts_at', 'ends_at'])->groupBy('staff_id');
        $timeOff = StaffTimeOff::whereIn('user_id', $ids)
            ->where('starts_at', '<', $rangeEnd)->where('ends_at', '>', $rangeStart)
            ->get()->groupBy('user_id');
        $closures = ShopClosure::where('barbershop_id', $shop->id)
            ->where('starts_on', '<=', $last->format('Y-m-d'))->where('ends_on', '>=', $first->format('Y-m-d'))
            ->get();

        $minStart = $panel ? $now : $now->addMinutes((int) $shop->booking_min_notice);
        $out = [];

        for ($day = $first; $day->lessThanOrEqualTo($last); $day = $day->addDay()) {
            $date = $day->format('Y-m-d');
            if ($closures->contains(fn ($c) => $c->starts_on->format('Y-m-d') <= $date && $c->ends_on->format('Y-m-d') >= $date)) {
                continue;
            }
            foreach ($staff as $member) {
                $ranges = $schedules->get($member->id.'-'.$day->dayOfWeekIso, collect());
                $busy = $bookings->get($member->id, collect());
                $off = $timeOff->get($member->id, collect());

                foreach ($ranges as $range) {
                    $rs = $this->local($date, $range->start_time, $tz);
                    $re = $this->local($date, $range->end_time, $tz);
                    if (! $rs || ! $re) {
                        continue; // hora inexistente por cambio de hora
                    }
                    $rs = $rs->utc();
                    $re = $re->utc();

                    for ($s = $rs; $s->addMinutes($duration)->lessThanOrEqualTo($re); $s = $s->addMinutes($interval)) {
                        $e = $s->addMinutes($duration);
                        if ($s->lessThan($minStart)) {
                            continue;
                        }
                        if ($busy->contains(fn ($b) => $s->lessThan($b->ends_at->copy()->addMinutes($buffer)) && $e->addMinutes($buffer)->greaterThan($b->starts_at))) {
                            continue;
                        }
                        if ($off->contains(fn ($o) => $s->lessThan($o->ends_at) && $e->greaterThan($o->starts_at))) {
                            continue;
                        }
                        $out[$date][$member->id][$s->setTimezone($tz)->format('H:i')] = $s;
                    }
                }
                if (isset($out[$date][$member->id])) {
                    ksort($out[$date][$member->id]);
                }
            }
        }

        return $out;
    }

    /**
     * Capacidad por día: huecos posibles (según horario, ausencias y cierres, ignorando las citas; las horas ya
     * pasadas de hoy no cuentan) y huecos libres reales. Solo devuelve los días con horario (total > 0).
     * Se suman los huecos de cada barbero. Sin datos de clientes: solo contadores.
     *
     * @return array<string, array{total: int, free: int}>
     */
    public function dayCapacity(
        Barbershop $shop,
        Service $service,
        ?int $staffId,
        string $from,
        string $to,
        bool $panel = false,
        ?int $excludeBookingId = null,
        ?CarbonImmutable $now = null,
        ?int $duration = null,
    ): array {
        $now ??= CarbonImmutable::now('UTC');
        if (! $panel) {
            $tz = new DateTimeZone($shop->bookingTimezone());
            $limit = $now->setTimezone($tz)->startOfDay()->addDays((int) $shop->booking_max_days)->format('Y-m-d');
            if ($to > $limit) {
                $to = $limit;
            }
        }
        $total = $this->slots($shop, $service, $staffId, $from, $to, true, null, $now, $duration, true);
        $free = $this->slots($shop, $service, $staffId, $from, $to, $panel, $excludeBookingId, $now, $duration);

        $count = fn (array $perStaff): int => array_sum(array_map('count', $perStaff));
        $out = [];
        foreach ($total as $date => $perStaff) {
            $t = $count($perStaff);
            if ($t > 0) {
                $out[$date] = ['total' => $t, 'free' => min($t, $count($free[$date] ?? []))];
            }
        }

        return $out;
    }

    /**
     * Rejilla de un día para la agenda del personal: por barbero, una fila por hueco del horario (paso = intervalo de la barbería).
     * Tipos de fila: free · booking (aparece una vez, en su primer hueco) · busy (hueco cubierto por una cita ya mostrada) · off (ausencia).
     * Las citas fuera de horario o que solapan se añaden aparte. Las canceladas no ocupan huecos.
     *
     * @param  list<int>  $staffIds
     * @param  Collection<int, Booking>  $bookings  citas del día (cualquier estado) de esos barberos
     * @return array<int, array{closed: bool, rows: list<array<string, mixed>>}>
     */
    public function dayGrid(Barbershop $shop, array $staffIds, string $date, Collection $bookings, ?CarbonImmutable $now = null): array
    {
        $tz = new DateTimeZone($shop->bookingTimezone());
        $now ??= CarbonImmutable::now('UTC');
        $interval = max(5, (int) $shop->booking_slot_interval);
        $day = CarbonImmutable::createFromFormat('Y-m-d', $date, $tz)->startOfDay();
        $dayStart = $day->utc();
        $dayEnd = $day->addDay()->utc();

        $shopClosed = ShopClosure::where('barbershop_id', $shop->id)
            ->where('starts_on', '<=', $date)->where('ends_on', '>=', $date)->exists();
        $schedules = StaffSchedule::whereIn('user_id', $staffIds)->where('weekday', $day->dayOfWeekIso)->orderBy('start_time')->get()->groupBy('user_id');
        $timeOff = StaffTimeOff::whereIn('user_id', $staffIds)->where('starts_at', '<', $dayEnd)->where('ends_at', '>', $dayStart)->get()->groupBy('user_id');

        $out = [];
        foreach ($staffIds as $id) {
            $active = $bookings->where('staff_id', $id)->where('status', '!=', Booking::STATUS_CANCELLED)->sortBy('starts_at')->values();
            $off = $timeOff->get($id, collect());
            $ranges = $shopClosed ? collect() : $schedules->get($id, collect());
            $rows = [];
            $shown = [];

            foreach ($ranges as $range) {
                $rs = $this->local($date, $range->start_time, $tz);
                $re = $this->local($date, $range->end_time, $tz);
                if (! $rs || ! $re) {
                    continue;
                }
                for ($s = $rs->utc(); $s->lessThan($re->utc()); $s = $s->addMinutes($interval)) {
                    $e = $s->addMinutes($interval);
                    $row = ['time' => $s->setTimezone($tz)->format('H:i'), 'at' => $s, 'past' => $s->lessThan($now), 'booking' => null, 'note' => null];
                    $b = $active->first(fn ($b) => $b->starts_at->lt($e) && $b->ends_at->gt($s));
                    if ($b) {
                        $row['type'] = in_array($b->id, $shown, true) ? 'busy' : 'booking';
                        $row['booking'] = $b;
                        $shown[] = $b->id;
                    } elseif ($o = $off->first(fn ($o) => $o->starts_at->lt($e) && $o->ends_at->gt($s))) {
                        $row['type'] = 'off';
                        $row['note'] = $o->note;
                    } else {
                        $row['type'] = 'free';
                    }
                    $rows[] = $row;
                }
            }

            foreach ($active as $b) {
                if (! in_array($b->id, $shown, true)) {
                    $at = CarbonImmutable::instance($b->starts_at);
                    $rows[] = ['time' => $at->setTimezone($tz)->format('H:i'), 'at' => $at, 'past' => $at->lessThan($now), 'type' => 'booking', 'booking' => $b, 'note' => null];
                }
            }
            usort($rows, fn ($a, $b) => $a['at']->getTimestamp() <=> $b['at']->getTimestamp());

            $out[$id] = ['closed' => $shopClosed || $ranges->isEmpty(), 'rows' => $rows];
        }

        return $out;
    }

    /** green (>50 % y más de 3 libres) · yellow · red (0 libres). */
    public static function status(int $free, int $total): string
    {
        if ($free <= 0) {
            return 'red';
        }

        return ($total > 0 && $free / $total > 0.5 && $free > 3) ? 'green' : 'yellow';
    }

    /**
     * Horas locales (únicas y ordenadas) con al menos un barbero libre.
     *
     * @param  array<int, array<string, CarbonImmutable>>  $day
     * @return list<string>
     */
    public static function times(array $day): array
    {
        $times = [];
        foreach ($day as $staffSlots) {
            foreach (array_keys($staffSlots) as $t) {
                $times[$t] = true;
            }
        }
        ksort($times);

        return array_map('strval', array_keys($times));
    }

    /** ¿Puede ese miembro atender el servicio empezando exactamente en $startUtc? */
    public function isAvailable(Barbershop $shop, Service $service, User $member, CarbonImmutable $startUtc, bool $panel = false, ?int $excludeBookingId = null, ?int $duration = null): bool
    {
        $local = $startUtc->setTimezone(new DateTimeZone($shop->bookingTimezone()));
        $date = $local->format('Y-m-d');
        $slots = $this->slots($shop, $service, $member->id, $date, $date, $panel, $excludeBookingId, null, $duration);
        $slot = $slots[$date][$member->id][$local->format('H:i')] ?? null;

        return $slot !== null && $slot->equalTo($startUtc);
    }

    /**
     * Barberos libres a esa hora, ordenados para «cualquiera»: el que menos citas tenga ese día; empate por id.
     *
     * @return list<int>
     */
    public function staffAt(Barbershop $shop, Service $service, CarbonImmutable $startUtc, bool $panel = false): array
    {
        $tz = new DateTimeZone($shop->bookingTimezone());
        $local = $startUtc->setTimezone($tz);
        $date = $local->format('Y-m-d');
        $slots = $this->slots($shop, $service, null, $date, $date, $panel)[$date] ?? [];

        $free = [];
        foreach ($slots as $id => $times) {
            if (isset($times[$local->format('H:i')]) && $times[$local->format('H:i')]->equalTo($startUtc)) {
                $free[] = $id;
            }
        }
        if (count($free) < 2) {
            return $free;
        }

        $dayStart = $local->startOfDay()->utc();
        $load = Booking::whereIn('staff_id', $free)->where('status', '!=', Booking::STATUS_CANCELLED)
            ->where('starts_at', '>=', $dayStart)->where('starts_at', '<', $local->startOfDay()->addDay()->utc())
            ->selectRaw('staff_id, count(*) as n')->groupBy('staff_id')->pluck('n', 'staff_id');
        usort($free, fn ($a, $b) => [(int) ($load[$a] ?? 0), $a] <=> [(int) ($load[$b] ?? 0), $b]);

        return $free;
    }

    /** ¿Solapa con otra cita no cancelada del barbero (incluyendo el margen entre citas)? */
    public function overlaps(int $staffId, CarbonImmutable $startUtc, CarbonImmutable $endUtc, int $buffer, ?int $excludeBookingId = null): bool
    {
        return Booking::where('staff_id', $staffId)
            ->where('status', '!=', Booking::STATUS_CANCELLED)
            ->when($excludeBookingId, fn ($q, $id) => $q->where('id', '!=', $id))
            ->where('starts_at', '<', $endUtc->addMinutes($buffer))
            ->where('ends_at', '>', $startUtc->subMinutes($buffer))
            ->exists();
    }

    /** Miembros que pueden atender: de la barbería, rol dueño/barbero, aceptan citas y realizan el servicio. */
    private function staff(Barbershop $shop, Service $service, ?int $staffId): Collection
    {
        return User::query()
            ->where('barbershop_id', $shop->id)
            ->whereIn('role', self::staffRoles())
            ->where('accepts_bookings', true)
            ->whereHas('services', fn ($q) => $q->where('services.id', $service->id))
            ->when($staffId, fn ($q, $id) => $q->whereKey($id))
            ->orderBy('id')
            ->get(['id']);
    }

    /** Hora local «HH:MM» de una fecha; null si no existe ese día (salto de hora de primavera). */
    private function local(string $date, string $time, DateTimeZone $tz): ?CarbonImmutable
    {
        $dt = CarbonImmutable::parse("{$date} {$time}", $tz);

        return $dt->format('H:i') === $time ? $dt : null;
    }
}
