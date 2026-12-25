<?php

namespace App\Exceptions;

use InvalidArgumentException;

/**
 * Hora especial rechazada por una parada puntual: la pantalla muestra el
 * mensaje debajo de esa parada y el comando lo imprime como los demás.
 */
class SpecialTimeException extends InvalidArgumentException
{
    public function __construct(string $message, public readonly int $locationId)
    {
        parent::__construct($message);
    }
}
