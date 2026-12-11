<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Barbershop;
use App\Models\Booking;
use App\Models\User;
use App\Rules\PersonName;
use App\Support\Invitations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Gestión del equipo por parte de los dueños: invitar dueños o barberos, cambiar roles y eliminar.
 * Una barbería nunca se queda sin dueño.
 */
class StaffController extends Controller
{
    private const ROLES = [User::ROLE_OWNER, User::ROLE_BARBER];

    public function index(Request $request): View
    {
        $shop = $request->user()->barbershop;
        $this->authorize('update', $shop);

        return view('admin.staff', [
            'shop' => $shop,
            'users' => $shop->users()->orderByRaw("role = 'owner' desc")->orderBy('name')->get(),
            'ownerCount' => $this->ownerCount($shop),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $shop = $request->user()->barbershop;
        $this->authorize('update', $shop);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', new PersonName],
            'email' => ['required', 'string', 'email:rfc,strict', 'max:254', 'unique:users,email'],
            // Sin rol indicado se invita como barbero (lo más restrictivo).
            'role' => ['sometimes', 'string', Rule::in(self::ROLES)],
        ], [
            'email.unique' => 'No se puede invitar a ese email. Prueba con otro.',
            'role.in' => 'Elige «Dueño» o «Barbero».',
        ]);

        $user = new User(['name' => $data['name'], 'email' => Str::lower($data['email'])]);
        $user->barbershop_id = $shop->id;
        $user->role = $data['role'] ?? User::ROLE_BARBER;
        Invitations::prepare($user);
        $user->save();
        $this->audit($request, 'invitar', $user);

        $label = $user->isOwner() ? 'Dueño' : 'Barbero';

        return back()->with('status', "{$label} añadido. Envíale su enlace de acceso (junto a su nombre).");
    }

    public function updateRole(Request $request, User $user): RedirectResponse
    {
        $shop = $this->member($request, $user);
        $data = $request->validate(['role' => ['required', 'string', Rule::in(self::ROLES)]], ['role.in' => 'Elige «Dueño» o «Barbero».']);

        if ($data['role'] === $user->role) {
            return back();
        }

        $blocked = DB::transaction(function () use ($shop, $user, $data) {
            // Bloquea a los dueños para que dos cambios a la vez no dejen la barbería sin ninguno.
            $owners = $shop->users()->where('role', User::ROLE_OWNER)->lockForUpdate()->count();
            if ($user->isOwner() && $data['role'] !== User::ROLE_OWNER && $owners <= 1) {
                return true;
            }
            $user->role = $data['role'];
            $user->save();

            return false;
        });

        if ($blocked) {
            return back()->withErrors(['team' => 'La barbería necesita al menos un dueño. Nombra antes a otro dueño.']);
        }
        $this->audit($request, 'cambiar_rol', $user);

        $label = $user->isOwner() ? 'dueño' : 'barbero';

        return $user->is($request->user()) && ! $user->isOwner()
            ? redirect()->route('admin.dashboard')->with('status', 'Ahora eres barbero: ya no puedes gestionar el equipo.')
            : back()->with('status', "{$user->name} ahora es {$label}.");
    }

    public function reinvite(Request $request, User $user): RedirectResponse
    {
        $this->member($request, $user);
        abort_if($user->is($request->user()), 403, 'No puedes anular tu propio acceso.');
        Invitations::prepare($user);
        $user->save();
        $this->audit($request, 'nuevo_enlace', $user);

        return back()->with('status', "Nuevo enlace de acceso para {$user->name}.");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $shop = $this->member($request, $user);
        abort_if($user->is($request->user()), 403, 'No puedes eliminarte a ti mismo.');

        // Sus citas futuras no pueden desaparecer en silencio: hay que moverlas o cancelarlas antes.
        $future = Booking::where('staff_id', $user->id)->where('status', Booking::STATUS_CONFIRMED)->where('starts_at', '>', now())->count();
        if ($future > 0) {
            return back()->withErrors(['team' => "{$user->name} tiene {$future} cita(s) futura(s). Muévelas a otro barbero o cancélalas en la agenda antes de eliminarlo."]);
        }

        $blocked = DB::transaction(function () use ($shop, $user) {
            $owners = $shop->users()->where('role', User::ROLE_OWNER)->lockForUpdate()->count();
            if ($user->isOwner() && $owners <= 1) {
                return true;
            }
            $user->delete();

            return false;
        });

        if ($blocked) {
            return back()->withErrors(['team' => 'No puedes eliminar al único dueño.']);
        }
        $this->audit($request, 'eliminar', $user);

        return back()->with('status', 'Miembro eliminado del equipo.');
    }

    /** El miembro debe ser de la barbería del dueño (y no un administrador de la plataforma). */
    private function member(Request $request, User $user): Barbershop
    {
        $shop = $request->user()->barbershop;
        $this->authorize('update', $shop);
        abort_unless($user->barbershop_id === $shop->id && ! $user->isPlatformAdmin(), 404);

        return $shop;
    }

    private function ownerCount(Barbershop $shop): int
    {
        return $shop->users()->where('role', User::ROLE_OWNER)->count();
    }

    /** Registro de la acción solo con ids y rol (sin nombres ni emails). */
    private function audit(Request $request, string $action, User $target): void
    {
        Log::info('Equipo: '.$action, [
            'barbershop_id' => $request->user()->barbershop_id,
            'by' => $request->user()->id,
            'user' => $target->id,
            'role' => $target->role,
        ]);
    }
}
