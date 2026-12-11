<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Cliente OAuth de Google de la plataforma (sincronización con Google Calendar). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wallet_settings', function (Blueprint $table) {
            $table->string('google_oauth_client_id', 255)->nullable();
            $table->text('google_oauth_client_secret')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('wallet_settings', function (Blueprint $table) {
            $table->dropColumn(['google_oauth_client_id', 'google_oauth_client_secret']);
        });
    }
};
