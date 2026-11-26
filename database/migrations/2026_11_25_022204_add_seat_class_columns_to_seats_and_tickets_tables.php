<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Clase de cada asiento y clase registrada en cada boleto. Todo nullable y
 * sin backfill: los asientos existentes quedan "Normal" y los boletos ya
 * vendidos sin clase registrada, así que ningún precio ni total cambia.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seats', function (Blueprint $table) {
            $table->foreignId('seat_class_id')->nullable()->after('position')
                ->constrained('seat_classes')->nullOnDelete();
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->foreignId('seat_class_id')->nullable()->after('child_insurance')
                ->constrained('seat_classes')->nullOnDelete();
            $table->string('seat_class_name', 40)->nullable()->after('seat_class_id')
                ->comment('Nombre de la clase al emitir; null = vendido sin clase registrada');
            $table->unsignedInteger('seat_class_price')->nullable()->after('seat_class_name')
                ->comment('Precio de la clase sin seguro, solo con precio fijo');
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('seat_class_id');
            $table->dropColumn(['seat_class_name', 'seat_class_price']);
        });

        Schema::table('seats', function (Blueprint $table) {
            $table->dropConstrainedForeignId('seat_class_id');
        });
    }
};
