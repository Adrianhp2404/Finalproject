<?php

namespace App\Jobs;

use App\Models\LoyaltyPass;
use App\Services\Wallet\ApplePushService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class PushApplePassUpdate implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [10, 60, 300];

    public function __construct(public readonly int $passId) {}

    public function handle(ApplePushService $push): void
    {
        if (! ($pass = LoyaltyPass::find($this->passId))) {
            return;
        }
        try {
            $push->push($pass);
        } catch (Throwable $e) {
            // Con colas "sync" (hosting compartido) un fallo externo no debe romper la petición.
            if (config('queue.default') !== 'sync') {
                throw $e;
            }
            Log::warning(class_basename(static::class).' falló.', ['error' => mb_substr($e->getMessage(), 0, 300)]);
        }
    }
}
