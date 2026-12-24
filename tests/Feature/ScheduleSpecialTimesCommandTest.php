<?php

namespace Tests\Feature;

use App\Models\Schedule;
use App\Models\ScheduleSpecialTime;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Comando `horarios:especiales`: carga, simulación, deshacer y rechazos
 * (spec special-times).
 */
class ScheduleSpecialTimesCommandTest extends TestCase
{
    use CreatesSpecialTimesRoutes, RefreshDatabase;

    private const DATE = '2026-12-31';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-24 10:00:00'));
    }

    public function test_carga_los_dos_servicios_del_31(): void
    {
        $tartagal = $this->saltaTartagal();
        $oran = $this->saltaOran();

        $this->assertSame(0, $this->run31($tartagal, -150, '14:45'));
        $this->assertSame(0, $this->run31($oran, -180, '15:45'));

        $this->assertSame(
            ['Salta' => '14:00', 'Gral. Güemes' => '14:45', 'Pichanal' => '18:40', 'Embarcación' => '19:10', 'Tartagal' => '21:00'],
            $this->times($tartagal),
        );
        $this->assertSame(
            ['Salta' => '15:00', 'Gral. Güemes' => '15:45', 'Pichanal' => '19:15', 'Orán' => '20:00'],
            $this->times($oran),
        );
    }

    public function test_repetir_la_carga_no_corre_las_horas_otra_vez(): void
    {
        $schedule = $this->saltaTartagal();

        $this->run31($schedule, -150, '14:45');
        $first = $this->times($schedule);
        $this->run31($schedule, -150, '14:45');

        $this->assertSame($first, $this->times($schedule));
        $this->assertSame(5, ScheduleSpecialTime::count());
    }

    public function test_simular_muestra_el_resultado_y_los_pasajeros_sin_guardar(): void
    {
        $schedule = $this->saltaTartagal();
        $ticket = $this->createTicket($this->createTrip($schedule, self::DATE), 'Gral. Güemes', 'Tartagal');
        $this->createTicket($this->createTrip($schedule, '2026-12-30'), 'Salta', 'Tartagal');

        $this->assertSame(0, $this->run31($schedule, -150, '14:45', ['--simular' => true]));
        $output = Artisan::output();

        $this->assertStringContainsString('17:20', $output);
        $this->assertStringContainsString('Pasajeros a avisar: 1', $output);
        $this->assertMatchesRegularExpression("/{$ticket->id} .*3875550001 .*Gral\. Güemes .*14:45/u", $output);
        $this->assertStringContainsString('no se guardó nada', $output);
        $this->assertSame(0, ScheduleSpecialTime::count());
    }

    public function test_deshacer_vuelve_ese_horario_a_las_horas_habituales(): void
    {
        $tartagal = $this->saltaTartagal();
        $oran = $this->saltaOran();
        $this->run31($tartagal, -150, '14:45');
        $this->run31($oran, -180, '15:45');

        $this->artisan('horarios:especiales', ['fecha' => self::DATE, 'horario' => $tartagal->id, '--deshacer' => true])->assertSuccessful();

        $this->assertSame('16:30', $tartagal->fresh()->forDate(self::DATE)->formatted_departure_time);
        $this->assertSame('15:00', $oran->fresh()->forDate(self::DATE)->formatted_departure_time);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    #[DataProvider('rejectedLoads')]
    public function test_rechaza_cargas_invalidas_sin_guardar_nada(array $arguments, string $message): void
    {
        $schedule = $this->saltaTartagal();

        $this->artisan('horarios:especiales', ['fecha' => self::DATE, 'horario' => $schedule->id, ...$arguments])
            ->expectsOutputToContain($message)
            ->assertFailed();

        $this->assertSame(0, ScheduleSpecialTime::count());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function rejectedLoads(): array
    {
        return [
            'fecha pasada' => [['fecha' => '2026-12-23', '--minutos' => '-150'], 'anterior a hoy'],
            'fecha inválida' => [['fecha' => '31/12/2026', '--minutos' => '-150'], 'La fecha no es válida'],
            'horario inexistente' => [['horario' => 9999, '--minutos' => '-150'], 'No existe un horario'],
            'parada ajena' => [['--parada' => ['Ledesma=15:00']], '"Ledesma" no es de este recorrido'],
            'hora inválida' => [['--parada' => ['Salta=25:00']], 'no es válida'],
            'fuera de orden' => [['--minutos' => '-150', '--parada' => ['Gral. Güemes=13:30']], 'tiene que ser posterior a Salta'],
            'sin cambios' => [[], 'Indicá cuántos minutos'],
            'minutos inválidos' => [['--minutos' => 'dos'], 'número entero'],
            'pasa al día siguiente' => [['--minutos' => '60'], 'día siguiente'],
        ];
    }

    public function test_rechaza_una_salida_que_pasaria_al_dia_anterior(): void
    {
        $schedule = $this->createSchedule('Tartagal - Salta', '00:05', '06:30', ['Tartagal' => 0, 'Salta' => 385]);

        $this->artisan('horarios:especiales', ['fecha' => self::DATE, 'horario' => $schedule->id, '--minutos' => '-60'])
            ->expectsOutputToContain('Tartagal pasaría al día anterior')
            ->assertFailed();

        $this->assertSame(0, ScheduleSpecialTime::count());
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function run31(Schedule $schedule, int $minutes, string $guemes, array $options = []): int
    {
        return Artisan::call('horarios:especiales', [
            'fecha' => self::DATE,
            'horario' => $schedule->id,
            '--minutos' => (string) $minutes,
            '--parada' => ["Gral. Güemes={$guemes}"],
            ...$options,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function times(Schedule $schedule): array
    {
        return ScheduleSpecialTime::query()
            ->where('schedule_id', $schedule->id)
            ->whereDate('date', self::DATE)
            ->with('location')
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (ScheduleSpecialTime $time): array => [$time->location->name => substr($time->time, 0, 5)])
            ->all();
    }
}
