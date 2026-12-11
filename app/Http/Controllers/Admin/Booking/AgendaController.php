<?php

namespace App\Http\Controllers\Admin\Booking;

use App\Exceptions\BookingException;
use App\Exceptions\StampException;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Transaction;
use App\Rules\PersonName;
use App\Services\Booking\Availability;
use App\Services\Booking\BookingService;
use App\Services\Stamps\StampService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Agenda del personal. El dueño ve y gestiona toda la barbería; cada barbero, solo sus citas.
 */
class AgendaController extends Controller
{
    public function __construct(private readonly BookingService $bookings, private readonly Availability $availability) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $shop = $user->barbershop;
        $tz = $shop->bookingTimezone();

        // El parámetro antiguo ?vista= se ignora: la página siempre es calendario del mes + día elegido.
        $today = CarbonImmutable::now($tz)->startOfDay();
        $date = $this->validDate($request->query('fecha')) ?? $today->format('Y-m-d');
        $day = CarbonImmutable::createFromFormat('Y-m-d', $date, $tz)->startOfDay();

        $staffFilter = $user->isOwner() ? $request->integer('barbero') ?: null : $user->id;

        $members = $shop->users()->whereIn('role', Availability::staffRoles())->where('is_platform_admin', false)
            ->when(! $user->isOwner(), fn ($q) => $q->whereKey($user->id))
            ->orderBy('name')->get();

        $cells = $this->monthCells($shop, $tz, $day, $members, $staffFilter, $today, $monthTotal);

        // Una sola consulta para el día elegido (todas las citas, incluidas las canceladas).
        $bookings = Booking::where('barbershop_id', $shop->id)
            ->when($staffFilter, fn ($q, $id) => $q->where('staff_id', $id))
            ->where('starts_at', '>=', $day->utc())->where('starts_at', '<', $day->addDay()->utc())
            ->with(['staff:id,name', 'customer.pass'])
            ->orderBy('starts_at')->get();

        $stamped = Transaction::whereIn('idempotency_key', $bookings->map(fn ($b) => 'booking:'.$b->id))->pluck('idempotency_key')->all();
        $byStaff = $bookings->groupBy('staff_id');

        $visible = $members->when($staffFilter, fn ($c) => $c->where('id', $staffFilter))
            ->filter(fn ($m) => $m->accepts_bookings || $byStaff->has($m->id))->values();
        $grid = $this->availability->dayGrid($shop, $visible->pluck('id')->all(), $date, $bookings);

        $hora = $request->query('hora');
        $hora = is_string($hora) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hora) ? $hora : null;
        $con = $user->isOwner() ? ($request->integer('con') ?: null) : $user->id;

        return view('admin.booking.agenda', [
            'shop' => $shop,
            'tz' => $tz,
            'day' => $day,
            'today' => $today->format('Y-m-d'),
            'prev' => $day->startOfMonth()->subMonth()->format('Y-m-d'),
            'next' => $day->startOfMonth()->addMonth()->format('Y-m-d'),
            'cells' => $cells,
            'monthTotal' => $monthTotal,
            'members' => $members,
            'visible' => $visible,
            'staffFilter' => $staffFilter,
            'grid' => $grid,
            'byStaff' => $byStaff,
            'stamped' => $stamped,
            'prefill' => $hora ? ['date' => $date, 'time' => $hora, 'staff_id' => $con ? (string) $con : ''] : [],
            'services' => $shop->services()->where('active', true)->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'duration_minutes']),
            'bookableMembers' => $members->where('accepts_bookings', true)->values(),
            'canForce' => $user->isOwner(),
        ]);
    }

    /** Celdas del calendario del mes: nº de citas (confirmadas + realizadas) y ocupación por día, con una sola consulta de citas. */
    private function monthCells($shop, string $tz, CarbonImmutable $day, $members, ?int $staffFilter, CarbonImmutable $today, ?int &$monthTotal): array
    {
        $first = $day->startOfMonth();
        $last = $first->endOfMonth()->startOfDay();

        $counts = Booking::where('barbershop_id', $shop->id)
            ->when($staffFilter, fn ($q, $id) => $q->where('staff_id', $id))
            ->whereIn('status', [Booking::STATUS_CONFIRMED, Booking::STATUS_COMPLETED])
            ->where('starts_at', '>=', $first->utc())->where('starts_at', '<', $last->addDay()->utc())
            ->get(['id', 'starts_at'])
            ->countBy(fn ($b) => $b->starts_at->copy()->setTimezone($tz)->format('Y-m-d'));
        $monthTotal = (int) $counts->sum();

        // Capacidad: por barbero que acepta citas, con su servicio más corto (sin antelación mínima).
        $capacity = [];
        $visible = $members->when($staffFilter, fn ($c) => $c->where('id', $staffFilter))->where('accepts_bookings', true);
        $visible->load(['services' => fn ($q) => $q->where('services.active', true)->orderBy('duration_minutes')]);
        foreach ($visible as $m) {
            $service = $m->services->first();
            if (! $service) {
                continue;
            }
            $caps = $this->availability->dayCapacity($shop, $service, $m->id, $first->format('Y-m-d'), $last->format('Y-m-d'), true);
            foreach ($caps as $date => $c) {
                $capacity[$date]['total'] = ($capacity[$date]['total'] ?? 0) + $c['total'];
                $capacity[$date]['free'] = ($capacity[$date]['free'] ?? 0) + $c['free'];
            }
        }

        $cells = array_fill(0, $first->dayOfWeekIso - 1, null);
        for ($d = $first; $d->lessThanOrEqualTo($last); $d = $d->addDay()) {
            $key = $d->format('Y-m-d');
            $cap = $capacity[$key] ?? null;
            $status = $d->lessThan($today) ? 'past' : ($cap ? Availability::status($cap['free'], $cap['total']) : 'closed');
            $cells[] = [
                'date' => $key, 'day' => $d->day, 'count' => (int) ($counts[$key] ?? 0), 'status' => $status,
                'free' => $cap['free'] ?? 0, 'today' => $d->equalTo($today), 'selected' => $d->equalTo($day),
            ];
        }

        return $cells;
    }

    /** Horas libres para el formulario de cita manual (sin antelación mínima). */
    public function slots(Request $request): JsonResponse
    {
        $user = $request->user();
        $shop = $user->barbershop;
        $data = $request->validate([
            'service' => ['required', 'integer', 'min:1'],
            'staff' => ['nullable', 'integer', 'min:1'],
            'date' => ['required', 'date_format:Y-m-d'],
        ]);
        $service = $shop->services()->find($data['service']);
        abort_unless($service, 404);
        $staffId = $user->isOwner() ? ($data['staff'] ?? null) : $user->id;
        $slots = $this->availability->slots($shop, $service, $staffId ? (int) $staffId : null, $data['date'], $data['date'], true);

        return response()->json(['times' => Availability::times($slots[$data['date']] ?? [])])->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $shop = $user->barbershop;
        $request->merge(['phone' => trim((string) $request->input('phone'))]);
        $data = $request->validate([
            'service_id' => ['required', 'integer', Rule::exists('services', 'id')->where('barbershop_id', $shop->id)],
            'staff_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('barbershop_id', $shop->id)->whereIn('role', Availability::staffRoles())],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'name' => ['required', 'string', 'max:60', new PersonName],
            'phone' => ['nullable', 'string', 'regex:/^[6789][0-9]{8}$/'],
            'notes' => ['nullable', 'string', 'max:500', 'regex:/^[^<>]*$/'],
        ], [
            'name.required' => 'Escribe el nombre del cliente.',
            'phone.regex' => 'El teléfono deben ser 9 números seguidos, sin +34 ni espacios.',
            'service_id.*' => 'Elige un servicio.',
            'staff_id.exists' => 'Ese barbero no existe.',
        ]);

        // Un barbero solo puede crear citas en su propia agenda.
        $staffId = $user->isOwner() ? ($data['staff_id'] ?? null) : $user->id;
        $service = $shop->services()->findOrFail($data['service_id']);
        $start = CarbonImmutable::parse("{$data['date']} {$data['time']}", $shop->bookingTimezone())->utc();
        $customer = ($data['phone'] ?? '') !== '' ? Customer::where('barbershop_id', $shop->id)->where('phone', $data['phone'])->first() : null;

        try {
            $this->bookings->book(
                $shop, $service, $staffId ? (int) $staffId : null, $start,
                ['name' => $data['name'], 'phone' => ($data['phone'] ?? '') ?: null, 'email' => null, 'customer_id' => $customer?->id],
                Booking::SOURCE_PANEL, null, $user->isOwner() && $request->boolean('force'), ($data['notes'] ?? '') ?: null,
            );
        } catch (BookingException $e) {
            return back()->withInput()->withErrors(['booking' => $e->getMessage()]);
        }

        return redirect()->route('admin.agenda.index', ['fecha' => $data['date']])->with('status', 'Cita creada.');
    }

    public function cancel(Request $request, Booking $booking): RedirectResponse
    {
        $this->authorizeBooking($request, $booking);
        try {
            $this->bookings->cancel($booking);
        } catch (BookingException $e) {
            return back()->withErrors(['booking' => $e->getMessage()]);
        }

        return back()->with('status', 'Cita cancelada.');
    }

    public function complete(Request $request, Booking $booking): RedirectResponse
    {
        return $this->finish($request, $booking, Booking::STATUS_COMPLETED, 'Cita marcada como realizada.');
    }

    public function noShow(Request $request, Booking $booking): RedirectResponse
    {
        return $this->finish($request, $booking, Booking::STATUS_NO_SHOW, 'Cita marcada como «no vino».');
    }

    public function move(Request $request, Booking $booking): RedirectResponse
    {
        $this->authorizeBooking($request, $booking);
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
        ], ['date.*' => 'Elige un día.', 'time.*' => 'Elige una hora.']);
        $shop = $request->user()->barbershop;
        $start = CarbonImmutable::parse("{$data['date']} {$data['time']}", $shop->bookingTimezone())->utc();

        try {
            $this->bookings->reschedule($booking, $start, true, $request->user()->isOwner() && $request->boolean('force'));
        } catch (BookingException $e) {
            return back()->withErrors(['booking' => $e->getMessage()]);
        }

        return redirect()->route('admin.agenda.index', ['fecha' => $data['date']])->with('status', 'Cita movida.');
    }

    /** «Sellar tarjeta» tras una cita realizada: idempotente por cita. */
    public function stamp(Request $request, Booking $booking, StampService $stamps): RedirectResponse
    {
        $this->authorizeBooking($request, $booking);
        $pass = $booking->customer?->pass;
        if ($booking->status !== Booking::STATUS_COMPLETED || ! $pass) {
            return back()->withErrors(['stamp' => 'Solo se puede sellar la tarjeta de una cita realizada de un cliente con tarjeta.']);
        }
        $pass->load('barbershop');

        try {
            $result = $stamps->stamp($pass, $request->user(), 'manual', 'booking:'.$booking->id, 'Cita '.$booking->service_name);
        } catch (StampException $e) {
            return back()->withErrors(['stamp' => $e->getMessage()]);
        }

        return back()->with('status', $result->replayed ? 'Esta cita ya tenía su sello.' : 'Sello añadido a la tarjeta.');
    }

    private function finish(Request $request, Booking $booking, string $status, string $ok): RedirectResponse
    {
        $this->authorizeBooking($request, $booking);
        try {
            $this->bookings->finish($booking, $status);
        } catch (BookingException $e) {
            return back()->withErrors(['booking' => $e->getMessage()]);
        }

        return back()->with('status', $ok);
    }

    /** Otra barbería: 404. Misma barbería pero cita de otro barbero (y no eres dueño): 403. */
    private function authorizeBooking(Request $request, Booking $booking): void
    {
        abort_unless($request->user()->worksAt($booking->barbershop_id), 404);
        $this->authorize('manage', $booking);
    }

    private function validDate(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        $d = \DateTimeImmutable::createFromFormat('Y-m-d', $value);

        return $d && $d->format('Y-m-d') === $value ? $value : null;
    }
}
