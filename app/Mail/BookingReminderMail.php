<?php

namespace App\Mail;

class BookingReminderMail extends BookingMail
{
    protected function subjectLine(string $shopName): string
    {
        return "Recordatorio: mañana tienes cita en {$shopName}";
    }

    protected function copy(): array
    {
        return ['heading' => 'Mañana tienes cita', 'intro' => "Te recordamos tu cita en {$this->shopName()}."];
    }

    protected function withCalendar(): bool
    {
        return true;
    }

    protected function manageHint(): ?string
    {
        return 'Si no puedes venir, cambia o cancela aquí:';
    }

    protected function manageLabel(): string
    {
        return 'Cambiar o cancelar mi cita';
    }
}
