<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('passes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('barbershop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->unique()->constrained()->cascadeOnDelete();
            $table->char('public_id', 32)->unique();
            $table->unsignedTinyInteger('stamps')->default(0);
            $table->unsignedInteger('total_stamps')->default(0);
            $table->unsignedInteger('rewards_redeemed')->default(0);
            $table->timestamp('last_stamp_at')->nullable();
            $table->timestamp('last_reminder_at')->nullable();
            $table->string('referral_code', 12)->unique();
            $table->foreignId('referred_by')->nullable()->constrained('passes')->nullOnDelete();
            $table->string('message', 200)->nullable();
            $table->timestamp('message_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->index(['barbershop_id', 'stamps']);
            $table->index('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('passes');
    }
};
