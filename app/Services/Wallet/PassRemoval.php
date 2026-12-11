<?php

namespace App\Services\Wallet;

use App\Models\Barbershop;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\LoyaltyPass;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Borrado definitivo (derecho de supresión): cliente o barbería completa.
 * Antes de borrar, marca los pases de Google Wallet como caducados (si Google está configurado).
 * Apple: al borrar el pase se borran sus registros de dispositivos (cascade) y el servicio web
 * deja de servirlo, así que la tarjeta deja de actualizarse.
 */
class PassRemoval
{
    public function __construct(private GoogleWalletService $google) {}

    public function deleteCustomer(Customer $customer): void
    {
        $customer->loadMissing('pass.barbershop', 'pass.customer');
        if ($customer->pass) {
            $this->expireInGoogle([$customer->pass]);
        }

        DB::transaction(function () use ($customer) {
            // RGPD: las citas se conservan para la agenda, pero sin datos personales.
            Booking::where('customer_id', $customer->id)->update([
                'customer_id' => null, 'customer_name' => 'Cliente eliminado',
                'customer_phone' => null, 'customer_email' => null, 'notes' => null,
            ]);
            $customer->delete();
        }); // pase, movimientos y registros Apple por cascade

        Log::info('Cliente eliminado (supresión).', ['barbershop_id' => $customer->barbershop_id, 'customer_id' => $customer->id]);
    }

    public function deleteBarbershop(Barbershop $shop): void
    {
        $passes = $shop->passes()->with('barbershop', 'customer')->get();
        $this->expireInGoogle($passes->all());

        // Nunca borrar cuentas de administrador de la plataforma que estuvieran ligadas a la barbería.
        $shop->users()->where('is_platform_admin', true)->update(['barbershop_id' => null]);

        $files = array_filter([$shop->logo_path, $shop->icon_path]);
        DB::transaction(fn () => $shop->delete()); // clientes, pases, movimientos y cuentas del equipo por cascade
        Storage::disk('local')->delete($files);

        Log::info('Barbería eliminada.', ['barbershop_id' => $shop->id, 'passes' => count($passes)]);
    }

    /** @param  array<LoyaltyPass>  $passes */
    private function expireInGoogle(array $passes): void
    {
        if (! $this->google->isConfigured()) {
            return;
        }
        foreach ($passes as $pass) {
            try {
                $this->google->expireObject($pass);
            } catch (Throwable $e) {
                // No bloquear el borrado por un fallo de Google; queda constancia sin datos personales.
                Log::warning('No se pudo caducar el pase en Google Wallet.', ['pass_id' => $pass->id, 'error' => $e->getMessage()]);
            }
        }
    }
}
