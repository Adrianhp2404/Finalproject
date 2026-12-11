<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

class PasswordChangedNotification extends Notification
{
    public function __construct(public readonly \DateTimeInterface $changedAt) {}

    /** @return array<int, string> */
    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $when = Carbon::instance($this->changedAt)->timezone(config('app.timezone'))->format('d/m/Y H:i');

        return (new MailMessage)
            ->subject('Tu contraseña de BarberPass ha cambiado')
            ->greeting('Hola,')
            ->line("La contraseña de tu cuenta se cambió el {$when}.")
            ->line('Por seguridad, hemos cerrado las sesiones abiertas en otros dispositivos.')
            ->line('Si no has sido tú, contacta con nosotros cuanto antes para recuperar tu cuenta.')
            ->salutation('El equipo de BarberPass');
    }
}
