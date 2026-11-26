<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo de clases de asiento ("Planta alta", "Planta baja", ...). La
 * clase base "Normal" no es una fila: un asiento sin clase es "Normal" y
 * cobra el "Precio del boleto" del período.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seat_classes', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40)->unique();
            $table->string('color', 7)->comment('Hex #rrggbb');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seat_classes');
    }
};
