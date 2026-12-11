<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Acciones delicadas (eliminar clientes, gestionar el equipo, borrar barberías): si la
 * sesión viene de «mantener sesión iniciada» y hace tiempo que no se escribió la
 * contraseña, se pide de nuevo. Tras confirmarla se vuelve a la página anterior
 * (no a la URL de la acción, que no admite GET).
 */
class RequireRecentPassword
{
    public function handle(Request $request, Closure $next): Response
    {
        $confirmedAt = (int) $request->session()->get('auth.password_confirmed_at', 0);

        if (time() - $confirmedAt > (int) config('auth.password_timeout', 10800)) {
            $request->session()->put('url.intended', url()->previous());

            if ($request->expectsJson()) {
                return response()->json(['message' => 'Confirma tu contraseña.'], 423);
            }

            return redirect()->route('password.confirm')
                ->with('warning', 'Por seguridad, confirma tu contraseña y vuelve a pulsar el botón.');
        }

        return $next($request);
    }
}
