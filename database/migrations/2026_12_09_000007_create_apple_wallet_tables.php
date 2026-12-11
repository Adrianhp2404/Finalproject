<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dispositivos registrados por Apple Wallet (web service de PassKit).
     */
    public function up(): void
    {
        Schema::create('apple_devices', function (Blueprint $table) {
            $table->id();
            $table->string('device_id', 128)->unique();
            $table->string('push_token', 128);
            $table->timestamps();
        });

        Schema::create('apple_registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('apple_device_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pass_id')->constrained('passes')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['apple_device_id', 'pass_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('apple_registrations');
        Schema::dropIfExists('apple_devices');
    }
};
