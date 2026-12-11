<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCustomerRequest;
use App\Models\Barbershop;
use App\Models\Customer;
use App\Models\LoyaltyPass;
use App\Support\CardCookie;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * «Ver mi tarjeta»: el cliente entra con teléfono + contraseña desde cualquier móvil.
 * Solo da acceso a SU tarjeta (cookie de tarjeta), independiente del login del panel.
 */
class CardLoginController extends Controller
{
    /** Intentos fallidos por teléfono antes del bloqueo; el bloqueo crece con cada tanda. */
    private const MAX_ATTEMPTS = 5;

    /** Hash bcrypt de una contraseña aleatoria descartada (solo para igualar tiempos). */
    private const DUMMY_HASH = '$2y$12$OLsYOUQUQiJlXHz07lJY6.qyHRhBonxx3L5eaXZR0f..PUFlD0rQu';

    public function store(Request $request, Barbershop $barbershop): RedirectResponse
    {
        abort_if($barbershop->isSuspended(), 410, 'Esta barbería no está disponible ahora mismo.');

        $data = $request->validateWithBag('login', [
            'phone' => ['required', 'string', 'regex:/'.StoreCustomerRequest::PHONE_PATTERN.'/'],
            'password' => ['required', 'string', 'max:200'],
        ], [
            'phone.required' => 'Escribe tu teléfono.',
            'phone.regex' => 'Escribe solo los 9 números de tu teléfono, sin +34 ni espacios.',
            'password.required' => 'Escribe tu contraseña.',
        ]);

        $key = 'card-login:'.$barbershop->id.':'.$data['phone'];
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

            return $this->fail("Demasiados intentos. Vuelve a probar dentro de {$minutes} min o pide al barbero tu enlace.");
        }

        $customer = Customer::where('barbershop_id', $barbershop->id)->where('phone', $data['phone'])->first();
        // Siempre se comprueba un hash (aunque el teléfono no exista) para no revelar nada por el tiempo de respuesta.
        $hash = $customer?->password ?: self::DUMMY_HASH;
        $ok = Hash::check($data['password'], $hash) && $customer?->password !== null;

        if (! $ok || ! ($pass = LoyaltyPass::where('customer_id', $customer->id)->first())) {
            // Bloqueo progresivo: 1 min, luego 5, luego 15… según las tandas fallidas acumuladas.
            $rounds = (int) floor(RateLimiter::attempts($key.':rounds'));
            RateLimiter::hit($key, [60, 300, 900, 3600][min($rounds, 3)]);
            if (RateLimiter::attempts($key) >= self::MAX_ATTEMPTS) {
                RateLimiter::hit($key.':rounds', 86400);
            }

            return $this->fail('Teléfono o contraseña incorrectos.');
        }

        RateLimiter::clear($key);
        RateLimiter::clear($key.':rounds');
        $request->session()->regenerate();

        return redirect()->route('card.show', $pass)->withCookie(CardCookie::make($pass, $request));
    }

    /** El dueño de la tarjeta (cookie de este móvil) crea o cambia su contraseña. */
    public function setPassword(Request $request, LoyaltyPass $pass): RedirectResponse
    {
        abort_unless(CardCookie::owns($request, $pass), 403);
        $data = $request->validateWithBag('password', [
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
        ], [
            'password.required' => 'Escribe una contraseña.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.max' => 'La contraseña no puede tener más de 72 caracteres.',
            'password.confirmed' => 'Las dos contraseñas no coinciden.',
        ]);

        $pass->customer->update(['password' => $data['password']]);

        return redirect()->route('card.show', $pass)->with('status', 'Contraseña guardada. Ya puedes ver tu tarjeta desde cualquier móvil en «Ver mi tarjeta».');
    }

    /** Clientes antiguos sin correo: el dueño de la tarjeta lo añade (no bloquea el uso de la tarjeta). */
    public function setEmail(Request $request, LoyaltyPass $pass): RedirectResponse
    {
        abort_unless(CardCookie::owns($request, $pass), 403);
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email'))) ?: null]);
        $data = $request->validateWithBag('email', ['email' => StoreCustomerRequest::EMAIL_RULES], StoreCustomerRequest::EMAIL_MESSAGES);

        $customer = $pass->customer;
        if ($customer->email !== null) {
            return redirect()->route('card.show', $pass);
        }

        $taken = Customer::where('barbershop_id', $customer->barbershop_id)->where('email', $data['email'])->whereKeyNot($customer->id)->exists();
        if ($taken) {
            // Mismo mensaje genérico que el alta: no revela si el correo ya existe.
            return back()->withInput()->withErrors(['email' => 'No hemos podido guardar este correo. Prueba con otro.'], 'email');
        }

        try {
            $customer->update(['email' => $data['email']]);
        } catch (UniqueConstraintViolationException) {
            return back()->withInput()->withErrors(['email' => 'No hemos podido guardar este correo. Prueba con otro.'], 'email');
        }

        return redirect()->route('card.show', $pass)->with('status', 'Correo guardado. Te enviaremos tus citas y avisos ahí.');
    }

    private function fail(string $message): RedirectResponse
    {
        return back()->withInput(request()->only('phone'))->withErrors(['phone' => $message], 'login')->with('tab', 'login');
    }
}
