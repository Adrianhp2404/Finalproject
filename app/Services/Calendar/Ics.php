<?php

namespace App\Services\Calendar;

use App\Models\Barbershop;
use App\Models\Booking;
use Carbon\CarbonImmutable;

/** Generador mínimo de iCalendar (RFC 5545) escrito a mano: sin dependencias. */
class Ics
{
    public const PRODID = '-//BarberPass//Reservas//ES';

    /** Escapa un valor TEXT: \ ; , y saltos de línea. */
    public static function escape(?string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", (string) $text);
        // Fuera caracteres de control (menos el salto de línea).
        $text = preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/', '', $text) ?? '';

        return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\\;', '\\,', '\\n'], $text);
    }

    /** Pliega la línea a 75 octetos como máximo sin partir caracteres UTF-8. */
    public static function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }
        $out = '';
        $cur = '';
        foreach (mb_str_split($line, 1, 'UTF-8') as $char) {
            if (strlen($cur) + strlen($char) > 75) {
                $out .= $cur."\r\n";
                $cur = ' ';
            }
            $cur .= $char;
        }

        return $out.$cur;
    }

    public static function utc(\DateTimeInterface $date): string
    {
        return CarbonImmutable::instance($date)->utc()->format('Ymd\THis\Z');
    }

    /** UID estable por cita. */
    public static function uid(Booking $booking): string
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'barberpass.local';

        return "booking-{$booking->id}@{$host}";
    }

    /**
     * @param  list<string>  $events  salida de event()
     */
    public static function calendar(array $events, ?string $name = null, ?string $timezone = null): string
    {
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:'.self::PRODID, 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH'];
        if ($name) {
            $lines[] = 'X-WR-CALNAME:'.self::escape($name);
        }
        if ($timezone) {
            $lines[] = 'X-WR-TIMEZONE:'.self::escape($timezone);
        }

        $body = implode("\r\n", array_map([self::class, 'fold'], $lines))."\r\n";
        foreach ($events as $event) {
            $body .= $event;
        }

        return $body."END:VCALENDAR\r\n";
    }

    /**
     * Un VEVENT ya plegado y con CRLF.
     *
     * @param  array{summary: string, description?: ?string, location?: ?string, alarm?: bool}  $opts
     */
    public static function event(Booking $booking, array $opts): string
    {
        $cancelled = $booking->status === Booking::STATUS_CANCELLED;
        $stamp = $booking->updated_at ?? CarbonImmutable::now('UTC');

        $lines = [
            'BEGIN:VEVENT',
            'UID:'.self::uid($booking),
            'DTSTAMP:'.self::utc($stamp),
            'LAST-MODIFIED:'.self::utc($stamp),
            'DTSTART:'.self::utc($booking->starts_at),
            'DTEND:'.self::utc($booking->ends_at),
            'SEQUENCE:'.(int) $booking->sequence,
            'STATUS:'.($cancelled ? 'CANCELLED' : 'CONFIRMED'),
            'TRANSP:'.($cancelled ? 'TRANSPARENT' : 'OPAQUE'),
            'SUMMARY:'.self::escape($opts['summary']),
        ];
        if (filled($opts['location'] ?? null)) {
            $lines[] = 'LOCATION:'.self::escape($opts['location']);
        }
        if (filled($opts['description'] ?? null)) {
            $lines[] = 'DESCRIPTION:'.self::escape($opts['description']);
        }
        if (($opts['alarm'] ?? false) && ! $cancelled) {
            array_push($lines, 'BEGIN:VALARM', 'ACTION:DISPLAY', 'DESCRIPTION:'.self::escape($opts['summary']), 'TRIGGER:-PT1H', 'END:VALARM');
        }
        $lines[] = 'END:VEVENT';

        return implode("\r\n", array_map([self::class, 'fold'], $lines))."\r\n";
    }

    /** ICS de una sola cita para el cliente («Añadir a mi calendario»). */
    public static function forCustomer(Booking $booking, Barbershop $shop): string
    {
        $desc = ['Servicio: '.$booking->service_name];
        if ($booking->staff) {
            $desc[] = 'Con: '.$booking->staff->name;
        }
        $desc[] = 'Gestiona tu cita (cambiar o cancelar): '.route('booking.show', $booking->manage_token);

        return self::calendar([self::event($booking, [
            'summary' => $booking->service_name.' · '.$shop->name,
            'description' => implode("\n", $desc),
            'location' => $shop->address,
            'alarm' => true,
        ])], null, $shop->bookingTimezone());
    }
}
