<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * El panel solo es accesible para personal vinculado a una barbería.
 * Opcionalmente exige rol owner: middleware('staff:owner').
 */
class EnsureStaff
{
    public function handle(Request $request, Closure $next, ?string $role = null): Response
    {
        $user = $request->user();
        abort_if(! $user || ! $user->barbershop_id, 403, 'Tu usuario no está vinculado a ninguna barbería.');
        abort_if($user->barbershop->isSuspended(), 403, 'Esta barbería está suspendida. Contacta con la plataforma.');
        abort_if($role === 'owner' && ! $user->isOwner(), 403, 'Solo el dueño puede hacer esto.');

        return $next($request);
    }
}
