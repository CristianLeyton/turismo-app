<?php

namespace App\Support;

use App\Models\Schedule;
use App\Models\ScheduleSpecialTime;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Horas especiales cargadas, leídas una sola vez por request: los listados
 * preguntan por cada viaje y no deben sumar una consulta por fila.
 *
 * Se registra como `scoped` en AppServiceProvider y se vacía cuando se guarda
 * o elimina una hora especial.
 */
class SpecialTimes
{
    /** @var array<string, array<int, array<int, string>>>|null fecha => horario => localidad => H:i:s */
    private ?array $times = null;

    /** @var array<int, array{first: ?int, last: ?int}> */
    private array $endLocations = [];

    /**
     * @return array<int, string> localidad => H:i:s
     */
    public function for(int $scheduleId, CarbonInterface|string $date): array
    {
        return $this->all()[Carbon::parse($date)->format('Y-m-d')][$scheduleId] ?? [];
    }

    /**
     * Localidades donde empieza y termina el recorrido del horario.
     *
     * @return array{first: ?int, last: ?int}
     */
    public function endLocations(Schedule $schedule): array
    {
        return $this->endLocations[(int) $schedule->getKey()] ??= [
            'first' => $schedule->route?->firstStop()?->location_id,
            'last' => $schedule->route?->lastStop()?->location_id,
        ];
    }

    public function flush(): void
    {
        $this->times = null;
        $this->endLocations = [];
    }

    /**
     * @return array<string, array<int, array<int, string>>>
     */
    private function all(): array
    {
        if ($this->times !== null) {
            return $this->times;
        }

        $this->times = [];

        foreach (ScheduleSpecialTime::query()->get() as $specialTime) {
            $date = $specialTime->date->format('Y-m-d');
            $this->times[$date][$specialTime->schedule_id][$specialTime->location_id] = $specialTime->time;
        }

        return $this->times;
    }
}
