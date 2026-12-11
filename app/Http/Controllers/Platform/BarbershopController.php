<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\AccessRequest;
use App\Models\Barbershop;
use App\Models\User;
use App\Rules\PersonName;
use App\Services\Wallet\PassRemoval;
use App\Services\Wallet\WalletNotifier;
use App\Support\Invitations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Alta y gestión de barberías clientes desde el panel de empresa.
 */
class BarbershopController extends Controller
{
    private const LIMIT_MESSAGES = [
        'max_customers.integer' => 'El máximo de clientes debe ser un número entero (0 = sin límite).',
        'max_customers.min' => 'El máximo de clientes no puede ser negativo (0 = sin límite).',
        'max_customers.max' => 'El máximo de clientes no puede pasar de 1.000.000.',
    ];

    public function create(Request $request): View
    {
        // Prefill desde una solicitud de la portada.
        $from = $request->integer('solicitud') ? AccessRequest::find($request->integer('solicitud')) : null;

        return view('platform.shops.create', ['from' => $from]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['slug' => Str::slug((string) ($request->input('slug') ?: $request->input('name')))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', 'regex:/^[\pL\pM\pN][\pL\pM\pN\s\'’.,&\-]*$/u'],
            'slug' => ['required', 'string', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', 'min:3', 'max:60', 'unique:barbershops,slug', Rule::notIn(['admin', 'empresa', 'login'])],
            'owner_name' => ['required', 'string', 'max:80', new PersonName],
            'owner_email' => ['required', 'string', 'email:rfc,strict', 'max:254', 'unique:users,email'],
            'max_customers' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ], self::LIMIT_MESSAGES);

        $shop = DB::transaction(function () use ($data) {
            $shop = new Barbershop(['slug' => $data['slug'], 'name' => $data['name']]);
            $shop->max_customers = (int) ($data['max_customers'] ?? 0);
            $shop->save();
            $owner = new User(['name' => $data['owner_name'], 'email' => Str::lower($data['owner_email'])]);
            $owner->barbershop_id = $shop->id;
            $owner->role = User::ROLE_OWNER;
            Invitations::prepare($owner);
            $owner->save();

            return $shop;
        });

        if ($request->integer('solicitud')) {
            AccessRequest::whereKey($request->integer('solicitud'))->update(['handled_at' => now()]);
        }

        return redirect()->route('platform.shops.show', $shop)->with('status', 'Barbería creada. Envía el enlace de acceso al dueño.');
    }

    public function show(Barbershop $barbershop): View
    {
        $owners = $barbershop->users()->where('role', User::ROLE_OWNER)->get();

        return view('platform.shops.show', [
            'shop' => $barbershop->loadCount(['customers', 'passes', 'users']),
            'owners' => $owners,
        ]);
    }

    public function update(Request $request, Barbershop $barbershop): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', 'regex:/^[\pL\pM\pN][\pL\pM\pN\s\'’.,&\-]*$/u'],
            'slug' => ['required', 'string', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', 'min:3', 'max:60', Rule::unique('barbershops', 'slug')->ignore($barbershop->id), Rule::notIn(['admin', 'empresa', 'login'])],
            'max_customers' => ['required', 'integer', 'min:0', 'max:1000000'],
        ], self::LIMIT_MESSAGES);
        $barbershop->fill(['name' => $data['name'], 'slug' => Str::lower($data['slug'])]);
        $barbershop->max_customers = (int) $data['max_customers'];
        $barbershop->save();

        return redirect()->route('platform.shops.show', $barbershop)->with('status', 'Datos guardados. Si cambiaste el identificador, reimprime el QR de captación.');
    }

    /** Activa o desactiva el módulo de reservas (solo la plataforma; el dueño no puede). */
    public function toggleBooking(Request $request, Barbershop $barbershop): RedirectResponse
    {
        $barbershop->forceFill(['booking_enabled' => $request->boolean('booking_enabled')])->save();

        // Los pases llevan el enlace de reservas: se refrescan tras responder, sin bloquear el cambio.
        $refresh = function () use ($barbershop): void {
            try {
                app(WalletNotifier::class)->bookingModuleChanged($barbershop);
            } catch (\Throwable) {
                // Nunca rompe el cambio.
            }
        };
        app()->runningInConsole() ? $refresh() : app()->terminating($refresh);

        return back()->with('status', $barbershop->booking_enabled
            ? 'Reservas de citas activadas para esta barbería.'
            : 'Reservas de citas desactivadas: las páginas de reserva dejan de estar disponibles.');
    }

    /** Vuelve a enviar todas las tarjetas de la barbería a Apple/Google Wallet. */
    public function refreshWallet(Barbershop $barbershop, WalletNotifier $wallet): RedirectResponse
    {
        $shop = $barbershop;
        $count = $wallet->refreshShopCards($shop);
        if ($count === null) {
            return back()->with('warning', 'Ya actualizaste las tarjetas hace poco. Espera unos minutos antes de volver a hacerlo.');
        }

        return back()->with('status', "Actualizando {$count} tarjetas… pueden tardar unos minutos en verse en los móviles.");
    }

    public function toggleSuspension(Barbershop $barbershop): RedirectResponse
    {
        $barbershop->forceFill(['suspended_at' => $barbershop->isSuspended() ? null : now()])->save();

        return back()->with('status', $barbershop->isSuspended()
            ? 'Barbería suspendida: su panel y el alta de clientes quedan bloqueados.'
            : 'Barbería reactivada.');
    }

    /** Borrado definitivo: hay que escribir el identificador de la barbería para confirmar. */
    public function destroy(Request $request, Barbershop $barbershop, PassRemoval $removal): RedirectResponse
    {
        $request->validate(['confirm' => ['required', 'string', Rule::in([$barbershop->slug])]], [
            'confirm.in' => 'Escribe exactamente «'.$barbershop->slug.'» para confirmar.',
        ]);
        $name = $barbershop->name;
        $removal->deleteBarbershop($barbershop);

        return redirect()->route('platform.dashboard')->with('status', "Barbería «{$name}» eliminada con todos sus clientes, tarjetas y cuentas.");
    }

    /** Nuevo enlace de acceso para un dueño (p. ej. si perdió el anterior o la contraseña). */
    public function reinvite(Barbershop $barbershop, User $user): RedirectResponse
    {
        abort_unless($user->barbershop_id === $barbershop->id, 404);
        Invitations::prepare($user);
        $user->save();

        return back()->with('status', "Nuevo enlace generado para {$user->email}. El anterior acceso con contraseña queda anulado.");
    }

    public function addOwner(Request $request, Barbershop $barbershop): RedirectResponse
    {
        $data = $request->validate([
            'owner_name' => ['required', 'string', 'max:80', new PersonName],
            'owner_email' => ['required', 'string', 'email:rfc,strict', 'max:254', 'unique:users,email'],
        ]);
        $owner = new User(['name' => $data['owner_name'], 'email' => Str::lower($data['owner_email'])]);
        $owner->barbershop_id = $barbershop->id;
        $owner->role = User::ROLE_OWNER;
        Invitations::prepare($owner);
        $owner->save();

        return back()->with('status', 'Dueño añadido. Envíale su enlace de acceso.');
    }
}
