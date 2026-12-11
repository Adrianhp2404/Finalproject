<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /** Cierra la sesión en todos los demás móviles y ordenadores (también «mantener sesión»). */
    public function logoutOtherDevices(Request $request): RedirectResponse
    {
        $request->validateWithBag('logoutOthers', [
            'password' => ['required', 'current_password'],
        ], ['password.current_password' => 'La contraseña no es correcta.']);

        Auth::logoutOtherDevices($request->input('password'));
        // La contraseña se vuelve a cifrar: las sesiones y cookies «mantener sesión» de los otros
        // dispositivos llevan el hash antiguo y AuthenticateSession las cierra.
        $request->session()->put('auth.password_confirmed_at', time());

        return Redirect::route('profile.edit')->with('status', 'Sesión cerrada en todos los demás dispositivos.');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
