<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Se retira la sincronización de calendario del personal (feeds ICS privados y Google Calendar).
 * Elimina las tablas y columnas que guardaban secretos y tokens, y las columnas de sincronización
 * (google_calendar_* en barbershops/users, google_event_id/google_sync_* en bookings).
 * down() recrea la estructura vacía; los datos no se recuperan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('calendar_feeds');
        Schema::dropIfExists('google_calendar_connections');

        if (Schema::hasColumn('bookings', 'google_sync_pending')) {
            Schema::table('bookings', fn (Blueprint $table) => $table->dropIndex('bookings_google_pending_idx'));
        }
        $this->dropExisting('bookings', ['google_event_id', 'google_sync_target', 'google_sync_pending']);
        foreach (['barbershops', 'users'] as $name) {
            $this->dropExisting($name, ['google_calendar_id', 'google_calendar_status', 'google_calendar_error', 'google_calendar_checked_at']);
        }

        $columns = array_values(array_filter(
            ['google_oauth_client_id', 'google_oauth_client_secret'],
            fn (string $c) => Schema::hasColumn('wallet_settings', $c),
        ));
        if ($columns) {
            Schema::table('wallet_settings', fn (Blueprint $table) => $table->dropColumn($columns));
        }
    }

    /** @param  list<string>  $columns */
    private function dropExisting(string $table, array $columns): void
    {
        $columns = array_values(array_filter($columns, fn (string $c) => Schema::hasColumn($table, $c)));
        if ($columns) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn($columns));
        }
    }

    public function down(): void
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
            $table->string('google_event_id', 128)->nullable();
            $table->string('google_sync_target', 255)->nullable();
            $table->boolean('google_sync_pending')->default(false);
            $table->index(['barbershop_id', 'google_sync_pending'], 'bookings_google_pending_idx');
        });

        if (! Schema::hasTable('calendar_feeds')) {
            Schema::create('calendar_feeds', function (Blueprint $table) {
                $table->id();
                $table->foreignId('barbershop_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
                $table->string('token_hash', 64)->unique();
                $table->text('token')->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->timestamps();

                $table->index(['barbershop_id', 'user_id']);
            });
        }

        if (! Schema::hasTable('google_calendar_connections')) {
            Schema::create('google_calendar_connections', function (Blueprint $table) {
                $table->id();
                $table->foreignId('barbershop_id')->unique()->constrained()->cascadeOnDelete();
                $table->foreignId('connected_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('google_email', 190)->nullable();
                $table->string('calendar_id', 255)->default('primary');
                $table->text('access_token')->nullable();
                $table->text('refresh_token')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->boolean('needs_reconnect')->default(false);
                $table->string('last_error', 255)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('wallet_settings', 'google_oauth_client_id')) {
            Schema::table('wallet_settings', function (Blueprint $table) {
                $table->string('google_oauth_client_id', 255)->nullable();
                $table->text('google_oauth_client_secret')->nullable();
            });
        }
    }
};
