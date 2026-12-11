<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Libro de movimientos de sellos (auditoría + idempotencia).
     */
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pass_id')->constrained('passes')->cascadeOnDelete();
            $table->foreignId('barbershop_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);   // stamp | adjust | redeem | referral_bonus
            $table->string('method', 20); // scanner | nfc_tag | web_nfc | manual | referral
            $table->smallInteger('delta');
            $table->foreignId('staff_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 200)->nullable();
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['barbershop_id', 'type', 'created_at']);
            $table->index(['pass_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
