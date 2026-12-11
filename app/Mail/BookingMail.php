<?php

namespace App\Mail;

use App\Models\Barbershop;
use App\Models\Booking;
use App\Services\Calendar\GoogleCalendarLink;
use App\Services\Calendar\Ics;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\URL;

/**
 * Base de los correos de cita. Una sola plantilla HTML (tablas + estilos en línea) y una de texto plano;
 * cada subclase solo define asunto, titular y qué botones lleva.
 */
abstract class BookingMail extends Mailable
{
    public Barbershop $shop;

    public function __construct(public Booking $booking)
    {
        $this->shop = $booking->barbershop;
    }

    abstract protected function subjectLine(string $shopName): string;

    /** @return array{heading: string, intro: string} */
    abstract protected function copy(): array;

    /** Añadir a Google Calendar + .ics adjunto. */
    protected function withCalendar(): bool
    {
        return false;
    }

    /** Frase de «si no puedes venir…» con enlace de gestión. */
    protected function manageHint(): ?string
    {
        return null;
    }

    protected function manageLabel(): string
    {
        return 'Gestionar mi cita';
    }

    /** Nombre de la barbería sin saltos de línea (cabeceras seguras). */
    public function shopName(): string
    {
        return trim((string) preg_replace('/[\r\n\x00-\x1F\x7F]+/u', ' ', (string) $this->shop->name)) ?: 'tu barbería';
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine($this->shopName()));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.booking', text: 'emails.booking-text', with: $this->data());
    }

    public function attachments(): array
    {
        if (! $this->withCalendar()) {
            return [];
        }
        $booking = $this->booking;
        $shop = $this->shop;

        return [
            Attachment::fromData(fn () => Ics::forCustomer($booking, $shop), 'cita.ics')
                ->withMime('text/calendar; method=PUBLISH; charset=UTF-8'),
        ];
    }

    /** @return array<string, mixed> */
    protected function data(): array
    {
        $b = $this->booking;
        $start = $b->localStart($this->shop)->locale('es');
        $copy = $this->copy();
        $bg = self::hex($this->shop->bg_color, '#1F1A17');
        $accent = self::hex($this->shop->accent_color, '#C8A165');
        $manageUrl = route('booking.show', $b->manage_token);

        return [
            'shop' => $this->shop,
            'shopName' => $this->shopName(),
            'logoUrl' => $this->shop->logo_path ? route('brand.logo', $this->shop) : null,
            'heading' => $copy['heading'],
            'intro' => $copy['intro'],
            'when' => $start->isoFormat('dddd, D [de] MMMM').' · '.$start->format('H:i'),
            'service' => $b->service_name,
            'staffName' => $b->staff?->name,
            'duration' => $b->duration_minutes.' min',
            'price' => $b->price_cents !== null ? number_format($b->price_cents / 100, 2, ',', '.').' €' : null,
            'address' => filled($this->shop->address) ? $this->shop->address : null,
            'headerBg' => $bg,
            'headerFg' => self::contrast($bg),
            'accent' => $accent,
            'accentFg' => self::contrast($accent),
            'googleUrl' => $this->withCalendar() && GoogleCalendarLink::applies($b) ? GoogleCalendarLink::forBooking($b, $this->shop) : null,
            'manageUrl' => $manageUrl,
            'manageLabel' => $this->manageLabel(),
            'manageHint' => $this->manageHint(),
            'hasIcs' => $this->withCalendar(),
            'unsubscribeUrl' => $this instanceof BookingCancelledMail ? null
                : URL::signedRoute('booking.unsubscribe', ['bookingToken' => $b->manage_token]),
        ];
    }

    private static function hex(?string $value, string $default): string
    {
        return $value && preg_match('/^#[0-9A-Fa-f]{6}$/', $value) ? $value : $default;
    }

    /** Texto negro o blanco según la luminosidad del fondo. */
    private static function contrast(string $hex): string
    {
        [$r, $g, $b] = [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];

        return (0.299 * $r + 0.587 * $g + 0.114 * $b) > 150 ? '#1A1A1A' : '#FFFFFF';
    }
}
