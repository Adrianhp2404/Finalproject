<?php

namespace App\Http\Middleware;

use App\Models\Barbershop;
use App\Models\Booking;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Las reservas solo existen si la plataforma las ha activado para la barbería:
 * si no, TODAS las rutas (públicas y del panel) responden 404 como si no existieran.
 * En las rutas con enlace de cita ({bookingToken}) deja la cita en $request->attributes['booking'].
 */
class EnsureBookingEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $shop = null;

        if ($token = $route?->parameter('bookingToken')) {
            $booking = Booking::with('barbershop')->where('manage_token', (string) $token)->first();
            abort_unless($booking && hash_equals($booking->manage_token, (string) $token), 404);
            $request->attributes->set('booking', $booking);
            $shop = $booking->barbershop;
        } elseif ($param = $route?->parameter('barbershop')) {
            // Puede llegar ya resuelto o, según el orden de middleware, como slug.
            $shop = $param instanceof Barbershop ? $param : Barbershop::where('slug', (string) $param)->first();
        } else {
            $shop = $request->user()?->barbershop;
        }

        abort_unless($shop && $shop->bookingEnabled() && ! $shop->isSuspended(), 404);

        return $next($request);
    }
}
