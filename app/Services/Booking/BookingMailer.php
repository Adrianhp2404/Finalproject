<?php

namespace App\Services\Booking;

use App\Mail\BookingCancelledMail;
use App\Mail\BookingChangedMail;
use App\Mail\BookingConfirmedMail;
use App\Mail\BookingMail;
use App\Mail\BookingReminderMail;
use App\Models\Booking;
use App\Services\MailConfigurator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Correos de cita al cliente. Un fallo de correo NUNCA rompe una reserva: todo va en try/catch
 * y el log no lleva datos personales (solo id de cita y tipo).
 */
class BookingMailer
{
    public const CONFIRMED = 'confirmed';

    public const CHANGED = 'changed';

    public const CANCELLED = 'cancelled';

    public const REMINDER = 'reminder';

    private const CLASSES = [
        self::CONFIRMED => BookingConfirmedMail::class,
        self::CHANGED => BookingChangedMail::class,
        self::CANCELLED => BookingCancelledMail::class,
        self::REMINDER => BookingReminderMail::class,
    ];

    /** ¿Hay un correo saliente real? (SMTP del panel, o un mailer distinto de «log» en el .env). */
    public function canSend(): bool
    {
        return app(MailConfigurator::class)->isConfigured() || config('mail.default') !== 'log';
    }

    /** Envía tras responder (en consola/tests, al momento). Nunca lanza. */
    public function send(string $type, Booking $booking): void
    {
        if (blank($booking->customer_email) || ! $this->canSend()) {
            return;
        }
        if ($type !== self::CANCELLED && ! $booking->isConfirmed()) {
            return;
        }
        $run = fn () => $this->deliver($type, $booking);
        app()->runningInConsole() ? $run() : app()->terminating($run);
    }

    /** Envío inmediato. Devuelve false si falla (sin lanzar). */
    public function deliver(string $type, Booking $booking): bool
    {
        try {
            $booking->loadMissing('barbershop', 'staff');
            $class = self::CLASSES[$type];
            /** @var BookingMail $mail */
            $mail = new $class($booking);
            Mail::to($booking->customer_email)->send($mail);

            return true;
        } catch (Throwable $e) {
            Log::warning('No se pudo enviar el correo de cita', ['booking' => $booking->id, 'type' => $type, 'error' => $e::class]);

            return false;
        }
    }
}
