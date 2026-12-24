<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Horas especiales de un horario en una fecha puntual, una por parada.
     * Reemplazan a las habituales solo ese día.
     */
    public function up(): void
    {
        Schema::create('schedule_special_times', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->foreignId('schedule_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->time('time');
            $table->timestamps();

            $table->unique(['date', 'schedule_id', 'location_id'], 'schedule_special_times_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_special_times');
    }
};
