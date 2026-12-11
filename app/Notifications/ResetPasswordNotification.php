<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/** Correo de recuperación de contraseña en español. El enlace es absoluto, https y usa APP_URL. */
class ResetPasswordNotification extends ResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject('Restablece tu contraseña de BarberPass')
            ->greeting('Hola,')
            ->line('Hemos recibido una petición para restablecer la contraseña de tu cuenta.')
            ->action('Restablecer contraseña', $this->resetUrl($notifiable))
            ->line("Este enlace es válido durante {$minutes} minutos y solo se puede usar una vez.")
            ->line('Si no lo pediste, ignora este correo: tu contraseña no cambiará.')
            ->salutation('El equipo de BarberPass');
    }

    protected function resetUrl($notifiable): string
    {
        $path = route('password.reset', ['token' => $this->token, 'email' => $notifiable->getEmailForPasswordReset()], false);
        $url = rtrim((string) config('app.url'), '/').$path;

        return app()->environment('local', 'testing') ? $url : preg_replace('#^http://#', 'https://', $url);
    }
}
