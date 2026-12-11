<?php

namespace App\Mail;

class BookingCancelledMail extends BookingMail
{
    protected function subjectLine(string $shopName): string
    {
        return "Cita cancelada en {$shopName}";
    }

    protected function copy(): array
    {
        return ['heading' => 'Tu cita ha sido cancelada', 'intro' => "Tu cita en {$this->shopName()} está cancelada. Si quieres, puedes reservar otra."];
    }

    protected function manageLabel(): string
    {
        return 'Reservar otra cita';
    }

    protected function data(): array
    {
        return ['manageUrl' => route('booking.create', $this->shop)] + parent::data();
    }
}
