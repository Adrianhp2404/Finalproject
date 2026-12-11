<?php

namespace App\Services;

use App\Models\WalletSettings;
use Throwable;

/**
 * Aplica en tiempo de ejecución el SMTP guardado en el panel de empresa.
 * Nunca debe romper la web: si falta la tabla o no se puede descifrar, se deja la configuración del .env.
 */
class MailConfigurator
{
    public function apply(): bool
    {
        try {
            $s = WalletSettings::query()->find(1);
            if (! $s || ! $s->hasMail()) {
                return false;
            }

            config([
                'mail.default' => 'smtp',
                'mail.mailers.smtp.transport' => 'smtp',
                'mail.mailers.smtp.url' => null,
                'mail.mailers.smtp.host' => $s->mail_host,
                'mail.mailers.smtp.port' => (int) $s->mail_port,
                'mail.mailers.smtp.username' => $s->mail_username,
                'mail.mailers.smtp.password' => $s->mail_password,
                'mail.mailers.smtp.scheme' => $s->mail_encryption === 'ssl' ? 'smtps' : 'smtp',
                'mail.from.address' => $s->mail_from_address,
                'mail.from.name' => $s->mail_from_name ?: config('app.name'),
            ]);
            app('mail.manager')->purge('smtp');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /** ¿Hay un SMTP completo y legible en el panel? */
    public function isConfigured(): bool
    {
        try {
            return (bool) WalletSettings::query()->find(1)?->hasMail();
        } catch (Throwable) {
            return false;
        }
    }
}
