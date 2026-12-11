<?php

namespace App\Services;

use App\Models\Barbershop;
use App\Models\LoyaltyPass;
use App\Services\Wallet\WalletNotifier;
use Illuminate\Support\Facades\DB;

/**
 * Mensajes al pase (promos y recordatorios). En Apple se muestran por el
 * campo con changeMessage del reverso; en Google con addMessage (notifica).
 */
class PromoService
{
    public function __construct(private readonly WalletNotifier $wallet) {}

    public function sendToPass(LoyaltyPass $pass, string $body, ?string $header = null): void
    {
        $pass->loadMissing('barbershop');
        DB::transaction(function () use ($pass, $body, $header) {
            $pass->message = mb_substr(trim($body), 0, 200);
            $pass->message_at = now();
            $pass->bumpVersion();
            $pass->save();

            $this->wallet->passChanged($pass, [
                'header' => $header ?: $pass->barbershop->name,
                'body' => $pass->message,
            ]);
        });
    }

    public function sendToShop(Barbershop $shop, string $body, ?string $header = null): int
    {
        $count = 0;
        $shop->passes()->with('barbershop')->chunkById(200, function ($passes) use ($body, $header, &$count) {
            foreach ($passes as $pass) {
                $this->sendToPass($pass, $body, $header);
                $count++;
            }
        });

        return $count;
    }
}
