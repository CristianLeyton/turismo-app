<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Clase de asiento del catálogo ("Planta alta", "Planta baja", ...). La
 * clase base "Normal" no es una fila: un asiento sin clase es "Normal".
 */
class SeatClass extends Model
{
    /** @use HasFactory<\Database\Factories\SeatClassFactory> */
    use HasFactory;

    /** Nombre de la clase base, la de los asientos sin clase. */
    public const BASE_NAME = 'Normal';

    public const NAME_MIN_LENGTH = 2;

    public const NAME_MAX_LENGTH = 40;

    protected $fillable = [
        'name',
        'color',
    ];

    public function seats(): HasMany
    {
        return $this->hasMany(Seat::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }
}
