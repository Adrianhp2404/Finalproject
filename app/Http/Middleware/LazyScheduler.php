<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Hosting sin cron: como mucho cada 10 minutos, una petición web lanza los recordatorios de citas
 * DESPUÉS de enviar la respuesta (terminate). El comando es idempotente, así que no importa que
 * convivan con el cron real o con el endpoint /cron/run.
 */
class LazyScheduler
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! config('barberpass.lazy_scheduler', true) || ! $request->isMethod('GET')) {
            return;
        }
        try {
            if (! Cache::add('barberpass:lazy-scheduler', 1, 600)) {
                return;
            }
            Artisan::call('barberpass:booking-reminders');
        } catch (Throwable) {
            // Nunca afecta a la web.
        }
    }
}
