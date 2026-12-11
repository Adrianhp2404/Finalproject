<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Barberías (inquilinos de la plataforma, marca blanca).
     */
    public function up(): void
    {
        Schema::create('barbershops', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique();
            $table->string('name', 80);
            $table->string('logo_path')->nullable();
            $table->string('icon_path')->nullable();
            $table->string('bg_color', 7)->default('#1F1A17');
            $table->string('fg_color', 7)->default('#F5EFE6');
            $table->string('accent_color', 7)->default('#C8A165');
            $table->unsignedTinyInteger('stamps_required')->default(10);
            $table->string('reward_text', 80)->default('Corte de pelo gratis');
            $table->unsignedSmallInteger('cooldown_hours')->default(12);
            $table->unsignedTinyInteger('referral_bonus')->default(1);
            $table->unsignedSmallInteger('reminder_days')->default(21);
            $table->string('address', 160)->nullable();
            $table->string('maps_url', 500)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('booking_url', 500)->nullable();
            $table->text('hours')->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->string('nfc_tag_secret', 64);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('barbershops');
    }
};
