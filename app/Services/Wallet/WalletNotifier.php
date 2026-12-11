<?php

namespace App\Services\Wallet;

use App\Jobs\PushApplePassUpdate;
use App\Jobs\SyncGooglePass;
use App\Jobs\SyncGoogleShopClass;
use App\Models\Barbershop;
use App\Models\Booking;
use App\Models\LoyaltyPass;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Punto único para propagar cambios a los Wallets. Los trabajos se encolan
 * tras el commit de la transacción para no notificar cambios revertidos.
 */
class WalletNotifier
{
    public function __construct(
        private readonly AppleWalletConfig $apple,
        private readonly GoogleWalletService $google,
    ) {}

    /** @param array{header:string, body:string}|null $message */
    public function passChanged(LoyaltyPass $pass, ?array $message = null): void
    {
        if ($this->apple->isConfigured()) {
            PushApplePassUpdate::dispatch($pass->id)->afterCommit();
        }
        if ($this->google->isConfigured()) {
            SyncGooglePass::dispatch($pass->id, $message)->afterCommit();
        }
    }

    /** Cambió una cita de un cliente: refresca su pase (próxima cita). Nunca lanza. */
    public function bookingChanged(Booking $booking): void
    {
        if (! $booking->customer_id) {
            return;
        }
        try {
            LoyaltyPass::where('barbershop_id', $booking->barbershop_id)
                ->where('customer_id', $booking->customer_id)
                ->get()
                ->each(function (LoyaltyPass $pass) {
                    $pass->increment('version'); // Apple se guía por updated_at
                    $this->passChanged($pass);
                });
        } catch (Throwable $e) {
            Log::warning('No se pudo refrescar el pase tras cambiar una cita.', ['error' => mb_substr($e->getMessage(), 0, 300)]);
        }
    }

    /** Se activó/desactivó el módulo de reservas: el enlace de reservas de todos los pases cambia. Nunca lanza. */
    public function bookingModuleChanged(Barbershop $shop): void
    {
        try {
            $shop->passes()->select('id')->chunkById(100, function ($passes) {
                foreach ($passes as $pass) {
                    try {
                        $pass->increment('version');
                        $this->passChanged($pass);
                    } catch (Throwable $e) {
                        Log::warning('No se pudo refrescar un pase tras cambiar las reservas.', ['pass_id' => $pass->id, 'error' => mb_substr($e->getMessage(), 0, 300)]);
                    }
                }
            });
        } catch (Throwable $e) {
            Log::warning('No se pudieron refrescar los pases de la barbería.', ['error' => mb_substr($e->getMessage(), 0, 300)]);
        }
    }

    /**
     * Acción manual «Actualizar tarjetas en Wallet»: vuelve a enviar todos los pases de la barbería
     * (tras la respuesta) con límite de 2 cada 10 minutos por barbería.
     * Devuelve el número de tarjetas, o null si se superó el límite.
     */
    public function refreshShopCards(Barbershop $shop): ?int
    {
        $key = 'wallet-refresh:'.$shop->id;
        if (RateLimiter::tooManyAttempts($key, 2)) {
            return null;
        }
        RateLimiter::hit($key, 600);

        $refresh = function () use ($shop): void {
            try {
                $this->bookingModuleChanged($shop);
            } catch (Throwable) {
                // Nunca rompe la acción.
            }
        };
        app()->runningInConsole() ? $refresh() : app()->terminating($refresh);

        return $shop->passes()->count();
    }

    /** La marca cambió: se invalidan todos los pases de la barbería. */
    public function shopChanged(Barbershop $shop): void
    {
        $shop->passes()->increment('version');

        if ($this->google->isConfigured()) {
            SyncGoogleShopClass::dispatch($shop->id)->afterCommit();
        }

        $shop->passes()->select('id')->chunkById(200, function ($passes) {
            foreach ($passes as $pass) {
                $this->passChanged($pass);
            }
        });
    }
}
