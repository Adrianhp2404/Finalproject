<?php

namespace App\Http\Controllers\Admin\Booking;

use App\Http\Controllers\Controller;
use App\Models\StaffTimeOff;
use App\Models\User;
use App\Services\Booking\Availability;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Equipo para reservas: quién acepta citas, qué servicios hace, horario semanal y ausencias (solo dueño). */
class StaffBookingController extends Controller
{
    public const WEEKDAYS = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];

    public function index(Request $request): View
    {
        $shop = $request->user()->barbershop;
        $this->authorize('update', $shop);

        return view('admin.booking.staff', [
            'shop' => $shop,
            'members' => $shop->users()->whereIn('role', Availability::staffRoles())->where('is_platform_admin', false)
                ->withCount('services')->orderBy('name')->get(),
        ]);
    }

    public function edit(Request $request, User $user): View
    {
        $shop = $request->user()->barbershop;
        $this->member($request, $user);

        $schedule = [];
        foreach (self::WEEKDAYS as $n => $label) {
            $schedule[$n] = [];
        }
        foreach ($user->schedules()->orderBy('start_time')->get() as $r) {
            $schedule[$r->weekday][] = ['start' => $r->start_time, 'end' => $r->end_time];
        }
        $tz = $shop->bookingTimezone();

        return view('admin.booking.staff-edit', [
            'shop' => $shop,
            'member' => $user,
            'services' => $shop->services()->orderBy('sort_order')->orderBy('name')->get(),
            'selected' => $user->services()->pluck('services.id')->all(),
            'schedule' => $schedule,
            'weekdays' => self::WEEKDAYS,
            'timeOff' => $user->timeOff()->where('ends_at', '>', now())->orderBy('starts_at')->get()
                ->map(fn (StaffTimeOff $o) => [
                    'id' => $o->id, 'note' => $o->note,
                    'from' => CarbonImmutable::instance($o->starts_at)->setTimezone($tz)->format('d/m/Y H:i'),
                    'to' => CarbonImmutable::instance($o->ends_at)->setTimezone($tz)->format('d/m/Y H:i'),
                ]),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $shop = $request->user()->barbershop;
        $this->member($request, $user);
        $data = $request->validate([
            'services' => ['nullable', 'array'],
            'services.*' => ['integer', 'min:1'],
        ]);
        // Solo servicios de ESTA barbería.
        $ids = $shop->services()->whereIn('id', $data['services'] ?? [])->pluck('id')->all();

        DB::transaction(function () use ($user, $request, $ids) {
            $user->forceFill(['accepts_bookings' => $request->boolean('accepts_bookings')])->save();
            $user->services()->sync($ids);
        });

        return back()->with('status', 'Datos de reservas guardados.');
    }

    public function updateSchedule(Request $request, User $user): RedirectResponse
    {
        $shop = $request->user()->barbershop;
        $this->member($request, $user);
        $request->validate([
            'schedule' => ['nullable', 'array'],
            'schedule.*' => ['nullable', 'array', 'max:6'],
            'schedule.*.*.start' => ['required', 'date_format:H:i'],
            'schedule.*.*.end' => ['required', 'date_format:H:i'],
        ], [
            'schedule.*.*.*' => 'Cada franja necesita hora de inicio y de fin (formato HH:MM).',
            'schedule.*.max' => 'Máximo 6 franjas por día.',
        ]);

        $rows = [];
        foreach ((array) $request->input('schedule', []) as $weekday => $ranges) {
            if (! array_key_exists((int) $weekday, self::WEEKDAYS)) {
                throw ValidationException::withMessages(['schedule' => 'Día de la semana no válido.']);
            }
            $sorted = array_values((array) $ranges);
            usort($sorted, fn ($a, $b) => strcmp($a['start'], $b['start']));
            $prevEnd = null;
            foreach ($sorted as $r) {
                if ($r['end'] <= $r['start']) {
                    throw ValidationException::withMessages(['schedule' => self::WEEKDAYS[(int) $weekday].': la hora de fin debe ser posterior a la de inicio.']);
                }
                if ($prevEnd !== null && $r['start'] < $prevEnd) {
                    throw ValidationException::withMessages(['schedule' => self::WEEKDAYS[(int) $weekday].': hay franjas que se solapan.']);
                }
                $prevEnd = $r['end'];
                $rows[] = ['barbershop_id' => $shop->id, 'user_id' => $user->id, 'weekday' => (int) $weekday,
                    'start_time' => $r['start'], 'end_time' => $r['end'], 'created_at' => now(), 'updated_at' => now()];
            }
        }

        DB::transaction(function () use ($user, $rows) {
            $user->schedules()->delete();
            $user->schedules()->insert($rows);
        });

        return back()->with('status', 'Horario guardado.');
    }

    public function storeTimeOff(Request $request, User $user): RedirectResponse
    {
        $shop = $request->user()->barbershop;
        $this->member($request, $user);
        $data = $request->validate([
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'ends_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:starts_at'],
            'note' => ['nullable', 'string', 'max:120', 'regex:/^[^<>]*$/'],
        ], [
            'starts_at.*' => 'Indica cuándo empieza la ausencia.',
            'ends_at.after' => 'El fin debe ser posterior al inicio.',
            'ends_at.*' => 'Indica cuándo termina la ausencia.',
        ]);
        $tz = $shop->bookingTimezone();

        $user->timeOff()->create([
            'barbershop_id' => $shop->id,
            'starts_at' => CarbonImmutable::parse($data['starts_at'], $tz)->utc(),
            'ends_at' => CarbonImmutable::parse($data['ends_at'], $tz)->utc(),
            'note' => ($data['note'] ?? '') ?: null,
        ]);

        return back()->with('status', 'Ausencia añadida.');
    }

    public function destroyTimeOff(Request $request, User $user, StaffTimeOff $timeOff): RedirectResponse
    {
        $this->member($request, $user);
        abort_unless($timeOff->user_id === $user->id, 404);
        $timeOff->delete();

        return back()->with('status', 'Ausencia eliminada.');
    }

    /** Solo miembros de esta barbería con rol de dueño o barbero. */
    private function member(Request $request, User $user): void
    {
        $shop = $request->user()->barbershop;
        $this->authorize('update', $shop);
        abort_unless(
            $user->barbershop_id === $shop->id && in_array($user->role, Availability::staffRoles(), true) && ! $user->isPlatformAdmin(),
            404,
        );
    }
}
