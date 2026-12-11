<?php

namespace App\Services\Calendar;

use App\Models\Barbershop;
use App\Models\Booking;
use Carbon\CarbonImmutable;

/** Enlaces «Añadir a Google Calendar» (funcionan desde Android, donde el .ics no se importa). */
class GoogleCalendarLink
{
    private const BASE = 'https://calendar.google.com/calendar/render';

    /** Solo citas confirmadas que aún no han empezado. */
    public static function applies(Booking $booking): bool
    {
        return $booking->isConfirmed() && $booking->starts_at->isFuture();
    }

    /** Evento de una cita para el cliente (incluye el enlace de gestión). */
    public static function forBooking(Booking $booking, ?Barbershop $shop = null): string
    {
        $shop ??= $booking->barbershop;
        $details = ['Servicio: '.$booking->service_name];
        if ($booking->staff) {
            $details[] = 'Con: '.$booking->staff->name;
        }
        $details[] = 'Gestiona tu cita (cambiar o cancelar): '.route('booking.show', $booking->manage_token);

        return self::template($booking, $shop, $booking->service_name.' · '.$shop->name, implode("\n", $details));
    }

    /** Suscripción a un feed ICS por URL (https). */
    public static function forFeed(string $feedUrl): string
    {
        return self::BASE.'?'.http_build_query(['cid' => $feedUrl], '', '&', PHP_QUERY_RFC3986);
    }

    private static function template(Booking $booking, Barbershop $shop, string $text, string $details): string
    {
        $fmt = fn ($d) => CarbonImmutable::instance($d)->utc()->format('Ymd\THis\Z');
        $params = [
            'action' => 'TEMPLATE',
            'text' => $text,
            'dates' => $fmt($booking->starts_at).'/'.$fmt($booking->ends_at),
            'details' => $details,
        ];
        if (filled($shop->address)) {
            $params['location'] = $shop->address;
        }
        $params['ctz'] = $shop->bookingTimezone();

        // RFC3986 (%20) y sin escapar «/» de dates: Google lo exige literal.
        return self::BASE.'?'.str_replace('%2F', '/', http_build_query($params, '', '&', PHP_QUERY_RFC3986));
    }
}
