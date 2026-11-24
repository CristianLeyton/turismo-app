<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Precio que tenía un boleto antes de que el comando `tickets:repartir-precios`
 * repartiera su pasaje entre la ida y la vuelta. Solo agrega la columna: no
 * toca ningún boleto. Queda en null en todo lo que el reparto no modifica.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->decimal('price_before_split', 10, 2)->nullable()->after('child_insurance');
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropColumn('price_before_split');
        });
    }
};
