<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Services\Booking\BookingMailer;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Recordatorio por correo de las citas de «mañana» (entre dentro de 20 y 28 h). Idempotente:
 * cada cita se reclama con un UPDATE atómico sobre reminder_sent_at antes de enviar, así que
 * se puede lanzar tantas veces y desde tantos sitios (cron, disparador perezoso, endpoint) como se quiera.
 */
class BookingReminders extends Command
{
    protected $signature = 'barberpass:booking-reminders';

    protected $description = 'Envía por correo el recordatorio de las citas de mañana';

    public function handle(BookingMailer $mailer): int
    {
        if (! $mailer->canSend()) {
            $this->info('Correo no configurado: no se envía nada.');

            return self::SUCCESS;
        }

        $now = CarbonImmutable::now('UTC');
        $sent = 0;

        Booking::query()
            ->where('status', Booking::STATUS_CONFIRMED)
            ->whereNotNull('customer_email')->where('customer_email', '!=', '')
            ->whereNull('reminder_sent_at')
            ->where('reminder_opt_out', false)
            ->whereBetween('starts_at', [$now->addHours(20), $now->addHours(28)])
            ->with('barbershop', 'staff')
            ->chunkById(50, function ($bookings) use ($mailer, $now, &$sent) {
                foreach ($bookings as $booking) {
                    if (! $booking->barbershop || $booking->barbershop->isSuspended()) {
                        continue;
                    }
                    $claimed = Booking::whereKey($booking->id)->whereNull('reminder_sent_at')
                        ->update(['reminder_sent_at' => $now]);
                    if ($claimed !== 1) {
                        continue; // otro proceso se adelantó
                    }
                    if ($mailer->deliver(BookingMailer::REMINDER, $booking)) {
                        $sent++;
                    } else {
                        // Fallo de SMTP: se libera para reintentar en la siguiente pasada (mientras siga en la ventana).
                        Booking::whereKey($booking->id)->update(['reminder_sent_at' => null]);
                    }
                }
            });

        $this->info("Recordatorios enviados: {$sent}");

        return self::SUCCESS;
    }
}
