<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sesiones temporales de sellado para la etiqueta NFC del mostrador.
     */
    public function up(): void
    {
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

    public function down(): void
    {
        Schema::dropIfExists('stamp_sessions');
    }
};
