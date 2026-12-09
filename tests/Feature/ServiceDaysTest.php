<?php

namespace Tests\Feature;

use App\Models\Bus;
use App\Models\Location;
use App\Models\Route;
use App\Models\RouteStop;
use App\Models\Setting;
use App\Support\ServiceDays;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regla de días de servicio (App\Support\ServiceDays) y su configuración
 * en Setting.
 */
class ServiceDaysTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::flushCache();
    }

    protected function tearDown(): void
    {
        Setting::flushCache();

        parent::tearDown();
    }

    // ====================== Setting ======================

    public function test_sin_configuracion_guardada_rige_la_configuracion_inicial(): void
    {
        $this->assertSame([1, 2, 3, 4, 5, 6], Setting::serviceWeekdays());
        $this->assertSame(
            [['date' => '2026-09-13', 'has_service' => true, 'reason' => null, 'route_ids' => []]],
            Setting::serviceExceptions(),
        );
    }

    public function test_con_configuracion_guardada_devuelve_lo_guardado(): void
    {
        Setting::set(Setting::SERVICE_WEEKDAYS, json_encode([7, 1, 1, 9]));
        Setting::set(Setting::SERVICE_EXCEPTIONS, json_encode([
            ['date' => '2026-12-25', 'has_service' => false, 'reason' => 'Navidad'],
        ]));

        $this->assertSame([1, 7], Setting::serviceWeekdays());
        $this->assertSame(
            [['date' => '2026-12-25', 'has_service' => false, 'reason' => 'Navidad', 'route_ids' => []]],
            Setting::serviceExceptions(),
        );
    }

    public function test_listas_vacias_guardadas_no_vuelven_al_default(): void
    {
        Setting::set(Setting::SERVICE_WEEKDAYS, '[]');
        Setting::set(Setting::SERVICE_EXCEPTIONS, '[]');

        $this->assertSame([], Setting::serviceWeekdays());
        $this->assertSame([], Setting::serviceExceptions());
    }

    // ====================== Regla ======================

    public function test_dia_de_la_semana_con_servicio_sin_excepcion(): void
    {
        $this->assertTrue(ServiceDays::hasService('2026-11-16'));
    }

    public function test_configuracion_inicial_domingos_sin_servicio_salvo_el_13_de_septiembre(): void
    {
        $this->assertFalse(ServiceDays::hasService('2026-09-06'));
        $this->assertTrue(ServiceDays::hasService('2026-09-13'));
        $this->assertFalse(ServiceDays::hasService('2026-09-20'));
        $this->assertTrue(ServiceDays::hasService('2026-09-19'));
    }

    public function test_excepcion_con_servicio_habilita_un_dia_sin_servicio(): void
    {
        $this->saveExceptions([['date' => '2026-11-22', 'has_service' => true, 'reason' => null]]);

        $this->assertTrue(ServiceDays::hasService('2026-11-22'));
    }

    public function test_excepcion_sin_servicio_bloquea_un_dia_con_servicio(): void
    {
        $this->saveExceptions([['date' => '2026-12-25', 'has_service' => false, 'reason' => 'Navidad']]);

        $this->assertFalse(ServiceDays::hasService('2026-12-25'));
        $this->assertSame('Navidad', ServiceDays::exceptionFor('2026-12-25')['reason']);
    }

    public function test_excepcion_repetida_gana_la_ultima(): void
    {
        $this->saveExceptions([
            ['date' => '2026-12-25', 'has_service' => false, 'reason' => null],
            ['date' => '2026-12-25', 'has_service' => true, 'reason' => null],
        ]);

        $this->assertTrue(ServiceDays::hasService('2026-12-25'));
    }

    public function test_fechas_deshabilitadas_en_un_rango(): void
    {
        $this->saveExceptions([['date' => '2026-12-25', 'has_service' => false, 'reason' => null]]);

        $disabled = ServiceDays::disabledDatesBetween(Carbon::parse('2026-12-20'), Carbon::parse('2026-12-27'));

        $this->assertSame(['2026-12-20', '2026-12-25', '2026-12-27'], $disabled);
    }

    public function test_motivo_de_bloqueo_menciona_fecha_y_motivo(): void
    {
        $this->saveExceptions([['date' => '2026-12-25', 'has_service' => false, 'reason' => 'Navidad']]);

        $this->assertNull(ServiceDays::blockReason('2026-12-24'));
        $this->assertNull(ServiceDays::blockReason(null));
        $this->assertStringContainsString('25/12/2026 es un día sin servicio (Navidad)', ServiceDays::blockReason('2026-12-25'));
    }

    // ====================== Por ruta ======================

    public function test_excepcion_guardada_sin_rutas_se_lee_para_todas_las_rutas(): void
    {
        $this->saveExceptions([['date' => '2026-12-25', 'has_service' => false, 'reason' => 'Navidad']]);

        $this->assertSame([], Setting::serviceExceptions()[0]['route_ids']);
    }

    public function test_las_rutas_guardadas_se_leen_como_enteros_sin_repetir(): void
    {
        $this->saveExceptions([['date' => '2026-12-25', 'has_service' => false, 'reason' => null, 'route_ids' => ['3', 1, 3, 'x']]]);

        $this->assertSame([1, 3], Setting::serviceExceptions()[0]['route_ids']);
    }

    public function test_excepcion_sin_servicio_para_una_ruta_no_bloquea_la_otra(): void
    {
        [$ida, $vuelta] = $this->makeOppositeRoutes();
        $this->saveExceptions([['date' => '2026-12-24', 'has_service' => false, 'reason' => null, 'route_ids' => [$ida->id]]]);

        $this->assertFalse(ServiceDays::hasService('2026-12-24', $ida->id));
        $this->assertTrue(ServiceDays::hasService('2026-12-24', $vuelta->id));
        $this->assertTrue(ServiceDays::hasService('2026-12-24'), 'Sin ruta solo aplican las excepciones para todas las rutas.');
    }

    public function test_excepcion_con_servicio_para_una_ruta_habilita_solo_esa(): void
    {
        [$ida, $vuelta] = $this->makeOppositeRoutes();
        $this->saveExceptions([['date' => '2026-12-20', 'has_service' => true, 'reason' => null, 'route_ids' => [$vuelta->id]]]);

        $this->assertTrue(ServiceDays::hasService('2026-12-20', $vuelta->id));
        $this->assertFalse(ServiceDays::hasService('2026-12-20', $ida->id));
        $this->assertFalse(ServiceDays::hasService('2026-12-20'));
    }

    public function test_excepcion_para_todas_las_rutas_aplica_a_cada_ruta(): void
    {
        [$ida, $vuelta] = $this->makeOppositeRoutes();
        $this->saveExceptions([['date' => '2026-12-25', 'has_service' => false, 'reason' => null]]);

        $this->assertFalse(ServiceDays::hasService('2026-12-25', $ida->id));
        $this->assertFalse(ServiceDays::hasService('2026-12-25', $vuelta->id));
    }

    public function test_un_conjunto_de_rutas_tiene_servicio_si_alguna_lo_tiene(): void
    {
        [$ida, $vuelta] = $this->makeOppositeRoutes();
        $this->saveExceptions([['date' => '2026-12-24', 'has_service' => false, 'reason' => null, 'route_ids' => [$ida->id]]]);

        $this->assertFalse(ServiceDays::hasServiceForAnyRoute('2026-12-24', [$ida->id]));
        $this->assertTrue(ServiceDays::hasServiceForAnyRoute('2026-12-24', [$ida->id, $vuelta->id]));
        $this->assertTrue(ServiceDays::hasServiceForAnyRoute('2026-12-24', []));
    }

    public function test_rutas_de_un_tramo_respetan_el_sentido(): void
    {
        [$ida, $vuelta, $oran, $salta] = $this->makeOppositeRoutes();

        $this->assertSame([$ida->id], ServiceDays::routeIdsForSegment($oran->id, $salta->id));
        $this->assertSame([$vuelta->id], ServiceDays::routeIdsForSegment($salta->id, $oran->id));
    }

    public function test_rutas_de_un_tramo_se_filtran_por_colectivo(): void
    {
        [$ida, , $oran, $salta] = $this->makeOppositeRoutes();
        $otherBus = Bus::create(['name' => 'Otro', 'plate' => 'OTR111', 'seat_count' => 4, 'floors' => 1]);

        $this->assertSame([$ida->id], ServiceDays::routeIdsForSegment($oran->id, $salta->id, [$ida->bus_id]));
        $this->assertSame([], ServiceDays::routeIdsForSegment($oran->id, $salta->id, [$otherBus->id]));
    }

    public function test_sin_tramo_elegido_se_evaluan_todas_las_rutas_activas(): void
    {
        [$ida, $vuelta] = $this->makeOppositeRoutes();
        Route::create(['name' => 'Inactiva', 'bus_id' => $ida->bus_id, 'is_active' => false]);

        $this->assertEqualsCanonicalizing([$ida->id, $vuelta->id], ServiceDays::routeIdsForSegment(null, null));
    }

    public function test_fechas_deshabilitadas_por_ruta(): void
    {
        [$ida, $vuelta] = $this->makeOppositeRoutes();
        $this->saveExceptions([['date' => '2026-12-24', 'has_service' => false, 'reason' => null, 'route_ids' => [$ida->id]]]);
        $from = Carbon::parse('2026-12-21');
        $to = Carbon::parse('2026-12-27');

        $this->assertSame(['2026-12-24', '2026-12-27'], ServiceDays::disabledDatesBetween($from, $to, [$ida->id]));
        $this->assertSame(['2026-12-27'], ServiceDays::disabledDatesBetween($from, $to, [$vuelta->id]));
        $this->assertSame(['2026-12-27'], ServiceDays::disabledDatesBetween($from, $to, [$ida->id, $vuelta->id]));
        $this->assertSame(['2026-12-27'], ServiceDays::disabledDatesBetween($from, $to));
    }

    public function test_motivo_de_bloqueo_nombra_la_ruta_bloqueada(): void
    {
        [$ida, $vuelta] = $this->makeOppositeRoutes();
        $this->saveExceptions([['date' => '2026-12-24', 'has_service' => false, 'reason' => 'Mantenimiento', 'route_ids' => [$ida->id]]]);

        $this->assertSame(
            'El 24/12/2026 es un día sin servicio para Orán - Salta (Mantenimiento). Elegí otra fecha.',
            ServiceDays::blockReason('2026-12-24', routeIds: [$ida->id]),
        );
        $this->assertNull(ServiceDays::blockReason('2026-12-24', routeIds: [$vuelta->id]));
        $this->assertNull(ServiceDays::blockReason('2026-12-24'));
    }

    public function test_motivo_de_bloqueo_global_no_nombra_rutas(): void
    {
        [$ida] = $this->makeOppositeRoutes();
        $this->saveExceptions([['date' => '2026-12-25', 'has_service' => false, 'reason' => 'Navidad']]);

        $this->assertSame(
            'El 25/12/2026 es un día sin servicio (Navidad). Elegí otra fecha.',
            ServiceDays::blockReason('2026-12-25', routeIds: [$ida->id]),
        );
    }

    public function test_dia_de_la_semana_sin_servicio_no_toma_el_motivo_de_otra_ruta(): void
    {
        [$ida, $vuelta] = $this->makeOppositeRoutes();
        $this->saveExceptions([['date' => '2026-12-20', 'has_service' => true, 'reason' => 'Especial', 'route_ids' => [$vuelta->id]]]);

        $this->assertSame(
            'El 20/12/2026 es un día sin servicio. Elegí otra fecha.',
            ServiceDays::blockReason('2026-12-20', routeIds: [$ida->id]),
        );
    }

    public function test_aviso_con_permiso_nombra_la_ruta(): void
    {
        [$ida] = $this->makeOppositeRoutes();
        $this->saveExceptions([['date' => '2026-12-24', 'has_service' => false, 'reason' => 'Mantenimiento', 'route_ids' => [$ida->id]]]);

        $this->assertStringContainsString(
            'El 24/12/2026 es un día sin servicio para Orán - Salta (Mantenimiento).',
            ServiceDays::warning('2026-12-24', [$ida->id]),
        );
    }

    /**
     * @param  list<array{date: string, has_service: bool, reason: ?string, route_ids?: list<mixed>}>  $exceptions
     */
    private function saveExceptions(array $exceptions): void
    {
        Setting::set(Setting::SERVICE_EXCEPTIONS, json_encode($exceptions));
    }

    /**
     * Ida "Orán - Salta" y vuelta "Salta - Orán" en el mismo colectivo.
     *
     * @return array{0: Route, 1: Route, 2: Location, 3: Location}
     */
    private function makeOppositeRoutes(): array
    {
        $oran = Location::create(['name' => 'Orán', 'is_active' => true]);
        $salta = Location::create(['name' => 'Salta', 'is_active' => true]);
        $bus = Bus::create(['name' => 'Linea', 'plate' => 'LIN111', 'seat_count' => 4, 'floors' => 1]);

        $ida = Route::create(['name' => 'Orán - Salta', 'bus_id' => $bus->id, 'is_active' => true]);
        RouteStop::create(['route_id' => $ida->id, 'location_id' => $oran->id, 'stop_order' => 1]);
        RouteStop::create(['route_id' => $ida->id, 'location_id' => $salta->id, 'stop_order' => 2]);

        $vuelta = Route::create(['name' => 'Salta - Orán', 'bus_id' => $bus->id, 'is_active' => true]);
        RouteStop::create(['route_id' => $vuelta->id, 'location_id' => $salta->id, 'stop_order' => 1]);
        RouteStop::create(['route_id' => $vuelta->id, 'location_id' => $oran->id, 'stop_order' => 2]);

        return [$ida, $vuelta, $oran, $salta];
    }
}
