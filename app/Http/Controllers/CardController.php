<?php

namespace App\Http\Controllers;

use App\Models\LoyaltyPass;
use App\Services\PassTokenService;
use App\Services\Wallet\AppleWalletConfig;
use App\Services\Wallet\GoogleWalletService;
use App\Support\CardCookie;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Tarjeta web (PWA) de respaldo y QR dinámico rotativo.
 */
class CardController extends Controller
{
    public function show(Request $request, LoyaltyPass $pass, AppleWalletConfig $apple, GoogleWalletService $google): View
    {
        $pass->load('barbershop', 'customer');
        $ua = (string) $request->userAgent();
        $platform = match (true) {
            (bool) preg_match('/iPhone|iPad|iPod/i', $ua) => 'ios',
            (bool) preg_match('/Android/i', $ua) => 'android',
            default => 'other',
        };

        $owns = CardCookie::owns($request, $pass);

        return view('public.card', [
            'upcoming' => $owns && $pass->barbershop->bookingEnabled() ? $pass->customer->upcomingBooking() : null,
            'pass' => $pass,
            'shop' => $pass->barbershop,
            'owns' => $owns,
            'platform' => $platform,
            'appleEnabled' => $apple->isConfigured(),
            'googleEnabled' => $google->isConfigured(),
            'isNew' => $request->boolean('nuevo'),
        ]);
    }

    /**
     * Devuelve el token del QR dinámico. Solo para el navegador dueño de la
     * tarjeta (cookie), así un enlace compartido no permite sellar.
     */
    public function token(Request $request, LoyaltyPass $pass, PassTokenService $tokens): JsonResponse
    {
        if (! CardCookie::owns($request, $pass)) {
            return response()->json(['status' => 'error', 'code' => 'not_owner', 'message' => 'Esta tarjeta no está vinculada a este navegador.'], 403);
        }

        $pass->load('barbershop');
        $window = (int) config('barberpass.token_window');

        return response()->json([
            'token' => $tokens->dynamic($pass->public_id),
            'refresh_in' => $window - (time() % $window),
            'version' => $pass->version,
            'stamps' => $pass->stamps,
            'required' => $pass->barbershop->stamps_required,
            'complete' => $pass->isComplete(),
            'status_text' => $pass->statusText(),
            'message' => $pass->message,
        ])->header('Cache-Control', 'no-store, private');
    }

    /** Enlace firmado y temporal que el barbero muestra para vincular la tarjeta a otro móvil. */
    /** Enlace firmado de un solo uso que da el barbero: vincula este móvil y permite elegir contraseña. */
    public function claim(Request $request, LoyaltyPass $pass): RedirectResponse
    {
        $nonce = (string) $request->query('n');
        abort_unless(preg_match('/^[A-Za-z0-9]{32}$/', $nonce) && Cache::pull(self::claimKey($pass, $nonce)), 410, 'Este enlace ya se ha usado o ha caducado. Pide al barbero uno nuevo.');

        return redirect()->route('card.show', ['pass' => $pass, 'clave' => 1])->withCookie(CardCookie::make($pass, $request));
    }

    /** Genera un enlace de vinculación válido 15 minutos y una sola vez. */
    public static function claimUrl(LoyaltyPass $pass): string
    {
        $nonce = Str::random(32);
        Cache::put(self::claimKey($pass, $nonce), true, now()->addMinutes(15));

        return URL::temporarySignedRoute('card.claim', now()->addMinutes(15), ['pass' => $pass, 'n' => $nonce]);
    }

    private static function claimKey(LoyaltyPass $pass, string $nonce): string
    {
        return 'claim:'.$pass->id.':'.$nonce;
    }

    public function manifest(LoyaltyPass $pass): JsonResponse
    {
        $shop = $pass->barbershop;
        $v = $shop->updated_at?->timestamp;

        return response()->json([
            'name' => $shop->name.' · Tarjeta',
            'short_name' => mb_substr($shop->name, 0, 12),
            'start_url' => route('card.show', $pass, false),
            'scope' => '/c/',
            'display' => 'standalone',
            'background_color' => $shop->bg_color,
            'theme_color' => $shop->bg_color,
            'icons' => [
                ['src' => route('brand.icon', ['barbershop' => $shop, 'size' => 192, 'v' => $v], false), 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => route('brand.icon', ['barbershop' => $shop, 'size' => 512, 'v' => $v], false), 'sizes' => '512x512', 'type' => 'image/png'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
