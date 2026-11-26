<?php

namespace App\Policies;

use App\Models\SeatClass;
use App\Models\User;

/**
 * Las clases de asiento se manejan con el mismo permiso que el diseñador de
 * asientos (editar colectivos): quien pinta los asientos administra el
 * catálogo. No hay un permiso propio.
 */
class SeatClassPolicy
{
    private const PERMISSION = 'buses.update';

    public function viewAny(User $user): bool
    {
        return $user->can(self::PERMISSION);
    }

    public function view(User $user, SeatClass $seatClass): bool
    {
        return $user->can(self::PERMISSION);
    }

    public function create(User $user): bool
    {
        return $user->can(self::PERMISSION);
    }

    public function update(User $user, SeatClass $seatClass): bool
    {
        return $user->can(self::PERMISSION);
    }

    public function delete(User $user, SeatClass $seatClass): bool
    {
        return $user->can(self::PERMISSION);
    }
}
