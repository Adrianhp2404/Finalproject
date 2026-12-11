<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sellos de invitación que no cabían (tarjeta llena): se suman al canjear el premio. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('passes', function (Blueprint $table) {
            $table->unsignedInteger('pending_referral_stamps')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('passes', function (Blueprint $table) {
            $table->dropColumn('pending_referral_stamps');
        });
    }
};
