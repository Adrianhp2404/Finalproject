<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\AccessRequest;
use App\Models\Barbershop;
use App\Models\Transaction;
use App\Services\Wallet\AppleWalletConfig;
use App\Services\Wallet\GoogleWalletService;
use App\Support\PublicUrl;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(GoogleWalletService $google): View
    {
        $shops = Barbershop::query()
            ->withCount(['customers', 'passes'])
            ->withCount(['transactions as stamps_month' => fn ($q) => $q->where('type', Transaction::TYPE_STAMP)->where('created_at', '>=', now()->startOfMonth())])
            ->with(['users' => fn ($q) => $q->where('role', 'owner')])
            ->orderBy('name')
            ->get();

        return view('platform.dashboard', [
            'shops' => $shops,
            'requests' => AccessRequest::query()->orderByRaw('handled_at is not null')->latest()->limit(50)->get(),
            'appleReady' => AppleWalletConfig::fromConfig()->isConfigured(),
            'googleReady' => $google->isConfigured(),
            'publicUrl' => PublicUrl::check(),
        ]);
    }
}
