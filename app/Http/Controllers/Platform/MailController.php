<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Mail\SmtpTestMail;
use App\Models\WalletSettings;
use App\Services\MailConfigurator;
use App\Support\Clean;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/** SMTP de la plataforma: el administrador escribe aquí las credenciales (sin tocar el .env). */
class MailController extends Controller
{
    public const HOST_PATTERN = '/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i';

    public function edit(MailConfigurator $mail): View
    {
        $settings = WalletSettings::current();
        if (blank($settings->cron_token)) {
            $settings->forceFill(['cron_token' => Str::random(40)])->save();
        }

        return view('platform.mail', [
            'settings' => $settings,
            'configured' => $mail->isConfigured(),
            'cronToken' => (string) $settings->cron_token,
            'hasPassword' => filled($settings->mail_password),
            'unreadable' => $settings->exists ? $settings->unreadableFields() : [],
        ]);
    }

    public function update(Request $request, MailConfigurator $mail): RedirectResponse
    {
        $settings = WalletSettings::current();

        foreach (['mail_host', 'mail_username', 'mail_from_address', 'mail_from_name'] as $f) {
            $request->merge([$f => Clean::text($request->input($f))]);
        }
        $request->merge(['mail_host' => Clean::email($request->input('mail_host')), 'mail_from_address' => Clean::email($request->input('mail_from_address'))]);

        $data = $request->validate([
            'mail_host' => ['required', 'string', 'max:253', 'regex:'.self::HOST_PATTERN],
            'mail_port' => ['required', 'integer', 'between:1,65535'],
            'mail_username' => ['required', 'string', 'max:254'],
            'mail_password' => [filled($settings->mail_password) ? 'nullable' : 'required', 'string', 'max:255'],
            'mail_encryption' => ['required', 'string', Rule::in(['tls', 'ssl'])],
            'mail_from_address' => ['required', 'string', 'email:rfc,strict', 'max:254'],
            'mail_from_name' => ['nullable', 'string', 'max:100', 'regex:/^[^<>]*$/u'],
        ], [
            'mail_host.regex' => 'Escribe un nombre de servidor válido, p. ej. smtp.ionos.es.',
            'mail_port.between' => 'El puerto debe estar entre 1 y 65535.',
            'mail_password.required' => 'Escribe la contraseña del buzón.',
            'mail_encryption.in' => 'Elige TLS o SSL.',
            'mail_from_name.regex' => 'El nombre no puede llevar < ni >.',
        ]);

        $values = [
            'mail_host' => $data['mail_host'],
            'mail_port' => (int) $data['mail_port'],
            'mail_username' => $data['mail_username'],
            'mail_encryption' => $data['mail_encryption'],
            'mail_from_address' => $data['mail_from_address'],
            'mail_from_name' => $data['mail_from_name'] ?? null,
        ];
        // Contraseña solo de escritura: en blanco = conservar la actual.
        if (filled($data['mail_password'] ?? null)) {
            $values['mail_password'] = $data['mail_password'];
        }
        $settings->fill($values)->save();
        $mail->apply();

        return back()->with('status', 'Configuración de correo guardada. Envía un correo de prueba para comprobarla.');
    }

    public function regenerateCronToken(): RedirectResponse
    {
        WalletSettings::current()->forceFill(['cron_token' => Str::random(40)])->save();

        return back()->with('status', 'Token regenerado. Actualiza el secreto CRON_TOKEN en GitHub con el nuevo valor.');
    }

    public function test(Request $request, MailConfigurator $mail): RedirectResponse
    {
        if (! $mail->apply()) {
            return back()->with('warning', 'Guarda primero la configuración SMTP completa.');
        }

        try {
            Mail::to($request->user()->email)->send(new SmtpTestMail);
        } catch (Throwable $e) {
            return back()->with('warning', 'No se pudo enviar: '.$this->safeMessage($e));
        }

        return back()->with('status', 'Correo de prueba enviado a '.$request->user()->email.'. Revisa tu bandeja (y el spam).');
    }

    /** Mensaje de error sin secretos, sin saltos de línea y acotado. */
    private function safeMessage(Throwable $e): string
    {
        $msg = (string) preg_replace('/\s+/u', ' ', $e->getMessage());
        $secret = (string) (WalletSettings::query()->find(1)?->mail_password ?? '');
        if ($secret !== '') {
            $msg = str_replace($secret, '***', $msg);
        }

        return mb_substr(trim($msg), 0, 200) ?: 'error desconocido';
    }
}
