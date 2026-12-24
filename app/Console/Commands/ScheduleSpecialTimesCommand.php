<?php

namespace App\Console\Commands;

use App\Models\Schedule;
use App\Models\Ticket;
use App\Services\ScheduleSpecialTimesService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Cambia las horas de un horario en una sola fecha (feriados, vísperas). Ver
 * el cambio OpenSpec `horarios-especiales-por-fecha`.
 */
class ScheduleSpecialTimesCommand extends Command
{
    protected $signature = 'horarios:especiales
                            {fecha : Fecha del viaje (AAAA-MM-DD)}
                            {horario : Id del horario}
                            {--minutos=0 : Minutos que se corre todo el recorrido (negativo = más temprano)}
                            {--parada=* : Hora fija de una parada, p. ej. "Gral. Güemes=14:45" (se puede repetir)}
                            {--simular : Muestra el resultado sin guardar nada}
                            {--deshacer : Vuelve la fecha a las horas habituales}';

    protected $description = 'Cambia las horas de un horario en una fecha puntual, sin tocar los demás días';

    public function handle(ScheduleSpecialTimesService $service): int
    {
        try {
            $date = $this->parseDate((string) $this->argument('fecha'));
            $schedule = Schedule::query()->with('route')->find((int) $this->argument('horario'));

            if (! $schedule) {
                throw new InvalidArgumentException('No existe un horario con ese id.');
            }

            $this->info(sprintf('%s · %s · %s', $schedule->route?->name ?? '—', $schedule->display_name, $date->format('d/m/Y')));

            if ($this->option('deshacer')) {
                return $this->undo($service, $schedule, $date);
            }

            $plan = $service->plan($schedule, $date, $this->parseMinutes(), $this->parseStops());
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->table(['Parada', 'Habitual', 'Ese día'], $plan->map(fn (array $row): array => [$row['name'], $row['before'], $row['after']])->all());

        if (! $this->option('simular')) {
            $service->save($schedule, $date, $plan);
        }

        $this->showPassengers($service->tickets($schedule, $date), $plan);
        $this->info($this->option('simular') ? 'Simulación: no se guardó nada.' : 'Horas especiales guardadas.');

        return self::SUCCESS;
    }

    private function undo(ScheduleSpecialTimesService $service, Schedule $schedule, Carbon $date): int
    {
        if ($this->option('simular')) {
            $this->info('Simulación: no se guardó nada.');

            return self::SUCCESS;
        }

        $deleted = $service->delete($schedule, $date);

        $this->info($deleted === 0
            ? 'Esa fecha no tenía horas especiales.'
            : 'Listo: la fecha volvió a las horas habituales.');

        return self::SUCCESS;
    }

    /**
     * @param  Collection<int, Ticket>  $tickets
     * @param  Collection<int, array{location_id: int, name: string, before: string, after: string}>  $plan
     */
    private function showPassengers(Collection $tickets, Collection $plan): void
    {
        if ($tickets->isEmpty()) {
            $this->line('No hay boletos vendidos para ese viaje.');

            return;
        }

        $times = $plan->pluck('after', 'location_id');

        $this->line("Pasajeros a avisar: {$tickets->count()}");
        $this->table(['Boleto', 'Pasajero', 'Teléfono', 'Sube en', 'Hora nueva'], $tickets->map(fn (Ticket $ticket): array => [
            $ticket->id,
            $ticket->passenger?->full_name ?? '—',
            $ticket->passenger?->phone_number ?: '—',
            $ticket->origin?->name ?? '—',
            $times[$ticket->origin_location_id] ?? '—',
        ])->all());
    }

    private function parseDate(string $value): Carbon
    {
        if (! Carbon::hasFormat($value, 'Y-m-d')) {
            throw new InvalidArgumentException('La fecha no es válida. Usá el formato AAAA-MM-DD.');
        }

        return Carbon::createFromFormat('Y-m-d', $value)->startOfDay();
    }

    private function parseMinutes(): int
    {
        $minutes = filter_var($this->option('minutos'), FILTER_VALIDATE_INT);

        if ($minutes === false) {
            throw new InvalidArgumentException('Los minutos tienen que ser un número entero, p. ej. -150.');
        }

        return $minutes;
    }

    /**
     * @return array<string, string>
     */
    private function parseStops(): array
    {
        $stops = [];

        foreach ((array) $this->option('parada') as $value) {
            [$name, $time] = array_pad(explode('=', (string) $value, 2), 2, '');
            $stops[trim($name)] = trim($time);
        }

        return $stops;
    }
}
