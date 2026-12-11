<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Teléfonos guardados antes de la regla «9 números sin +34»: +34XXXXXXXXX, 34XXXXXXXXX o
 * 0034XXXXXXXXX pasan a XXXXXXXXX. Si ya existe ese número en la misma barbería, se deja
 * como estaba (nunca se borra ni se fusiona ningún cliente).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('customers')->whereNotNull('phone')->orderBy('id')->each(function ($c) {
            $digits = preg_replace('/\D+/', '', (string) $c->phone);
            if (preg_match('/^(?:0034|34)([6789]\d{8})$/', $digits, $m)) {
                $digits = $m[1];
            }
            if ($digits === $c->phone || ! preg_match('/^[6789]\d{8}$/', $digits)) {
                return;
            }
            $taken = DB::table('customers')->where('barbershop_id', $c->barbershop_id)->where('phone', $digits)->where('id', '!=', $c->id)->exists();
            if (! $taken) {
                DB::table('customers')->where('id', $c->id)->update(['phone' => $digits]);
            }
        });
    }

    public function down(): void
    {
        // Sin vuelta atrás necesaria: el formato de 9 números sigue siendo válido.
    }
};
