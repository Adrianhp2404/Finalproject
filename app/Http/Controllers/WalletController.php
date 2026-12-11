<?php

namespace App\Http\Controllers;

use App\Models\LoyaltyPass;
use App\Services\Wallet\ApplePassBuilder;
use App\Services\Wallet\GoogleWalletService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

class WalletController extends Controller
{
    public function apple(LoyaltyPass $pass, ApplePassBuilder $builder): Response
    {
        $binary = $builder->build($pass);

        return response($binary, 200, [
            'Content-Type' => 'application/vnd.apple.pkpass',
            'Content-Disposition' => 'attachment; filename="tarjeta.pkpass"',
            'Last-Modified' => $pass->updated_at->toRfc7231String(),
            'Cache-Control' => 'no-store',
        ]);
    }

    public function google(LoyaltyPass $pass, GoogleWalletService $google): RedirectResponse
    {
        return redirect()->away($google->saveUrl($pass));
    }
}
