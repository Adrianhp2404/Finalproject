<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\PasswordRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Aceptación de la invitación: el dueño/barbero elige su contraseña.
 */
class InvitationController extends Controller
{
    public function show(User $user): View|RedirectResponse
    {
        if (! $user->hasPendingInvitation()) {
            return redirect()->route('login')->with('status', 'Esta invitación ya se usó. Entra con tu email y contraseña.');
        }

        return view('auth.invitation', ['user' => $user, 'action' => request()->fullUrl()]);
    }

    public function store(Request $request, User $user): RedirectResponse
    {
        if (! $user->hasPendingInvitation()) {
            return redirect()->route('login')->with('status', 'Esta invitación ya se usó.');
        }

        $data = $request->validate([
            'password' => [...PasswordRules::strong(), 'confirmed'],
        ]);

        $user->forceFill([
            'password' => $data['password'],
            'invited_at' => null,
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();

        Auth::login($user, true);
        $request->session()->regenerate();
        $request->session()->put('auth.password_confirmed_at', time());

        return redirect()->route('dashboard')->with('status', '¡Bienvenido! Ya puedes gestionar tu barbería.');
    }
}
