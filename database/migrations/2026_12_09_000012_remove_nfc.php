<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Se retira el NFC: el sistema funciona solo por QR.
 * Solo se borran datos propios del NFC (sesiones de sellado temporales y el secreto de la
 * etiqueta). Las transacciones antiguas con método nfc_tag/web_nfc se conservan tal cual.
 * Reversible: down() recrea la tabla y la columna (con un secreto nuevo por barbería).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('stamp_sessions');

        if (Schema::hasColumn('barbershops', 'nfc_tag_secret')) {
            Schema::table('barbershops', function (Blueprint $table) {
                $table->dropColumn('nfc_tag_secret');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('barbershops', 'nfc_tag_secret')) {
            Schema::table('barbershops', function (Blueprint $table) {
                $table->string('nfc_tag_secret', 64)->nullable()->after('lng');
            });
            DB::table('barbershops')->orderBy('id')->each(function ($shop) {
                DB::table('barbershops')->where('id', $shop->id)->update(['nfc_tag_secret' => Str::lower(Str::random(32))]);
            });
        }

        if (! Schema::hasTable('stamp_sessions')) {
            Schema::create('stamp_sessions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('barbershop_id')->constrained()->cascadeOnDelete();
                $table->foreignId('staff_id')->constrained('users')->cascadeOnDelete();
                $table->timestamp('expires_at');
                $table->boolean('revoked')->default(false);
                $table->timestamps();
                $table->index(['barbershop_id', 'revoked', 'expires_at']);
            });
        }
    }
};
