<?php

namespace App\Exceptions;

use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Faltan certificados/credenciales de Apple o Google Wallet en el .env.
 * Se responde 503 con un mensaje claro en lugar de un error genérico.
 */
class WalletNotConfiguredException extends RuntimeException
{
    public function __construct(public readonly string $provider)
    {
        parent::__construct(sprintf(
            '%s Wallet no está configurado en este servidor. Consulta docs/CERTIFICADOS.md.',
            $provider === 'apple' ? 'Apple' : 'Google'
        ));
    }

    public function render(Request $request): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['status' => 'error', 'code' => 'wallet_not_configured', 'message' => $this->getMessage()], 503);
        }

        return response()->view('errors.wallet', ['message' => $this->getMessage()], 503);
    }
}
