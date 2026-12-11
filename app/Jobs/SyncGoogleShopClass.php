<?php

namespace App\Jobs;

use App\Models\Barbershop;
use App\Services\Wallet\GoogleWalletService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncGoogleShopClass implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [10, 60, 300];

    public function __construct(public readonly int $barbershopId) {}

    public function handle(GoogleWalletService $google): void
    {
        if (! ($shop = Barbershop::find($this->barbershopId))) {
            return;
        }
        try {
            $google->syncClass($shop);
        } catch (Throwable $e) {
            // Con colas "sync" (hosting compartido) un fallo externo no debe romper la petición.
            if (config('queue.default') !== 'sync') {
                throw $e;
            }
            Log::warning(class_basename(static::class).' falló.', ['error' => mb_substr($e->getMessage(), 0, 300)]);
        }
    }
}
