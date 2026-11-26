<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Borra el tipo de asiento (normal/especial/discapacitado), que ninguna
 * pantalla ni regla leía. En producción todos los asientos eran "normal",
 * así que el down() lo recrea igual que antes sin perder información.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seats', function (Blueprint $table) {
            $table->dropColumn('seat_type');
        });
    }

    public function down(): void
    {
        Schema::table('seats', function (Blueprint $table) {
            $table->string('seat_type', 20)->default('normal')->after('position')->comment('normal, special, disabled');
        });
    }
};
