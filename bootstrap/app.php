<?php

use App\Http\Middleware\CleanInput;
use App\Http\Middleware\EnsureBookingEnabled;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\EnsureStaff;
use App\Http\Middleware\LazyScheduler;
use App\Http\Middleware\RequireRecentPassword;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // Web service de Apple Wallet: sin sesión ni CSRF (autenticación propia).
            Route::middleware('api')->group(base_path('routes/wallet.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->alias(['staff' => EnsureStaff::class, 'platform' => EnsurePlatformAdmin::class, 'booking' => EnsureBookingEnabled::class, 'recent.password' => RequireRecentPassword::class]);
        // Si cambia la contraseña (o se cierran las demás sesiones), las sesiones abiertas
        // en otros dispositivos dejan de valer en su siguiente petición.
        $middleware->web(append: AuthenticateSession::class);
        // Quita caracteres de control y normaliza emails en toda la entrada.
        $middleware->web(prepend: CleanInput::class);
        // Recordatorios de citas sin cron (hosting compartido): tras responder, cada ~10 min.
        $middleware->web(append: LazyScheduler::class);
        // Disparador externo de recordatorios: se autentica con su propio token.
        $middleware->validateCsrfTokens(except: ['cron/run']);
        // Detrás de un proxy (Forge/Cloudflare...) configura TRUSTED_PROXIES.
        $middleware->trustProxies(at: env('TRUSTED_PROXIES'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*', 'wallet/*') || $request->expectsJson(),
        );
        // Nunca registrar tokens ni contraseñas en los logs de errores.
        $exceptions->dontFlash(['current_password', 'password', 'password_confirmation', 'token', 'secret']);

        // Sesión caducada (CSRF). El proxy de IONOS convierte el 419 (no estándar) en un
        // «502 Upstream server failed»: se vuelve a la página con un aviso claro.
        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() !== 419) {
                return null;
            }
            if ($request->expectsJson()) {
                return response()->json(['message' => 'La página ha caducado. Recárgala e inténtalo de nuevo.'], 403);
            }

            return redirect()->to(url()->previous() ?: '/')
                ->withInput($request->except('password', 'password_confirmation', '_token'))
                ->withErrors(['session' => 'La página había caducado. Vuelve a intentarlo.']);
        });
    })->create();
