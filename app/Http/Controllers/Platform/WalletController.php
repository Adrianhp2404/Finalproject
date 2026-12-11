<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Barbershop;
use App\Models\WalletSettings;
use App\Services\Wallet\AppleWalletConfig;
use App\Services\Wallet\GoogleWalletService;
use App\Services\Wallet\WalletNotifier;
use App\Services\Wallet\WalletSetupService;
use App\Support\PublicUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

/**
 * Credenciales de Apple y Google Wallet de la plataforma (válidas para todas las barberías).
 */
class WalletController extends Controller
{
    public function edit(GoogleWalletService $google): View
    {
        $apple = AppleWalletConfig::fromConfig();

        $settings = WalletSettings::current();

        return view('platform.wallet', [
            'settings' => $settings,
            'unreadable' => $settings->exists ? $settings->unreadableFields() : [],
            'apple' => $apple,
            'appleReady' => $apple->isConfigured(),
            'googleReady' => $google->isConfigured(),
            'googleIssuer' => $google->isConfigured() ? $google->issuerId() : null,
            'publicUrl' => PublicUrl::check(),
        ]);
    }

    public function updateApple(Request $request, WalletSetupService $setup): RedirectResponse
    {
        $request->validate([
            'apple_p12' => ['nullable', 'file', 'max:64'],
            'apple_cert' => ['nullable', 'file', 'max:64'],
            'apple_key' => ['nullable', 'file', 'max:64'],
            'apple_password' => ['nullable', 'string', 'max:200'],
            'apple_sandbox' => ['nullable', 'boolean'],
        ]);

        $setup->importApple(
            $request->file('apple_p12'),
            $request->file('apple_cert'),
            $request->file('apple_key'),
            (string) $request->input('apple_password', ''),
            $request->boolean('apple_sandbox'),
        );
        $check = $setup->verifyApple();

        return back()->with($check['ok'] ? 'status' : 'warning', 'Certificado de Apple guardado. '.$check['message']);
    }

    public function updateGoogle(Request $request, WalletSetupService $setup, GoogleWalletService $google): RedirectResponse
    {
        $data = $request->validate([
            'google_issuer_id' => ['required', 'regex:/^\d{10,25}$/'],
            'google_json' => ['required', 'file', 'max:32'],
        ], ['google_issuer_id.regex' => 'El Issuer ID es un número largo (lo ves en Google Pay & Wallet Console).']);

        $setup->importGoogle($request->file('google_json'), $data['google_issuer_id']);
        $check = $this->safeVerify(fn () => $google->verify());

        return back()->with($check['ok'] ? 'status' : 'warning', 'Credenciales de Google guardadas. '.$check['message']);
    }

    public function verify(string $provider, WalletSetupService $setup, GoogleWalletService $google): RedirectResponse
    {
        $check = $provider === 'apple'
            ? $setup->verifyApple()
            : $this->safeVerify(fn () => $google->verify());

        return back()->with($check['ok'] ? 'status' : 'warning', $check['message']);
    }

    public function destroy(string $provider, WalletSetupService $setup): RedirectResponse
    {
        $setup->forget($provider);

        return back()->with('status', ($provider === 'apple' ? 'Apple' : 'Google').' Wallet desactivado.');
    }

    /** Re-sincroniza todas las tarjetas (p. ej. tras configurar las credenciales). */
    public function resync(WalletNotifier $wallet): RedirectResponse
    {
        Barbershop::query()->whereNull('suspended_at')->each(fn (Barbershop $shop) => $wallet->shopChanged($shop));

        return back()->with('status', 'Sincronización encolada. Asegúrate de que el worker de colas está en marcha.');
    }

    private function safeVerify(callable $fn): array
    {
        try {
            return $fn();
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => 'No se pudo conectar con Google: '.mb_substr($e->getMessage(), 0, 200)];
        }
    }
}
