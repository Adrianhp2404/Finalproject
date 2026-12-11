<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Services\Wallet\AppleWalletConfig;
use App\Services\Wallet\GoogleWalletService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, GoogleWalletService $google): View
    {
        $shop = $request->user()->barbershop;
        $tx = fn () => Transaction::where('barbershop_id', $shop->id);
        $stampTypes = [Transaction::TYPE_STAMP, Transaction::TYPE_REFERRAL];

        // Sellos por día (últimos 30 días). Se agrega en PHP para no depender
        // de funciones de fecha específicas de cada motor SQL.
        $from = now()->subDays(29)->startOfDay();
        $daily = $tx()->where('type', Transaction::TYPE_STAMP)->where('created_at', '>=', $from)
            ->pluck('created_at')
            ->countBy(fn ($d) => Carbon::parse($d)->toDateString());
        $chart = collect(range(0, 29))->map(function ($i) use ($from, $daily) {
            $day = $from->copy()->addDays($i);

            return ['date' => $day, 'count' => $daily[$day->toDateString()] ?? 0];
        });

        // Clientes recurrentes: sellos de visita en al menos 2 fechas distintas.
        $recurring = $tx()->where('type', Transaction::TYPE_STAMP)
            ->get(['pass_id', 'created_at'])
            ->groupBy('pass_id')
            ->filter(fn ($rows) => $rows->map(fn ($r) => $r->created_at->toDateString())->unique()->count() >= 2)
            ->count();

        return view('admin.dashboard', [
            'customerCount' => $shop->customers()->count(),
            'walletReady' => AppleWalletConfig::fromConfig()->isConfigured() || $google->isConfigured(),
            'shop' => $shop,
            'metrics' => [
                'cards' => $shop->passes()->count(),
                'active90' => $shop->passes()->where('last_stamp_at', '>=', now()->subDays(90))->count(),
                'stampsWeek' => (int) $tx()->whereIn('type', $stampTypes)->where('created_at', '>=', now()->startOfWeek())->sum('delta'),
                'redeemed' => $tx()->where('type', Transaction::TYPE_REDEEM)->count(),
                'redeemedMonth' => $tx()->where('type', Transaction::TYPE_REDEEM)->where('created_at', '>=', now()->startOfMonth())->count(),
                'recurring' => $recurring,
            ],
            'chart' => $chart,
            'completed' => $shop->passes()->where('stamps', '>=', $shop->stamps_required)->with('customer')->limit(20)->get(),
            'recent' => $tx()->with('pass.customer', 'staff')->latest('id')->limit(10)->get(),
        ]);
    }
}
