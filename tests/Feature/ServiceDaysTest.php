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

    // ====================== Días por ruta ======================

    public function test_sin_dias_por_ruta_guardados_no_hay_rutas_configuradas(): void
    {
        $this->assertSame([], Setting::routeWeekdays());
    }

    public function test_dias_por_ruta_se_leen_normalizados_y_descartan_lo_invalido(): void
    {
        Setting::set(Setting::ROUTE_WEEKDAYS, json_encode([
            ['route_id' => '5', 'weekdays' => [5, '2', 2, 9, 'x']],
            ['route_id' => 3, 'weekdays' => []],
            ['route_id' => 0, 'weekdays' => [1]],
            ['route_id' => 7],
            'basura',
        ]));

        $this->assertSame([3 => [], 5 => [2, 5]], Setting::routeWeekdays());
    }

    public function test_dias_por_ruta_con_json_invalido_no_configura_rutas(): void
    {
        Setting::set(Setting::ROUTE_WEEKDAYS, 'no es json');

        $this->assertSame([], Setting::routeWeekdays());
    }

    public function test_ruta_configurada_usa_sus_dias_y_la_otra_los_dias_por_defecto(): void
    {
        [$ida, $vuelta] = $this->makeOppositeRoutes();
        $this->saveRouteWeekdays([$ida->id => [2, 5]]);

        $this->assertFalse(ServiceDays::hasService('2026-12-23', $ida->id), 'El miércoles no está entre los días de la ida.');
        $this->assertTrue(ServiceDays::hasService('2026-12-22', $ida->id));
        $this->assertTrue(ServiceDays::hasService('2026-12-23', $vuelta->id), 'La vuelta sigue con los días por defecto.');
        $this->assertTrue(ServiceDays::hasService('2026-12-23'), 'Sin ruta rigen los días por defecto.');
    }

    public function test_ruta_sin_dias_solo_tiene_servicio_con_una_excepcion_con_servicio(): void
    {
        [$ida, $vuelta] = $this->makeOppositeRoutes();
        $this->saveRouteWeekdays([$ida->id => []]);
        $this->saveExceptions([['date' => '2026-12-21', 'has_service' => true, 'reason' => null, 'route_ids' => [$ida->id]]]);

        $this->assertTrue(ServiceDays::hasService('2026-12-21', $ida->id));
        $this->assertFalse(ServiceDays::hasService('2026-12-22', $ida->id));
        $this->assertFalse(ServiceDays::hasService('2026-12-26', $ida->id));
        $this->assertTrue(ServiceDays::hasService('2026-12-22', $vuelta->id));
    }

    public function test_excepcion_sin_servicio_manda_sobre_los_dias_de_la_ruta(): void
    {
        [$ida] = $this->makeOppositeRoutes();
        $this->saveRouteWeekdays([$ida->id => [2, 5]]);
        $this->saveExceptions([['date' => '2026-12-25', 'has_service' => false, 'reason' => 'Navidad']]);

        $this->assertFalse(ServiceDays::hasService('2026-12-25', $ida->id));
    }

    public function test_ruta_nueva_usa_los_dias_por_defecto(): void
    {
        [$ida] = $this->makeOppositeRoutes();
        Setting::set(Setting::SERVICE_WEEKDAYS, json_encode([2, 3, 4, 5, 6]));
        $this->saveRouteWeekdays([$ida->id => [2, 5]]);
        $nueva = Route::create(['name' => 'Nueva', 'bus_id' => $ida->bus_id, 'is_active' => true]);

        $this->assertTrue(ServiceDays::hasService('2026-12-23', $nueva->id));
        $this->assertFalse(ServiceDays::hasService('2026-12-21', $nueva->id));
    }

    public function test_un_tramo_con_una_ruta_configurada_y_otra_no_tiene_servicio_si_alguna_lo_tiene(): void
    {
        [$ida] = $this->makeOppositeRoutes();
        $refuerzo = Route::create(['name' => 'Orán - Salta (Refuerzo)', 'bus_id' => $ida->bus_id, 'is_active' => true]);
        $this->saveRouteWeekdays([$refuerzo->id => [], $ida->id => [2, 5]]);

        $this->assertFalse(ServiceDays::hasServiceForAnyRoute('2026-12-23', [$ida->id, $refuerzo->id]));

        $this->saveRouteWeekdays([$refuerzo->id => [3], $ida->id => [2, 5]]);

        $this->assertTrue(ServiceDays::hasServiceForAnyRoute('2026-12-23', [$ida->id, $refuerzo->id]));
    }

    public function test_fechas_deshabilitadas_con_dias_por_ruta(): void
    {
        [$ida, $vuelta] = $this->makeOppositeRoutes();
        $this->saveRouteWeekdays([$ida->id => [2, 5], $vuelta->id => [3, 6]]);
        $from = Carbon::parse('2026-12-21');
        $to = Carbon::parse('2026-12-27');

        $this->assertSame(
            ['2026-12-21', '2026-12-23', '2026-12-24', '2026-12-26', '2026-12-27'],
            ServiceDays::disabledDatesBetween($from, $to, [$ida->id]),
        );
        $this->assertSame(
            ['2026-12-21', '2026-12-24', '2026-12-27'],
            ServiceDays::disabledDatesBetween($from, $to, [$ida->id, $vuelta->id]),
        );
        $this->assertSame(['2026-12-27'], ServiceDays::disabledDatesBetween($from, $to), 'Sin rutas rigen los días por defecto.');
    }

    // ====================== Varias excepciones por fecha ======================

    public function test_el_mismo_dia_una_ruta_bloqueada_y_otra_habilitada(): void
    {
        [$ida, , $oran, $salta] = $this->makeOppositeRoutes();
        $refuerzo = $this->makeRoute('Orán - Salta (Refuerzo)', $oran, $salta);
        $this->saveRouteWeekdays([$ida->id => [2, 5], $refuerzo->id => []]);
        $this->saveExceptions([
            ['date' => '2026-12-22', 'has_service' => false, 'reason' => null, 'route_ids' => [$ida->id]],
            ['date' => '2026-12-22', 'has_service' => true, 'reason' => null, 'route_ids' => [$refuerzo->id]],
        ]);

        $this->assertFalse(ServiceDays::hasService('2026-12-22', $ida->id));
        $this->assertTrue(ServiceDays::hasService('2026-12-22', $refuerzo->id));
        $this->assertTrue(ServiceDays::hasService('2026-12-25', $ida->id), 'Los demás días siguen los días de la ruta.');
        $this->assertFalse(ServiceDays::hasService('2026-12-25', $refuerzo->id));
    }

    public function test_una_ruta_que_no_figura_en_ninguna_excepcion_del_dia_sigue_sus_dias(): void
    {
        [$ida, $vuelta, $oran, $salta] = $this->makeOppositeRoutes();
        $refuerzo = $this->makeRoute('Orán - Salta (Refuerzo)', $oran, $salta);
        $this->saveRouteWeekdays([$ida->id => [2, 5], $vuelta->id => [3, 6], $refuerzo->id => []]);
        $this->saveExceptions([
            ['date' => '2026-12-22', 'has_service' => false, 'reason' => null, 'route_ids' => [$ida->id]],
            ['date' => '2026-12-22', 'has_service' => true, 'reason' => null, 'route_ids' => [$refuerzo->id]],
        ]);

        $this->assertFalse(ServiceDays::hasService('2026-12-22', $vuelta->id), 'La vuelta no sale los martes.');
        $this->assertTrue(ServiceDays::hasService('2026-12-23', $vuelta->id));
        $this->assertTrue(ServiceDays::hasService('2026-12-22'), 'Sin ruta rigen los días por defecto.');
    }

    public function test_un_tramo_con_una_ruta_bloqueada_y_otra_habilitada_el_mismo_dia_queda_habilitado(): void
    {
        [$ida, , $oran, $salta] = $this->makeOppositeRoutes();
        $refuerzo = $this->makeRoute('Orán - Salta (Refuerzo)', $oran, $salta);
        $this->saveRouteWeekdays([$ida->id => [2, 5], $refuerzo->id => []]);
        $this->saveExceptions([
            ['date' => '2026-12-22', 'has_service' => false, 'reason' => null, 'route_ids' => [$ida->id]],
            ['date' => '2026-12-22', 'has_service' => true, 'reason' => null, 'route_ids' => [$refuerzo->id]],
            ['date' => '2026-12-25', 'has_service' => false, 'reason' => null, 'route_ids' => [$ida->id]],
        ]);
        $routeIds = ServiceDays::routeIdsForSegment($oran->id, $salta->id);

        $this->assertSame([$ida->id, $refuerzo->id], $routeIds);
        $this->assertSame(
            ['2026-12-21', '2026-12-23', '2026-12-24', '2026-12-25', '2026-12-26', '2026-12-27'],
            ServiceDays::disabledDatesBetween(Carbon::parse('2026-12-21'), Carbon::parse('2026-12-27'), $routeIds),
        );
    }

    public function test_exceptions_for_devuelve_todas_las_de_la_fecha(): void
    {
        [$ida, $vuelta] = $this->makeOppositeRoutes();
        $this->saveExceptions([
            ['date' => '2026-12-22', 'has_service' => false, 'reason' => 'A', 'route_ids' => [$ida->id]],
            ['date' => '2026-12-23', 'has_service' => false, 'reason' => 'Otra fecha'],
            ['date' => '2026-12-22', 'has_service' => true, 'reason' => 'B', 'route_ids' => [$vuelta->id]],
        ]);

        $this->assertSame(['A', 'B'], array_column(ServiceDays::exceptionsFor('2026-12-22'), 'reason'));
        $this->assertSame([], ServiceDays::exceptionsFor('2026-12-24'));
        $this->assertSame('A', ServiceDays::exceptionFor('2026-12-22')['reason'], 'Sin excepción para todas las rutas, la primera.');
    }

    public function test_exception_for_prefiere_la_de_todas_las_rutas(): void
    {
        [$ida] = $this->makeOppositeRoutes();
        $this->saveExceptions([
            ['date' => '2026-12-25', 'has_service' => true, 'reason' => 'Ruta', 'route_ids' => [$ida->id]],
            ['date' => '2026-12-25', 'has_service' => false, 'reason' => 'Navidad'],
        ]);

        $this->assertSame('Navidad', ServiceDays::exceptionFor('2026-12-25')['reason']);
    }

    public function test_con_excepciones_superpuestas_cargadas_a_mano_gana_la_ultima(): void
    {
        [$ida, $vuelta] = $this->makeOppositeRoutes();
        $this->saveExceptions([
            ['date' => '2026-12-22', 'has_service' => true, 'reason' => null, 'route_ids' => [$ida->id]],
            ['date' => '2026-12-22', 'has_service' => false, 'reason' => null, 'route_ids' => [$ida->id, $vuelta->id]],
        ]);

        $this->assertFalse(ServiceDays::hasService('2026-12-22', $ida->id));
        $this->assertFalse(ServiceDays::hasService('2026-12-22', $vuelta->id));
    }

    public function test_motivo_de_bloqueo_junta_las_rutas_y_motivos_de_excepciones_distintas(): void
    {
        [$ida, $vuelta, $oran, $salta] = $this->makeOppositeRoutes();
        $noche = $this->makeRoute('Orán - Salta (noche)', $oran, $salta);
        $this->saveExceptions([
            ['date' => '2026-12-24', 'has_service' => false, 'reason' => 'Mantenimiento', 'route_ids' => [$ida->id]],
            ['date' => '2026-12-24', 'has_service' => false, 'reason' => 'Paro', 'route_ids' => [$noche->id]],
            ['date' => '2026-12-24', 'has_service' => false, 'reason' => 'Otro sentido', 'route_ids' => [$vuelta->id]],
        ]);

        $this->assertSame(
            'El 24/12/2026 es un día sin servicio para Orán - Salta, Orán - Salta (noche) (Mantenimiento / Paro). Elegí otra fecha.',
            ServiceDays::blockReason('2026-12-24', routeIds: [$ida->id, $noche->id]),
        );
    }

    public function test_motivo_de_bloqueo_no_repite_un_motivo_compartido(): void
    {
        [$ida, , $oran, $salta] = $this->makeOppositeRoutes();
        $noche = $this->makeRoute('Orán - Salta (noche)', $oran, $salta);
        $this->saveExceptions([
            ['date' => '2026-12-24', 'has_service' => false, 'reason' => 'Paro', 'route_ids' => [$ida->id]],
            ['date' => '2026-12-24', 'has_service' => false, 'reason' => 'Paro', 'route_ids' => [$noche->id]],
        ]);

        $this->assertSame(
            'El 24/12/2026 es un día sin servicio para Orán - Salta, Orán - Salta (noche) (Paro). Elegí otra fecha.',
            ServiceDays::blockReason('2026-12-24', routeIds: [$ida->id, $noche->id]),
        );
    }

    /**
     * Otra ruta de un tramo, en un colectivo propio.
     */
    private function makeRoute(string $name, Location $from, Location $to): Route
    {
        $bus = Bus::create(['name' => "Colectivo {$name}", 'plate' => strtoupper(substr(md5($name), 0, 6)), 'seat_count' => 4, 'floors' => 1]);
        $route = Route::create(['name' => $name, 'bus_id' => $bus->id, 'is_active' => true]);
        RouteStop::create(['route_id' => $route->id, 'location_id' => $from->id, 'stop_order' => 1]);
        RouteStop::create(['route_id' => $route->id, 'location_id' => $to->id, 'stop_order' => 2]);

        return $route;
    }

    /**
     * @param  array<int, list<int>>  $weekdaysByRoute
     */
    private function saveRouteWeekdays(array $weekdaysByRoute): void
    {
        Setting::set(Setting::ROUTE_WEEKDAYS, json_encode(array_map(
            fn (int $routeId, array $weekdays): array => ['route_id' => $routeId, 'weekdays' => $weekdays],
            array_keys($weekdaysByRoute),
            $weekdaysByRoute,
        )));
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
