<?php

namespace App\Mail;

class BookingChangedMail extends BookingMail
{
    protected function subjectLine(string $shopName): string
    {
        return "Tu cita en {$shopName} ha cambiado de hora";
    }

    protected function copy(): array
    {
        return ['heading' => 'Tu cita ha cambiado', 'intro' => "Esta es la nueva hora de tu cita en {$this->shopName()}."];
    }

    protected function withCalendar(): bool
    {
        return true;
    }
}
