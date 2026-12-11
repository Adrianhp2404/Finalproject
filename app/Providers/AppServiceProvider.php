<?php

namespace App\Providers;

use App\Services\MailConfigurator;
use App\Services\PassTokenService;
use App\Services\Wallet\AppleWalletConfig;
use Carbon\Carbon;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PassTokenService::class, fn ($app) => new PassTokenService((string) $app['config']['app.key']));
        // Sin singleton: un worker de colas de larga vida ve las credenciales nuevas del panel.
        $this->app->bind(AppleWalletConfig::class, fn () => AppleWalletConfig::fromConfig());
    }

    public function boot(): void
    {
        // Nonce CSP para los <script> que inyecta Vite.
        Vite::useCspNonce();
        Carbon::setLocale(config('app.locale'));

        $this->configureRateLimiting();

        // SMTP guardado en el panel de empresa (nunca rompe el arranque).
        $this->app->make(MailConfigurator::class)->apply();
    }

    private function configureRateLimiting(): void
    {
        // Alta de clientes: evita spam de registros.
        RateLimiter::for('onboarding', fn (Request $r) => [
            Limit::perMinute(5)->by('onb:'.$r->ip()),
            Limit::perDay(50)->by('onb-day:'.$r->ip()),
        ]);

        // «Ver mi tarjeta» (teléfono + contraseña): límite por IP además del bloqueo por teléfono.
        RateLimiter::for('card-login', fn (Request $r) => [
            Limit::perMinute(10)->by('cl:'.$r->ip()),
            Limit::perHour(60)->by('cl-h:'.$r->ip()),
        ]);

        // Páginas y recursos públicos (tarjeta, strip, iconos).
        RateLimiter::for('public', fn (Request $r) => Limit::perMinute(120)->by($r->ip()));

        // QR dinámico: la tarjeta pide uno cada ~30 s.
        RateLimiter::for('card-token', fn (Request $r) => Limit::perMinute(20)->by('tok:'.$r->ip()));

        // Escáner / acciones de sellado del personal.
        RateLimiter::for('stamping', fn (Request $r) => Limit::perMinute(60)->by('stf:'.($r->user()?->id ?? $r->ip())));

        // Reservas de citas: alta, cambio y cancelación (anti-abuso por IP).
        RateLimiter::for('booking', fn (Request $r) => [
            Limit::perMinute(10)->by('bk:'.$r->ip()),
            Limit::perDay(30)->by('bk-day:'.$r->ip()),
        ]);
        RateLimiter::for('booking-cancel', fn (Request $r) => [
            Limit::perMinute(10)->by('bkc:'.$r->ip()),
            Limit::perHour(40)->by('bkc-h:'.$r->ip()),
        ]);

        // Recuperar contraseña: por IP (el límite por correo se aplica en el controlador, en silencio).
        RateLimiter::for('password-email', fn (Request $r) => [
            Limit::perMinute(5)->by('pwe:'.$r->ip()),
            Limit::perHour(20)->by('pwe-h:'.$r->ip()),
        ]);
        RateLimiter::for('password-reset', fn (Request $r) => Limit::perMinute(10)->by('pwr:'.$r->ip()));

        // Web service de Apple Wallet.
        RateLimiter::for('apple-ws', fn (Request $r) => Limit::perMinute(120)->by('apl:'.$r->ip()));
    }
}
