<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Calendario de Google compartido con la cuenta de servicio de la plataforma (por barbería y por barbero). */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['barbershops', 'users'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('google_calendar_id', 255)->nullable();
                $table->string('google_calendar_status', 20)->nullable();
                $table->string('google_calendar_error', 255)->nullable();
                $table->timestamp('google_calendar_checked_at')->nullable();
            });
        }
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('google_sync_target', 255)->nullable();
            $table->boolean('google_sync_pending')->default(false);
            $table->index(['barbershop_id', 'google_sync_pending'], 'bookings_google_pending_idx');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex('bookings_google_pending_idx');
            $table->dropColumn(['google_sync_target', 'google_sync_pending']);
        });
        foreach (['users', 'barbershops'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn(['google_calendar_id', 'google_calendar_status', 'google_calendar_error', 'google_calendar_checked_at']);
            });
        }
    }
};
