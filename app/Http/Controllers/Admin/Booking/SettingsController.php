<?php

namespace App\Http\Controllers\Admin\Booking;

use App\Http\Controllers\Controller;
use App\Models\ShopClosure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Ajustes de reservas de la barbería y días de cierre (solo dueño). */
class SettingsController extends Controller
{
    public function edit(Request $request): View
    {
        $shop = $request->user()->barbershop;
        $this->authorize('update', $shop);

        return view('admin.booking.settings', [
            'shop' => $shop,
            'closures' => $shop->closures()->where('ends_on', '>=', now($shop->bookingTimezone())->format('Y-m-d'))->orderBy('starts_on')->get(),
            'timezones' => timezone_identifiers_list(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $shop = $request->user()->barbershop;
        $this->authorize('update', $shop);
        $data = $request->validate([
            'min_notice' => ['required', 'integer', 'min:0', 'max:10080'],
            'max_days' => ['required', 'integer', 'min:1', 'max:365'],
            'slot_interval' => ['required', 'integer', Rule::in([15, 30])],
            'buffer' => ['required', 'integer', 'min:0', 'max:60'],
            'cancel_hours' => ['required', 'integer', 'min:0', 'max:720'],
            'timezone' => ['required', 'string', Rule::in(timezone_identifiers_list())],
            'max_active_per_phone' => ['required', 'integer', 'min:0', 'max:20'],
        ], [
            'slot_interval.in' => 'El intervalo entre huecos debe ser de 15 o 30 minutos.',
            'timezone.in' => 'Zona horaria no válida.',
            '*.integer' => 'Introduce un número entero.',
            '*.min' => 'El valor es demasiado bajo.',
            '*.max' => 'El valor es demasiado alto.',
        ]);

        // booking_enabled NO se toca aquí: solo lo cambia la plataforma.
        $shop->forceFill([
            'booking_min_notice' => $data['min_notice'],
            'booking_max_days' => $data['max_days'],
            'booking_slot_interval' => $data['slot_interval'],
            'booking_buffer' => $data['buffer'],
            'booking_allow_choose_staff' => $request->boolean('allow_choose_staff'),
            'booking_cancel_hours' => $data['cancel_hours'],
            'booking_timezone' => $data['timezone'],
            'booking_max_active_per_phone' => $data['max_active_per_phone'],
        ])->save();

        return back()->with('status', 'Ajustes de reservas guardados.');
    }

    public function storeClosure(Request $request): RedirectResponse
    {
        $shop = $request->user()->barbershop;
        $this->authorize('update', $shop);
        $data = $request->validate([
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'note' => ['nullable', 'string', 'max:120', 'regex:/^[^<>]*$/'],
        ], [
            'starts_on.*' => 'Indica el primer día de cierre.',
            'ends_on.after_or_equal' => 'El último día no puede ser anterior al primero.',
            'ends_on.*' => 'Indica el último día de cierre.',
        ]);
        $shop->closures()->create($data);

        return back()->with('status', 'Cierre añadido: no se podrán reservar citas esos días.');
    }

    public function destroyClosure(Request $request, ShopClosure $closure): RedirectResponse
    {
        $shop = $request->user()->barbershop;
        $this->authorize('update', $shop);
        abort_unless($closure->barbershop_id === $shop->id, 404);
        $closure->delete();

        return back()->with('status', 'Cierre eliminado.');
    }
}
