<?php

namespace App\Services;

use App\Exceptions\SpecialTimeException;
use App\Models\RouteStop;
use App\Models\Schedule;
use App\Models\ScheduleSpecialTime;
use App\Models\Ticket;
use App\Support\SpecialTimes;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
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
    public const NOTHING_CHANGES = 'Todas las horas son las habituales. Cambiá la hora de alguna parada.';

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
        $this->ensureNotPast($date);

        if ($shiftMinutes === 0 && $fixedTimes === []) {
            throw new InvalidArgumentException('Indicá cuántos minutos se corre el recorrido o la hora de alguna parada.');
        }

        $schedule = $schedule->forDate(null);
        $stops = $this->routeStops($schedule);

        return $this->rows($schedule, $stops, $this->fixedMinutesByLocation($stops, $fixedTimes), $shiftMinutes);
    }

    /**
     * Horas que quedarían en la fecha si cada parada sale a la hora indicada.
     * Valida todo el recorrido y devuelve solo las paradas que cambian: las
     * demás tienen que seguir con la habitual, sin quedar como especiales.
     *
     * @param  array<int, string|null>  $times  Localidad => hora H:i.
     * @return Collection<int, array{location_id: int, name: string, before: string, after: string}>
     */
    public function planFromTimes(Schedule $schedule, CarbonInterface|string $date, array $times): Collection
    {
        $this->ensureNotPast($date);

        $schedule = $schedule->forDate(null);
        $stops = $this->routeStops($schedule);
        $minutes = [];

        foreach ($stops as $stop) {
            if (filled($times[$stop->location_id] ?? null)) {
                $minutes[(int) $stop->location_id] = $this->parseTime((string) $times[$stop->location_id], (string) $stop->location?->name);
            }
        }

        $changes = $this->rows($schedule, $stops, $minutes)
            ->filter(fn (array $row): bool => $row['before'] !== $row['after'])
            ->values();

        if ($changes->isEmpty()) {
            throw new SpecialTimeException(self::NOTHING_CHANGES, (int) $stops->first()->location_id);
        }

        return $changes;
    }

    /**
     * Paradas del horario con su hora habitual y la que rige en la fecha.
     *
     * `ticket_arrival` es la llegada que muestra el boleto cuando no coincide
     * con la hora calculada de la última parada, o null.
     *
     * @return Collection<int, array{location_id: int, name: string, habitual: string, current: string, ticket_arrival: ?string}>
     */
    public function stops(Schedule $schedule, CarbonInterface|string|null $date = null): Collection
    {
        $schedule = $schedule->forDate(null);
        $dated = $schedule->forDate($date);
        $stops = $this->routeStops($schedule);

        return $stops->map(function (RouteStop $stop, int $index) use ($schedule, $dated, $stops): array {
            $isLast = $index === $stops->count() - 1;
            $habitual = $this->format($this->habitualMinutes($schedule, $stop, $isLast));
            $ticketArrival = $isLast ? $stop->getArrivalTimeForSchedule($schedule)?->format('H:i') : null;

            return [
                'location_id' => (int) $stop->location_id,
                'name' => $stop->location?->name ?? 'Parada '.($index + 1),
                'habitual' => $habitual,
                'current' => $dated->specialTimeFor((int) $stop->location_id)?->format('H:i') ?? $habitual,
                'ticket_arrival' => $ticketArrival === $habitual ? null : $ticketArrival,
            ];
        });
    }

    /**
     * Mueve las demás paradas lo mismo que se movió la salida, sin perder las
     * correcciones ya hechas. Si alguna cambiaría de día no mueve ninguna.
     *
     * @param  Collection<int, array{location_id: int, name: string}>  $stops  Paradas de stops(), en orden.
     * @param  array<int, string|null>  $times  Localidad => hora H:i, con la salida nueva.
     * @param  string  $previousDeparture  Salida con la que se calcularon las demás horas.
     * @return array<int, string|null>
     */
    public function moveWithDeparture(Collection $stops, array $times, string $previousDeparture): array
    {
        $origin = $stops->first();
        $departure = (string) ($times[$origin['location_id']] ?? '');
        $minutes = $this->parseTime($departure, $origin['name']) - $this->parseTime($previousDeparture, $origin['name']);

        foreach ($stops->skip(1) as $stop) {
            $time = $times[$stop['location_id']] ?? null;

            if (blank($time)) {
                continue;
            }

            $moved = $this->parseTime($time, $stop['name']) + $minutes;

            if ($moved < 0 || $moved >= self::MINUTES_PER_DAY) {
                throw new SpecialTimeException(sprintf(
                    'No se movieron las demás paradas: %s pasaría al día %s. Revisá esta hora o cambiá las demás a mano.',
                    $stop['name'],
                    $moved < 0 ? 'anterior' : 'siguiente',
                ), $origin['location_id']);
            }

            $times[$stop['location_id']] = $this->format($moved);
        }

        return $times;
    }

    /**
     * Guarda las horas de plan() o planFromTimes() y reemplaza las que hubiera
     * para esa fecha. Conserva los registros de las paradas que siguen: así el
     * listado que otra persona tiene abierto no queda apuntando a una fila borrada.
     *
     * @param  Collection<int, array{location_id: int, name: string, before: string, after: string}>  $plan
     */
    public function save(Schedule $schedule, CarbonInterface|string $date, Collection $plan): void
    {
        DB::transaction(function () use ($schedule, $date, $plan): void {
            $saved = $this->specialTimes($schedule, $date)->get()->keyBy('location_id');

            $this->specialTimes($schedule, $date)->whereNotIn('location_id', $plan->pluck('location_id'))->delete();

            $plan->each(fn (array $row) => ($saved[$row['location_id']] ?? new ScheduleSpecialTime)->fill([
                'date' => Carbon::parse($date)->format('Y-m-d'),
                'schedule_id' => $schedule->getKey(),
                'location_id' => $row['location_id'],
                'time' => $row['after'].':00',
            ])->save());
        });

        app(SpecialTimes::class)->flush();
    }

    /**
     * Vuelve la fecha a las horas habituales. Devuelve cuántas paradas tenían
     * hora especial.
     */
    public function delete(Schedule $schedule, CarbonInterface|string $date): int
    {
        $deleted = $this->specialTimes($schedule, $date)->delete();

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
            ->with(['passenger', 'origin', 'destination', 'sale.user'])
            ->orderBy('id')
            ->get();
    }

    /**
     * @return Builder<ScheduleSpecialTime>
     */
    private function specialTimes(Schedule $schedule, CarbonInterface|string $date): Builder
    {
        return ScheduleSpecialTime::query()
            ->where('schedule_id', $schedule->getKey())
            ->whereDate('date', Carbon::parse($date)->format('Y-m-d'));
    }

    private function ensureNotPast(CarbonInterface|string $date): void
    {
        if (Carbon::parse($date)->startOfDay()->lt(today())) {
            throw new InvalidArgumentException('La fecha es anterior a hoy.');
        }
    }

    /**
     * @return Collection<int, RouteStop>
     */
    private function routeStops(Schedule $schedule): Collection
    {
        $stops = $schedule->route?->stops()->with('location')->get()->unique('location_id')->values() ?? collect();

        if ($stops->isEmpty()) {
            throw new InvalidArgumentException('El horario no tiene paradas.');
        }

        return $stops;
    }

    /**
     * Hora de antes y de después de cada parada. Rechaza las que cambian de
     * día y las que no avanzan respecto de la parada anterior.
     *
     * @param  Collection<int, RouteStop>  $stops
     * @param  array<int, int>  $fixedMinutes  Localidad => minutos desde las 00:00.
     * @return Collection<int, array{location_id: int, name: string, before: string, after: string}>
     */
    private function rows(Schedule $schedule, Collection $stops, array $fixedMinutes, int $shiftMinutes = 0): Collection
    {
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
                throw new SpecialTimeException(sprintf(
                    '%s pasaría al día %s: una hora especial no puede cambiar de día.',
                    $name,
                    $newDay < $day ? 'anterior' : 'siguiente',
                ), (int) $stop->location_id);
            }

            if ($previous !== null && $after <= $previous['minutes']) {
                throw new SpecialTimeException(sprintf(
                    '%s (%s) tiene que ser posterior a %s (%s).',
                    $name,
                    $this->format($after),
                    $previous['name'],
                    $this->format($previous['minutes']),
                ), (int) $stop->location_id);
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

            $minutes[(int) $stop->location_id] = $this->parseTime($time, (string) $name);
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

    private function parseTime(string $time, string $name): int
    {
        if (! preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $time, $parts)) {
            throw new InvalidArgumentException("La hora \"{$time}\" de {$name} no es válida. Usá el formato HH:MM.");
        }

        return (int) $parts[1] * 60 + (int) $parts[2];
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
