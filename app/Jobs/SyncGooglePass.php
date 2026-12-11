<?php

namespace App\Jobs;

use App\Models\LoyaltyPass;
use App\Services\Wallet\GoogleWalletService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncGooglePass implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [10, 60, 300];

    /** @param array{header:string, body:string}|null $message */
    public function __construct(public readonly int $passId, public readonly ?array $message = null) {}

    public function handle(GoogleWalletService $google): void
    {
        $pass = LoyaltyPass::find($this->passId);
        if (! $pass) {
            return;
        }
        try {
            $google->syncObject($pass, $this->message);
        } catch (Throwable $e) {
            // Con colas "sync" (hosting compartido) un fallo de Google no debe romper el sellado.
            if (config('queue.default') !== 'sync') {
                throw $e; // con un worker real, que reintente (tries/backoff)
            }
            Log::warning('No se pudo actualizar el pase en Google Wallet.', ['pass_id' => $pass->id, 'error' => mb_substr($e->getMessage(), 0, 300)]);
        }
    }
}
