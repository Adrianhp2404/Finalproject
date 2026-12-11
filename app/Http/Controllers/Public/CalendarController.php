<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\Calendar\Ics;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Descarga .ics de la cita del cliente («Añadir a mi calendario»). */
class CalendarController extends Controller
{
    /** El middleware «booking» ya dejó la cita validada en la request. */
    public function booking(Request $request): Response
    {
        /** @var Booking $booking */
        $booking = $request->attributes->get('booking') ?? abort(404);
        $booking->loadMissing('staff:id,name');

        return response(Ics::forCustomer($booking, $booking->barbershop), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="cita.ics"',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
