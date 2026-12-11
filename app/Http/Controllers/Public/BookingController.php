<?php

namespace App\Http\Controllers\Public;

use App\Exceptions\BookingException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Booking\SlotPickRequest;
use App\Http\Requests\Booking\StoreBookingRequest;
use App\Models\Barbershop;
use App\Models\Booking;
use App\Models\Service;
use App\Services\Booking\Availability;
use App\Services\Booking\BookingService;
use App\Support\CardCookie;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Reservas públicas: elegir servicio/barbero/hora, confirmar, y gestionar la cita con un enlace secreto.
 * El middleware «booking» ya garantiza que la barbería tiene las reservas activas (si no, 404).
 */
class BookingController extends Controller
{
    public function __construct(private readonly Availability $availability, private readonly BookingService $bookings) {}

    public function create(Request $request, Barbershop $barbershop): View
    {
        $pass = CardCookie::passFor($request, $barbershop);
        $services = $barbershop->services()->where('active', true)
            ->with(['staff' => fn ($q) => $q->where('barbershop_id', $barbershop->id)->where('accepts_bookings', true)
                ->whereIn('role', Availability::staffRoles())->orderBy('name')])
            ->orderBy('sort_order')->orderBy('name')->get()
            ->filter(fn (Service $s) => $s->staff->isNotEmpty())->values();

        return view('public.booking.create', [
            'shop' => $barbershop,
            'customer' => $pass?->customer,
            'config' => [
                'slotsUrl' => route('booking.slots', $barbershop, false),
                'monthUrl' => route('booking.month', $barbershop, false),
                'maxDays' => (int) $barbershop->booking_max_days,
                'today' => CarbonImmutable::now($barbershop->bookingTimezone())->format('Y-m-d'),
                'allowStaff' => (bool) $barbershop->booking_allow_choose_staff,
                'mode' => 'new',
                'tz' => $barbershop->bookingTimezone(),
                'old' => $request->old() ? $request->only(['service_id', 'staff_id', 'date', 'time']) : null,
                'services' => $services->map(fn (Service $s) => [
                    'id' => $s->id,
                    'name' => $s->name,
                    'description' => $s->description,
                    'duration' => $s->duration_minutes,
                    'price' => $s->priceLabel(),
                    'staff' => $s->staff->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->values(),
                ])->values(),
            ],
            'idempotencyKey' => old('idempotency_key', (string) Str::uuid()),
        ]);
    }

    /** Horas libres (solo horas, nunca datos de otros clientes). Sin `date` devuelve todos los días con hueco. */
    public function slots(Request $request, Barbershop $barbershop): JsonResponse
    {
        $data = $request->validate([
            'service' => ['required', 'integer', 'min:1'],
            'staff' => ['nullable', 'integer', 'min:1'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $service = $barbershop->services()->where('active', true)->find($data['service']);
        abort_unless($service, 404);
        $staffId = $barbershop->booking_allow_choose_staff ? ($data['staff'] ?? null) : null;

        return $this->slotsResponse($barbershop, $service, $staffId, $data['date'] ?? null);
    }

    /** Calendario del mes con el color de cada día (solo contadores, nunca datos de clientes). */
    public function month(Request $request, Barbershop $barbershop): JsonResponse
    {
        $data = $request->validate([
            'service' => ['required', 'integer', 'min:1'],
            'staff' => ['nullable', 'integer', 'min:1'],
            'month' => ['required', 'regex:/^20\d{2}-(0[1-9]|1[0-2])$/'],
        ]);
        $service = $barbershop->services()->where('active', true)->find($data['service']);
        abort_unless($service, 404);
        $staffId = $barbershop->booking_allow_choose_staff ? ($data['staff'] ?? null) : null;

        return $this->monthResponse($barbershop, $service, $staffId, $data['month']);
    }

    public function rescheduleMonth(Request $request): JsonResponse
    {
        $booking = $this->booking($request);
        $data = $request->validate(['month' => ['required', 'regex:/^20\d{2}-(0[1-9]|1[0-2])$/']]);
        abort_unless($booking->service && $booking->staff_id && $booking->isConfirmed(), 404);

        return $this->monthResponse($booking->barbershop, $booking->service, $booking->staff_id, $data['month'], $booking->id, $booking->duration_minutes);
    }

    public function store(StoreBookingRequest $request, Barbershop $barbershop): RedirectResponse
    {
        $service = $barbershop->services()->findOrFail($request->validated('service_id'));
        $staffId = $barbershop->booking_allow_choose_staff ? $request->validated('staff_id') : null;

        try {
            $booking = $this->bookings->book(
                $barbershop, $service, $staffId ? (int) $staffId : null, $request->startsAtUtc(),
                $request->client(), Booking::SOURCE_ONLINE, $request->validated('idempotency_key'),
            );
        } catch (BookingException $e) {
            return back()->withInput($request->except('website'))->withErrors(['booking' => $e->getMessage()]);
        }

        return redirect()->route('booking.show', $booking->manage_token)->with('status', '¡Cita confirmada! Guarda esta página: desde aquí puedes cambiarla o cancelarla.');
    }

    public function show(Request $request): View
    {
        $booking = $this->booking($request);

        return view('public.booking.show', [
            'booking' => $booking, 'shop' => $booking->barbershop,
            'start' => $booking->localStart(), 'end' => $booking->localEnd(),
            'changeable' => $booking->isChangeableByCustomer(),
        ]);
    }

    public function edit(Request $request): View|RedirectResponse
    {
        $booking = $this->booking($request);
        if (! $booking->isChangeableByCustomer() || ! $booking->service || ! $booking->staff_id) {
            return redirect()->route('booking.show', $booking->manage_token)->withErrors(['booking' => $this->tooLateMessage($booking)]);
        }

        return view('public.booking.edit', [
            'booking' => $booking, 'shop' => $booking->barbershop, 'start' => $booking->localStart(),
            'config' => [
                'slotsUrl' => route('booking.edit.slots', $booking->manage_token, false),
                'monthUrl' => route('booking.edit.month', $booking->manage_token, false),
                'maxDays' => (int) $booking->barbershop->booking_max_days,
                'today' => CarbonImmutable::now($booking->barbershop->bookingTimezone())->format('Y-m-d'),
                'mode' => 'reschedule',
                'tz' => $booking->barbershop->bookingTimezone(),
                'old' => $request->old() ? $request->only(['date', 'time']) : null,
                'services' => [],
            ],
        ]);
    }

    public function rescheduleSlots(Request $request): JsonResponse
    {
        $booking = $this->booking($request);
        $data = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        abort_unless($booking->service && $booking->staff_id && $booking->isConfirmed(), 404);

        return $this->slotsResponse($booking->barbershop, $booking->service, $booking->staff_id, $data['date'] ?? null, $booking->id, $booking->duration_minutes);
    }

    public function update(SlotPickRequest $request): RedirectResponse
    {
        $booking = $this->booking($request);
        if (! $booking->isChangeableByCustomer()) {
            return redirect()->route('booking.show', $booking->manage_token)->withErrors(['booking' => $this->tooLateMessage($booking)]);
        }
        $start = StoreBookingRequest::toUtc($booking->barbershop, $request->validated('date'), $request->validated('time'));
        if ($start->lessThanOrEqualTo(CarbonImmutable::now('UTC'))) {
            return back()->withInput()->withErrors(['booking' => 'Elige una fecha y hora futuras.']);
        }

        try {
            $this->bookings->reschedule($booking, $start);
        } catch (BookingException $e) {
            return back()->withInput()->withErrors(['booking' => $e->getMessage()]);
        }

        return redirect()->route('booking.show', $booking->manage_token)->with('status', 'Cita cambiada. ¡Te esperamos!');
    }

    public function cancel(Request $request): RedirectResponse
    {
        $booking = $this->booking($request);
        if (! $booking->isChangeableByCustomer()) {
            return redirect()->route('booking.show', $booking->manage_token)->withErrors(['booking' => $this->tooLateMessage($booking)]);
        }
        $this->bookings->cancel($booking);

        return redirect()->route('booking.show', $booking->manage_token)->with('status', 'Cita cancelada.');
    }

    private function booking(Request $request): Booking
    {
        return $request->attributes->get('booking') ?? abort(404);
    }

    private function tooLateMessage(Booking $booking): string
    {
        return $booking->isConfirmed()
            ? "Ya no se puede cambiar ni cancelar desde aquí (el límite es {$booking->barbershop->booking_cancel_hours} h antes). Llama a la barbería."
            : 'Esta cita ya no está activa.';
    }

    private function slotsResponse(Barbershop $shop, Service $service, ?int $staffId, ?string $date, ?int $exclude = null, ?int $duration = null): JsonResponse
    {
        $tz = $shop->bookingTimezone();
        $today = CarbonImmutable::now($tz)->startOfDay();
        $from = $date ?? $today->format('Y-m-d');
        $to = $date ?? $today->addDays((int) $shop->booking_max_days)->format('Y-m-d');
        $slots = $this->availability->slots($shop, $service, $staffId, $from, $to, false, $exclude, null, $duration);

        $days = [];
        foreach ($slots as $d => $perStaff) {
            $times = Availability::times($perStaff);
            if ($times) {
                $days[$d] = $times;
            }
        }
        $payload = $date ? ['date' => $date, 'times' => $days[$date] ?? []] : ['days' => (object) $days];

        return response()->json($payload)->header('Cache-Control', 'no-store, private');
    }

    private function monthResponse(Barbershop $shop, Service $service, ?int $staffId, string $month, ?int $exclude = null, ?int $duration = null): JsonResponse
    {
        $tz = $shop->bookingTimezone();
        $first = CarbonImmutable::createFromFormat('Y-m-d', $month.'-01', $tz)->startOfDay();
        $last = $first->endOfMonth()->startOfDay();
        $today = CarbonImmutable::now($tz)->startOfDay();
        $limit = $today->addDays((int) $shop->booking_max_days);

        $capacity = [];
        if ($last->greaterThanOrEqualTo($today) && $first->lessThanOrEqualTo($limit)) {
            $capacity = $this->availability->dayCapacity($shop, $service, $staffId, $first->format('Y-m-d'), $last->format('Y-m-d'), false, $exclude, null, $duration);
        }

        $days = [];
        for ($d = $first; $d->lessThanOrEqualTo($last); $d = $d->addDay()) {
            $key = $d->format('Y-m-d');
            $cap = $capacity[$key] ?? null;
            $days[$key] = $cap
                ? ['status' => Availability::status($cap['free'], $cap['total']), 'free' => $cap['free']]
                : ['status' => 'closed', 'free' => 0];
        }

        return response()->json([
            'month' => $month,
            'min' => $today->format('Y-m'),
            'max' => $limit->format('Y-m'),
            'today' => $today->format('Y-m-d'),
            'days' => $days,
        ])->header('Cache-Control', 'no-store, private');
    }
}
