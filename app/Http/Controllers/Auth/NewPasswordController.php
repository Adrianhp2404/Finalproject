<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\PasswordChangedNotification;
use App\Support\Clean;
use App\Support\PasswordRules;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Throwable;

class NewPasswordController extends Controller
{
    public const INVALID_LINK = 'El enlace no es válido o ha caducado. Pide uno nuevo.';

    public function create(Request $request): Response
    {
        // La página lleva el token en la URL: ni caché ni cabecera Referer hacia terceros.
        return response()
            ->view('auth.reset-password', ['request' => $request])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, private')
            ->header('Pragma', 'no-cache')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['email' => Clean::email($request->input('email'))]);
        $request->validate([
            'token' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email:rfc,strict', 'max:254'],
            'password' => [...PasswordRules::strong(), 'confirmed'],
        ], [
            'password.min' => 'La contraseña debe tener al menos 10 caracteres.',
            'password.mixed' => 'Debe incluir mayúsculas y minúsculas.',
            'password.letters' => 'Debe incluir letras.',
            'password.numbers' => 'Debe incluir al menos un número.',
            'password.max' => 'La contraseña no puede tener más de 72 caracteres.',
            'password.confirmed' => 'Las dos contraseñas no coinciden.',
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user) use ($request) {
                // Con la contraseña nueva, AuthenticateSession invalida las demás sesiones.
                $user->forceFill([
                    'password' => Hash::make($request->string('password')->value()),
                    'remember_token' => Str::random(60),
                ])->save();

                if (config('session.driver') === 'database') {
                    DB::table(config('session.table', 'sessions'))->where('user_id', $user->getKey())->delete();
                }

                event(new PasswordReset($user));

                try {
                    $user->notify(new PasswordChangedNotification(now()));
                } catch (Throwable $e) {
                    Log::error('No se pudo enviar el aviso de cambio de contraseña.', ['exception' => $e::class]);
                }
            }
        );

        // Usuario inexistente, token inválido/caducado o throttle: mismo mensaje, sin dar pistas.
        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('status', 'Contraseña cambiada. Ya puedes entrar.')
            : back()->withErrors(['email' => self::INVALID_LINK]);
    }
}
