<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Panel de empresa: administradores de la plataforma y barberías suspendibles.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_platform_admin')->default(false)->after('role');
            $table->timestamp('invited_at')->nullable()->after('is_platform_admin');
        });

        Schema::table('barbershops', function (Blueprint $table) {
            $table->timestamp('suspended_at')->nullable()->after('nfc_tag_secret');
        });

        // Credenciales de Wallet de la plataforma (una sola fila). Los secretos
        // se guardan cifrados con APP_KEY (cast "encrypted").
        Schema::create('wallet_settings', function (Blueprint $table) {
            $table->id();
            $table->string('apple_team_id', 20)->nullable();
            $table->string('apple_pass_type_id', 120)->nullable();
            $table->text('apple_certificate')->nullable();
            $table->text('apple_private_key')->nullable();
            $table->timestamp('apple_certificate_expires_at')->nullable();
            $table->boolean('apple_sandbox')->default(false);
            $table->string('google_issuer_id', 40)->nullable();
            $table->text('google_service_account')->nullable();
            $table->string('google_client_email')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_settings');
        Schema::table('barbershops', fn (Blueprint $t) => $t->dropColumn('suspended_at'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['is_platform_admin', 'invited_at']));
    }
};
