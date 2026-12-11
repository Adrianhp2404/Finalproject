<?php

namespace App\Console\Commands;

use App\Models\Barbershop;
use App\Models\LoyaltyPass;
use App\Services\PromoService;
use Illuminate\Console\Command;

class SendReminders extends Command
{
    protected $signature = 'barberpass:send-reminders';

    protected $description = 'Envía un recordatorio al pase de los clientes que llevan reminder_days sin venir';

    public function handle(PromoService $promos): int
    {
        $total = 0;

        Barbershop::where('reminder_days', '>', 0)->each(function (Barbershop $shop) use ($promos, &$total) {
            $limit = now()->subDays($shop->reminder_days);

            $shop->passes()
                ->whereNotNull('last_stamp_at')
                ->where('last_stamp_at', '<', $limit)
                ->where(fn ($q) => $q->whereNull('last_reminder_at')
                    ->orWhereColumn('last_reminder_at', '<', 'last_stamp_at')
                    ->orWhere('last_reminder_at', '<', $limit))
                ->with('barbershop', 'customer')
                ->chunkById(100, function ($passes) use ($promos, $shop, &$total) {
                    /** @var LoyaltyPass $pass */
                    foreach ($passes as $pass) {
                        $first = strtok($pass->customer->name, ' ');
                        $body = $pass->isComplete()
                            ? "{$first}, ¡tienes un premio esperándote! ({$shop->reward_text})"
                            : "{$first}, ¿toca repasar el corte? Te faltan {$pass->remaining()} sellos para: {$shop->reward_text}.";
                        $promos->sendToPass($pass, $body, 'Te echamos de menos');
                        $pass->forceFill(['last_reminder_at' => now()])->saveQuietly();
                        $total++;
                    }
                });
        });

        $this->info("Recordatorios enviados: {$total}");

        return self::SUCCESS;
    }
}
