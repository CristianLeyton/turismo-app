<?php

namespace App\Policies;

use App\Models\ScheduleSpecialTime;
use App\Models\User;

/**
 * Las horas especiales de una fecha tienen un permiso único, separado del de
 * editar horarios, que cambia las horas de todos los días.
 */
class ScheduleSpecialTimePolicy
{
    private const PERMISSION = 'schedules.special_times';

    public function viewAny(User $user): bool
    {
        return $user->can(self::PERMISSION);
    }

    public function view(User $user, ScheduleSpecialTime $specialTime): bool
    {
        return $user->can(self::PERMISSION);
    }

    public function create(User $user): bool
    {
        return $user->can(self::PERMISSION);
    }

    public function update(User $user, ScheduleSpecialTime $specialTime): bool
    {
        return $user->can(self::PERMISSION);
    }

    public function delete(User $user, ScheduleSpecialTime $specialTime): bool
    {
        return $user->can(self::PERMISSION);
    }
}
