<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\InvalidPassTokenException;
use App\Exceptions\StampException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ScanRequest;
use App\Models\LoyaltyPass;
use App\Services\PassTokenService;
use App\Services\Stamps\StampService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Modo escáner del barbero (cámara).
 *  - QR dinámico (tarjeta web): sella al instante. Un solo uso por ventana.
 *  - QR estático (Apple/Google Wallet): pide confirmación.
 */
class ScannerController extends Controller
{
    public function show(Request $request): View
    {
        $shop = $request->user()->barbershop;

        return view('admin.scanner', [
            'shop' => $shop,
        ]);
    }

    public function scan(ScanRequest $request, PassTokenService $tokens, StampService $stamps): JsonResponse
    {
        try {
            $parsed = $tokens->parse($request->validated('token'));
        } catch (InvalidPassTokenException $e) {
            return response()->json([
                'status' => 'error',
                'code' => $e->reason === 'expired' ? 'expired_token' : 'invalid_token',
                'message' => $e->reason === 'expired' ? 'El QR ha caducado: pide al cliente que lo actualice.' : 'Este QR no es una tarjeta válida.',
            ], 422);
        }

        $pass = LoyaltyPass::with('barbershop', 'customer')->where('public_id', $parsed['public_id'])->first();
        if (! $pass) {
            return response()->json(['status' => 'error', 'code' => 'not_found', 'message' => 'Tarjeta no encontrada.'], 404);
        }
        if ($request->user()->cannot('stamp', $pass)) {
            return response()->json(['status' => 'error', 'code' => 'other_shop', 'message' => 'Esta tarjeta pertenece a otra barbería.'], 403);
        }

        $info = [
            'customer' => $pass->customer->name,
            'stamps' => $pass->stamps,
            'required' => $pass->barbershop->stamps_required,
            'complete' => $pass->isComplete(),
            'customer_url' => route('admin.customers.show', $pass->customer_id),
            'redeem_url' => route('admin.passes.redeem', $pass),
        ];

        if ($parsed['static'] && ! $request->boolean('confirm')) {
            return response()->json(['status' => 'needs_confirmation', 'message' => 'QR fijo de Wallet: confirma que el cliente está delante.'] + $info);
        }

        $method = $request->validated('method') ?? 'scanner';
        $key = $parsed['static']
            ? 'confirm:'.$request->validated('idempotency_key')
            : "scan:{$pass->id}:{$parsed['window']}";

        try {
            $result = $stamps->stamp($pass, $request->user(), $method, $key);
        } catch (StampException $e) {
            return response()->json($e->toArray() + $info, 409);
        }

        return response()->json($result->toArray() + $info);
    }
}
