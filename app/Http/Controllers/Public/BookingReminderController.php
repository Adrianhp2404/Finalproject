<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Baja de los recordatorios de UNA cita (enlace firmado del pie del correo). */
class BookingReminderController extends Controller
{
    public function show(Request $request): View
    {
        return view('public.booking.unsubscribe', ['booking' => $this->booking($request), 'shop' => $this->booking($request)->barbershop, 'done' => false]);
    }

    public function unsubscribe(Request $request): View
    {
        $booking = $this->booking($request);
        Booking::whereKey($booking->id)->update(['reminder_opt_out' => true]);

        return view('public.booking.unsubscribe', ['booking' => $booking, 'shop' => $booking->barbershop, 'done' => true]);
    }

    private function booking(Request $request): Booking
    {
        return $request->attributes->get('booking') ?? abort(404);
    }
}
