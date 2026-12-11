<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCustomerRequest;
use App\Models\Barbershop;
use App\Models\Customer;
use App\Models\LoyaltyPass;
use App\Services\Stamps\StampService;
use App\Support\CardCookie;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Alta de clientes en < 10 s tras escanear el QR del mostrador.
 */
class OnboardingController extends Controller
{
    public const FULL_MESSAGE = 'Esta barbería no admite más tarjetas por ahora. Habla con el barbero.';

    public const DUPLICATE_MESSAGE = 'No hemos podido crear la tarjeta con estos datos. Si ya tienes tarjeta, inicia sesión con tu teléfono.';

    public function show(Request $request, Barbershop $barbershop): View|RedirectResponse
    {
        abort_if($barbershop->isSuspended(), 410, 'Esta barbería no está disponible ahora mismo.');
        $existing = CardCookie::passFor($request, $barbershop);

        // Abierta desde la app instalada y con tarjeta en este móvil: directo a la tarjeta.
        if ($existing && $request->query('app') === '1') {
            return redirect()->route('card.show', $existing);
        }

        return view('public.onboarding', [
            'shop' => $barbershop,
            'existing' => $existing,
            'full' => $barbershop->isFull(),
            'ref' => preg_match('/^[A-Z0-9]{4,12}$/', strtoupper((string) $request->query('ref'))) ? strtoupper($request->query('ref')) : null,
        ]);
    }

    public function store(StoreCustomerRequest $request, Barbershop $barbershop, StampService $stamps): RedirectResponse
    {
        abort_if($barbershop->isSuspended(), 410, 'Esta barbería no está disponible ahora mismo.');
        $contact = $request->contactFields();

        $duplicate = Customer::where('barbershop_id', $barbershop->id)
            ->where(fn ($q) => $q->where('phone', $contact['phone'])->orWhere('email', $contact['email']))
            ->exists();

        // No devolvemos la tarjeta existente: cualquiera podría suplantar a otro
        // cliente sabiendo su teléfono. El barbero puede vincularla desde el panel.
        if ($duplicate) {
            return $this->duplicate($request);
        }

        $referrer = $request->validated('ref')
            ? LoyaltyPass::where('barbershop_id', $barbershop->id)->where('referral_code', $request->validated('ref'))->first()
            : null;

        try {
            $pass = DB::transaction(function () use ($request, $barbershop, $contact, $referrer) {
                // Bloquea la fila de la barbería: dos altas a la vez no pueden saltarse el límite.
                $shop = Barbershop::whereKey($barbershop->id)->lockForUpdate()->first();
                if ($shop->isFull()) {
                    return null;
                }

                $customer = new Customer([
                    'name' => $request->validated('name'),
                    'phone' => $contact['phone'],
                    'email' => $contact['email'],
                    'password' => $request->validated('password'),
                    'consent_at' => now(),
                ]);
                $customer->barbershop()->associate($barbershop);
                $customer->save();

                $pass = new LoyaltyPass;
                $pass->barbershop()->associate($barbershop);
                $pass->customer()->associate($customer);
                $pass->referred_by = $referrer?->id;
                $pass->save();

                return $pass;
            });
        } catch (UniqueConstraintViolationException) {
            return $this->duplicate($request);
        }

        if (! $pass) {
            return back()->withInput($request->except('password', 'password_confirmation'))->withErrors(['limit' => self::FULL_MESSAGE]);
        }

        $pass->setRelation('barbershop', $barbershop);

        // Bonus de bienvenida para el invitado. El que invita recibe el suyo
        // cuando el amigo hace su primera visita real (ver StampService).
        if ($referrer) {
            $stamps->referralBonus($pass, $barbershop->referral_bonus, "ref:{$pass->id}:new", 'Bienvenida por invitación de '.$referrer->referral_code);
        }

        return redirect()
            ->route('card.show', ['pass' => $pass, 'nuevo' => 1])
            ->withCookie(CardCookie::make($pass, $request));
    }

    private function duplicate(Request $request): RedirectResponse
    {
        // Mismo mensaje y mismo campo para teléfono o correo repetidos: no revela cuál existe.
        return back()->withInput($request->except('password', 'password_confirmation'))->withErrors([
            'phone' => self::DUPLICATE_MESSAGE,
        ]);
    }

    /** Manifest de la app instalable desde la página de captación. */
    public function manifest(Barbershop $barbershop): JsonResponse
    {
        $v = $barbershop->updated_at?->timestamp;
        $icon = fn (int $size, string $purpose) => [
            'src' => route('brand.icon', ['barbershop' => $barbershop, 'size' => $size, 'v' => $v], false),
            'sizes' => "{$size}x{$size}", 'type' => 'image/png', 'purpose' => $purpose,
        ];

        return response()->json([
            'id' => '/b/'.$barbershop->slug,
            'name' => $barbershop->name.' · Tarjeta',
            'short_name' => mb_substr($barbershop->name, 0, 12),
            'start_url' => route('onboarding.show', ['barbershop' => $barbershop, 'app' => 1], false),
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => $barbershop->bg_color,
            'theme_color' => $barbershop->bg_color,
            'icons' => [$icon(192, 'any'), $icon(512, 'any'), $icon(512, 'maskable')],
        ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
