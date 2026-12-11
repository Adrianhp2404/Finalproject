<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo de reservas de citas. Todas las fechas y horas se guardan en UTC;
 * solo los horarios semanales (HH:MM) y los cierres por día (fecha) son «locales»
 * y se interpretan en la zona horaria de la barbería (barbershops.booking_timezone).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('barbershops', function (Blueprint $table) {
            // Interruptor de la plataforma (no lo toca el dueño).
            $table->boolean('booking_enabled')->default(false);
            $table->unsignedSmallInteger('booking_min_notice')->default(120);       // minutos
            $table->unsignedSmallInteger('booking_max_days')->default(60);
            $table->unsignedTinyInteger('booking_slot_interval')->default(15);      // 15 o 30
            $table->unsignedTinyInteger('booking_buffer')->default(0);              // minutos entre citas
            $table->boolean('booking_allow_choose_staff')->default(true);
            $table->unsignedSmallInteger('booking_cancel_hours')->default(2);
            $table->string('booking_timezone', 64)->default('Europe/Madrid');
            $table->unsignedTinyInteger('booking_max_active_per_phone')->default(3);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('accepts_bookings')->default(false);
        });

        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('barbershop_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('description', 200)->nullable();
            $table->unsignedSmallInteger('duration_minutes');
            $table->unsignedInteger('price_cents')->nullable();
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['barbershop_id', 'active', 'sort_order']);
        });

        Schema::create('service_user', function (Blueprint $table) {
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['service_id', 'user_id']);
        });

        // weekday: ISO-8601 (1 = lunes … 7 = domingo). Horas locales "HH:MM".
        Schema::create('staff_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('barbershop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday');
            $table->string('start_time', 5);
            $table->string('end_time', 5);
            $table->timestamps();

            $table->index(['user_id', 'weekday']);
        });

        Schema::create('staff_time_off', function (Blueprint $table) {
            $table->id();
            $table->foreignId('barbershop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->dateTime('starts_at');   // UTC
            $table->dateTime('ends_at');     // UTC
            $table->string('note', 120)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'starts_at']);
        });

        Schema::create('shop_closures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('barbershop_id')->constrained()->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('note', 120)->nullable();
            $table->timestamps();

            $table->index(['barbershop_id', 'starts_on']);
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('barbershop_id')->constrained()->cascadeOnDelete();
            // Si se borra el servicio o el miembro, la cita queda como histórico (hay snapshots).
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('staff_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('customer_name', 60);
            $table->string('customer_phone', 20)->nullable();
            $table->string('customer_email', 120)->nullable();
            $table->dateTime('starts_at');   // UTC
            $table->dateTime('ends_at');     // UTC
            $table->unsignedSmallInteger('duration_minutes');
            $table->string('service_name', 80);
            $table->unsignedInteger('price_cents')->nullable();
            $table->string('status', 12)->default('confirmed'); // confirmed|cancelled|completed|no_show
            $table->string('source', 10)->default('online');    // online|panel
            $table->string('manage_token', 64)->unique();
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('notes', 500)->nullable();
            $table->string('google_event_id', 128)->nullable(); // fase 2
            $table->unsignedInteger('sequence')->default(0);    // fase 2 (ICS)
            $table->timestamps();

            // Por qué NO es único (staff_id, starts_at): un índice parcial «solo citas no canceladas»
            // no es portable entre MariaDB y SQLite, y uno total impediría reservar de nuevo un hueco
            // cancelado. La exclusión de solapes (con margen entre citas) se garantiza en
            // BookingService con una transacción que bloquea la fila del barbero (SELECT … FOR UPDATE)
            // y vuelve a comprobar el solape. Estos índices solo aceleran las consultas de huecos/agenda.
            $table->index(['staff_id', 'starts_at']);
            $table->index(['barbershop_id', 'starts_at']);
            $table->index(['barbershop_id', 'customer_phone']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('shop_closures');
        Schema::dropIfExists('staff_time_off');
        Schema::dropIfExists('staff_schedules');
        Schema::dropIfExists('service_user');
        Schema::dropIfExists('services');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('accepts_bookings');
        });
        Schema::table('barbershops', function (Blueprint $table) {
            $table->dropColumn([
                'booking_enabled', 'booking_min_notice', 'booking_max_days', 'booking_slot_interval', 'booking_buffer',
                'booking_allow_choose_staff', 'booking_cancel_hours', 'booking_timezone', 'booking_max_active_per_phone',
            ]);
        });
    }
};
