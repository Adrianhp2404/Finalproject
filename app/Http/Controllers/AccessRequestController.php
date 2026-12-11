<?php

namespace App\Http\Controllers;

use App\Models\AccessRequest;
use App\Rules\PersonName;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Formulario "Quiero BarberPass" de la portada: llega al panel de empresa. */
class AccessRequestController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        // Honeypot: un bot rellena el campo oculto; se responde igual para no darle pistas.
        if (filled($request->input('website'))) {
            return redirect()->to(route('home').'#solicitud')->with('requested', true);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', new PersonName],
            'shop_name' => ['required', 'string', 'max:80', 'regex:/^[\pL\pM\pN][\pL\pM\pN\s\'’.,&\-]*$/u'],
            'city' => ['nullable', 'string', 'max:80', 'regex:/^[\pL\pM][\pL\pM\s\'’.\-]*$/u'],
            'contact' => ['required', 'string', 'max:120', 'regex:/^([^@\s]+@[^@\s]+\.[^@\s]+|\+?[\d\s().-]{9,20})$/'],
            'message' => ['nullable', 'string', 'max:500'],
            'consent' => ['accepted'],
        ], [
            'contact.regex' => 'Escribe un teléfono o un email válido.',
            'consent.accepted' => 'Necesitamos tu permiso para contactarte.',
        ]);

        AccessRequest::create($data);

        return redirect()->to(route('home').'#solicitud')->with('requested', true);
    }
}
