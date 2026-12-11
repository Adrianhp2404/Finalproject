<?php

namespace App\Mail;

class BookingConfirmedMail extends BookingMail
{
    protected function subjectLine(string $shopName): string
    {
        return "Cita confirmada en {$shopName}";
    }

    protected function copy(): array
    {
        return ['heading' => 'Tu cita está confirmada', 'intro' => "Tienes una cita en {$this->shopName()}. ¡Te esperamos!"];
    }

    protected function withCalendar(): bool
    {
        return true;
    }

    protected function manageHint(): ?string
    {
        return 'Desde el enlace puedes cambiar la hora o cancelar la cita.';
    }
}
