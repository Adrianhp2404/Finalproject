<?php

namespace App\Http\Controllers\Admin\Booking;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Service;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Catálogo de servicios reservables (solo dueño). */
class ServiceController extends Controller
{
    public function index(Request $request): View
    {
        $shop = $request->user()->barbershop;
        $this->authorize('update', $shop);

        return view('admin.booking.services', [
            'shop' => $shop,
            'services' => $shop->services()->orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $shop = $request->user()->barbershop;
        $this->authorize('update', $shop);
        $shop->services()->create($this->data($request));

        return back()->with('status', 'Servicio añadido. Asígnalo a los barberos en «Equipo» para que se pueda reservar.');
    }

    public function update(Request $request, Service $service): RedirectResponse
    {
        $this->owned($request, $service);
        $service->update($this->data($request));

        return back()->with('status', 'Servicio guardado.');
    }

    public function destroy(Request $request, Service $service): RedirectResponse
    {
        $this->owned($request, $service);
        $hasFuture = Booking::where('service_id', $service->id)->where('status', Booking::STATUS_CONFIRMED)
            ->where('starts_at', '>', now())->exists();
        if ($hasFuture) {
            return back()->withErrors(['service' => 'Hay citas futuras con este servicio. Desactívalo para que no se pueda reservar, o cancela esas citas antes.']);
        }
        $service->delete();

        return back()->with('status', 'Servicio eliminado.');
    }

    private function owned(Request $request, Service $service): void
    {
        $shop = $request->user()->barbershop;
        $this->authorize('update', $shop);
        abort_unless($service->barbershop_id === $shop->id, 404);
    }

    /** @return array<string, mixed> */
    private function data(Request $request): array
    {
        $request->merge(['price' => trim((string) $request->input('price'))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', 'regex:/^[^<>]*$/'],
            'description' => ['nullable', 'string', 'max:200', 'regex:/^[^<>]*$/'],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:480', 'multiple_of:5'],
            'price' => ['nullable', 'string', 'regex:/^\d{1,4}([.,]\d{1,2})?$/'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ], [
            'name.required' => 'Escribe el nombre del servicio.',
            'duration_minutes.multiple_of' => 'La duración debe ser múltiplo de 5 minutos.',
            'duration_minutes.*' => 'La duración debe estar entre 5 y 480 minutos, en múltiplos de 5.',
            'price.regex' => 'El precio debe ser un importe como 12 o 12,50.',
        ]);

        return [
            'name' => $data['name'],
            'description' => ($data['description'] ?? '') ?: null,
            'duration_minutes' => (int) $data['duration_minutes'],
            'price_cents' => ($data['price'] ?? '') === '' ? null : (int) round((float) str_replace(',', '.', $data['price']) * 100),
            'active' => $request->boolean('active'),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ];
    }
}
