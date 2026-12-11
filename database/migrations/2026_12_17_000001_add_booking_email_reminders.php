<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Recordatorios de cita por correo: marca de envío, baja del cliente y token del cron externo. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->timestamp('reminder_sent_at')->nullable();
            $table->boolean('reminder_opt_out')->default(false);
            $table->index(['status', 'starts_at', 'reminder_sent_at'], 'bookings_reminder_idx');
        });
        Schema::table('wallet_settings', function (Blueprint $table) {
            $table->text('cron_token')->nullable(); // cifrado con APP_KEY
        });
    }

    public function down(): void
    {
        Schema::table('wallet_settings', function (Blueprint $table) {
            $table->dropColumn('cron_token');
        });
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex('bookings_reminder_idx');
            $table->dropColumn(['reminder_sent_at', 'reminder_opt_out']);
        });
    }
};
