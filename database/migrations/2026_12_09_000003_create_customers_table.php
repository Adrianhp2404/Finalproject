<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('barbershop_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('phone', 20)->nullable();
            $table->string('email', 120)->nullable();
            $table->timestamp('consent_at')->nullable();
            $table->timestamps();

            // Un mismo teléfono/email solo puede tener una tarjeta por barbería.
            $table->unique(['barbershop_id', 'phone']);
            $table->unique(['barbershop_id', 'email']);
            $table->index(['barbershop_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
