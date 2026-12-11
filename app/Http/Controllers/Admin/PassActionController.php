<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\StampException;
use App\Http\Controllers\Controller;
use App\Models\LoyaltyPass;
use App\Services\Stamps\StampService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Acciones manuales sobre una tarjeta desde la ficha del cliente.
 * Cada formulario lleva una idempotency_key (UUID) para evitar dobles envíos.
 */
class PassActionController extends Controller
{
    public function __construct(private readonly StampService $stamps) {}

    public function add(Request $request, LoyaltyPass $pass): RedirectResponse
    {
        return $this->run($request, $pass, fn (array $d) => $this->stamps->adjust($pass, $request->user(), 1, $d['note'] ?? null, 'manual:'.$d['idempotency_key']), 'Sello añadido.');
    }

    public function remove(Request $request, LoyaltyPass $pass): RedirectResponse
    {
        return $this->run($request, $pass, fn (array $d) => $this->stamps->adjust($pass, $request->user(), -1, $d['note'] ?? null, 'manual:'.$d['idempotency_key']), 'Sello retirado.');
    }

    public function redeem(Request $request, LoyaltyPass $pass): RedirectResponse
    {
        return $this->run($request, $pass, fn (array $d) => $this->stamps->redeem($pass, $request->user(), 'redeem:'.$d['idempotency_key']), 'Premio canjeado. ¡Nuevo ciclo!');
    }

    private function run(Request $request, LoyaltyPass $pass, callable $action, string $ok): RedirectResponse
    {
        $this->authorize('stamp', $pass);
        $data = $request->validate([
            'idempotency_key' => ['required', 'uuid'],
            'note' => ['nullable', 'string', 'max:200', 'regex:/^[^<>]*$/'],
        ]);
        $pass->load('barbershop');

        try {
            $result = $action($data);
        } catch (StampException $e) {
            return back()->withErrors(['stamp' => $e->getMessage()]);
        }

        return back()->with('status', $result->replayed ? 'Esta acción ya se había registrado.' : $ok);
    }
}
