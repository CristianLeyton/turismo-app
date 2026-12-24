<?php

namespace App\Services;

use App\Models\RouteStop;
use App\Models\Schedule;
use App\Models\ScheduleSpecialTime;
use App\Models\Ticket;
use App\Support\SpecialTimes;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Carga y deshace las horas especiales de un horario en una fecha.
 *
 * Siempre calcula desde las horas habituales: repetir una carga da el mismo
 * resultado. Rechaza con InvalidArgumentException (mensaje para el usuario).
 */
class ScheduleSpecialTimesService
{
    private const MINUTES_PER_DAY = 1440;

    /**
     * Horas que quedarían en la fecha, sin guardar nada.
     *
     * @param  int  $shiftMinutes  Minutos que se corre todo el recorrido (negativo = más temprano).
     * @param  array<string, string>  $fixedTimes  Nombre de parada => hora H:i.
     * @return Collection<int, array{location_id: int, name: string, before: string, after: string}>
     */
    public function plan(Schedule $schedule, CarbonInterface|string $date, int $shiftMinutes = 0, array $fixedTimes = []): Collection
    {
        if (Carbon::parse($date)->startOfDay()->lt(today())) {
            throw new InvalidArgumentException('La fecha es anterior a hoy.');
        }

        if ($shiftMinutes === 0 && $fixedTimes === []) {
            throw new InvalidArgumentException('Indicá cuántos minutos se corre el recorrido o la hora de alguna parada.');
        }

        $schedule = $schedule->forDate(null);
        $stops = $schedule->route?->stops()->with('location')->get()->unique('location_id')->values() ?? collect();

        if ($stops->isEmpty()) {
            throw new InvalidArgumentException('El horario no tiene paradas.');
        }

        $fixedMinutes = $this->fixedMinutesByLocation($stops, $fixedTimes);
        $previous = null;

        return $stops->map(function (RouteStop $stop, int $index) use ($schedule, $stops, $shiftMinutes, $fixedMinutes, &$previous): array {
            $name = $stop->location?->name ?? 'Parada '.($index + 1);
            $before = $this->habitualMinutes($schedule, $stop, $index === $stops->count() - 1);
            $day = intdiv($before, self::MINUTES_PER_DAY);

            $after = array_key_exists($stop->location_id, $fixedMinutes)
                ? $day * self::MINUTES_PER_DAY + $fixedMinutes[$stop->location_id]
                : $before + $shiftMinutes;

            $newDay = (int) floor($after / self::MINUTES_PER_DAY);

            if ($newDay !== $day) {
                throw new InvalidArgumentException(sprintf(
                    '%s pasaría al día %s: una hora especial no puede cambiar de día.',
                    $name,
                    $newDay < $day ? 'anterior' : 'siguiente',
                ));
            }

            if ($previous !== null && $after <= $previous['minutes']) {
                throw new InvalidArgumentException(sprintf(
                    '%s (%s) tiene que ser posterior a %s (%s).',
                    $name,
                    $this->format($after),
                    $previous['name'],
                    $this->format($previous['minutes']),
                ));
            }

            $previous = ['name' => $name, 'minutes' => $after];

            return [
                'location_id' => (int) $stop->location_id,
                'name' => $name,
                'before' => $this->format($before),
                'after' => $this->format($after),
            ];
        });
    }

    /**
     * Guarda las horas de plan() y reemplaza las que hubiera para esa fecha.
     *
     * @param  Collection<int, array{location_id: int, name: string, before: string, after: string}>  $plan
     */
    public function save(Schedule $schedule, CarbonInterface|string $date, Collection $plan): void
    {
        DB::transaction(function () use ($schedule, $date, $plan): void {
            $this->delete($schedule, $date);

            $plan->each(fn (array $row) => ScheduleSpecialTime::query()->create([
                'date' => Carbon::parse($date)->format('Y-m-d'),
                'schedule_id' => $schedule->getKey(),
                'location_id' => $row['location_id'],
                'time' => $row['after'].':00',
            ]));
        });
    }

    /**
     * Vuelve la fecha a las horas habituales. Devuelve cuántas paradas tenían
     * hora especial.
     */
    public function delete(Schedule $schedule, CarbonInterface|string $date): int
    {
        $deleted = ScheduleSpecialTime::query()
            ->where('schedule_id', $schedule->getKey())
            ->whereDate('date', Carbon::parse($date)->format('Y-m-d'))
            ->delete();

        app(SpecialTimes::class)->flush();

        return $deleted;
    }

    /**
     * Boletos vigentes de los viajes de ese horario en la fecha.
     *
     * @return Collection<int, Ticket>
     */
    public function tickets(Schedule $schedule, CarbonInterface|string $date): Collection
    {
        return Ticket::query()
            ->whereHas('trip', fn ($trip) => $trip
                ->where('schedule_id', $schedule->getKey())
                ->whereDate('trip_date', Carbon::parse($date)->format('Y-m-d')))
            ->with(['passenger', 'origin', 'destination'])
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  Collection<int, RouteStop>  $stops
     * @param  array<string, string>  $fixedTimes
     * @return array<int, int> localidad => minutos desde las 00:00
     */
    private function fixedMinutesByLocation(Collection $stops, array $fixedTimes): array
    {
        $minutes = [];

        foreach ($fixedTimes as $name => $time) {
            $stop = $stops->first(fn (RouteStop $stop): bool => $this->normalize((string) $stop->location?->name) === $this->normalize((string) $name));

            if (! $stop) {
                throw new InvalidArgumentException("La parada \"{$name}\" no es de este recorrido.");
            }

            if (! preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $time, $parts)) {
                throw new InvalidArgumentException("La hora \"{$time}\" de {$name} no es válida. Usá el formato HH:MM.");
            }

            $minutes[(int) $stop->location_id] = (int) $parts[1] * 60 + (int) $parts[2];
        }

        return $minutes;
    }

    /**
     * Hora habitual de la parada, en minutos desde las 00:00 del día del viaje.
     */
    private function habitualMinutes(Schedule $schedule, RouteStop $stop, bool $isLast): int
    {
        $departure = $this->minutesOfDay($schedule->departure_time);
        $offset = $stop->departure_offset_minutes ?? $stop->arrival_offset_minutes;

        if ($offset === null && $isLast && $schedule->arrival_time) {
            $arrival = $this->minutesOfDay($schedule->arrival_time);

            return $arrival > $departure ? $arrival : $arrival + self::MINUTES_PER_DAY;
        }

        return $departure + (int) $offset;
    }

    private function minutesOfDay(CarbonInterface $time): int
    {
        return $time->hour * 60 + $time->minute;
    }

    private function format(int $minutes): string
    {
        $minutes %= self::MINUTES_PER_DAY;

        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    private function normalize(string $name): string
    {
        return Str::of($name)->ascii()->lower()->squish()->toString();
    }
}
