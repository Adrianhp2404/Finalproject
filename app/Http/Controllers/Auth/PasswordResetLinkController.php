<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\Clean;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;
use Throwable;

class PasswordResetLinkController extends Controller
{
    public const GENERIC_STATUS = 'Si existe una cuenta con ese correo, te hemos enviado un enlace para restablecer la contraseña. Revisa también la carpeta de spam.';

    public function create(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Respuesta SIEMPRE igual exista o no la cuenta, se envíe o no el correo, y con un tiempo
     * mínimo de respuesta para que no se pueda deducir si el correo existe midiendo la latencia.
     */
    public function store(Request $request): RedirectResponse
    {
        $started = hrtime(true);

        $request->merge(['email' => Clean::email($request->input('email'))]);
        $data = $request->validate([
            'email' => ['required', 'string', 'email:rfc,strict', 'max:254'],
        ]);

        $email = $data['email'];
        $key = 'pw-email:'.hash('sha256', $email);

        // Límite por correo: al superarlo se omite el envío, pero la respuesta no cambia.
        if (RateLimiter::attempt($key, 3, fn () => true, 3600)) {
            try {
                // El estado del broker (usuario inexistente, throttle de 60 s...) se descarta a propósito.
                Password::sendResetLink(['email' => $email]);
            } catch (Throwable $e) {
                // Fallo de SMTP: se registra sin token ni dirección y se responde igual.
                Log::error('No se pudo enviar el correo de recuperación de contraseña.', ['exception' => $e::class]);
            }
        }

        $this->padResponseTime($started);

        return back()->with('status', self::GENERIC_STATUS);
    }

    /** Alarga la respuesta hasta ~400-600 ms (config auth.forgot_min_ms, con algo de jitter). */
    private function padResponseTime(int $startedNs): void
    {
        $min = (int) config('auth.forgot_min_ms', 500);
        if ($min <= 0) {
            return;
        }
        $target = $min + random_int(-(int) ($min * 0.2), (int) ($min * 0.2));
        $elapsedMs = (hrtime(true) - $startedNs) / 1e6;
        if ($elapsedMs < $target) {
            usleep((int) (($target - $elapsedMs) * 1000));
        }
    }
}
