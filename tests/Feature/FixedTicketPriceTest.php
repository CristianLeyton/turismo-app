<?php

namespace Tests\Feature;

use App\Models\SeatClass;
use App\Models\Setting;
use App\Models\Ticket;
use App\Support\FixedTicketPrice;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FixedTicketPriceTest extends TestCase
{
    use ConfiguresFixedPrice;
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

    /** Períodos del ejemplo de temporada: 70.000 desde el 20/11 y 160.000 desde el 02/12. */
    private function seasonPeriods(): void
    {
        Setting::set(Setting::PRECIO_FIJO_ACTIVO, '1');
        $this->setFixedPricePeriods([
            ['desde' => '2026-12-02', 'boleto' => 160000, 'seguro' => 8000],
            ['desde' => '2026-11-20', 'boleto' => 70000, 'seguro' => 5000],
        ]);
    }

    // ====================== Lectura de los períodos ======================

    public function test_sin_configurar_el_precio_fijo_esta_apagado_y_sin_periodos(): void
    {
        $this->assertFalse(Setting::precioFijoActivo());
        $this->assertSame([], Setting::precioFijoPeriodos());
        $this->assertFalse(FixedTicketPrice::isActive());
        $this->assertFalse(FixedTicketPrice::hasCurrentPeriod());
        $this->assertSame(0, FixedTicketPrice::basePrice());
        $this->assertSame(0, FixedTicketPrice::childInsurance());
    }

    public function test_los_periodos_se_leen_ordenados_por_desde(): void
    {
        $this->seasonPeriods();

        $this->assertSame([
            ['desde' => '2026-11-20', 'boleto' => 70000, 'seguro' => 5000, 'clases' => []],
            ['desde' => '2026-12-02', 'boleto' => 160000, 'seguro' => 8000, 'clases' => []],
        ], Setting::precioFijoPeriodos());
    }

    public function test_las_filas_invalidas_se_descartan(): void
    {
        Setting::set(Setting::PRECIO_FIJO_PERIODOS, json_encode([
            ['desde' => '2026-11-20', 'boleto' => 70000, 'seguro' => 5000],
            ['desde' => 'mañana', 'boleto' => 1, 'seguro' => 1],
            ['desde' => '2026-02-30', 'boleto' => 1, 'seguro' => 1],
            ['desde' => '2026-12-01', 'boleto' => 'abc', 'seguro' => 1],
            ['desde' => '2026-12-02', 'boleto' => 1, 'seguro' => -50],
            ['boleto' => 1, 'seguro' => 1],
            'basura',
        ]));

        $this->assertSame([
            ['desde' => '2026-11-20', 'boleto' => 70000, 'seguro' => 5000, 'clases' => []],
        ], Setting::precioFijoPeriodos());
    }

    public function test_un_json_corrupto_vale_lista_vacia(): void
    {
        Setting::set(Setting::PRECIO_FIJO_PERIODOS, '{no es json');

        $this->assertSame([], Setting::precioFijoPeriodos());
    }

    // ====================== Período vigente ======================

    public function test_dentro_de_un_periodo_rigen_sus_montos(): void
    {
        $this->seasonPeriods();
        $this->travelTo(Carbon::parse('2026-11-25 10:00'));

        $this->assertTrue(FixedTicketPrice::hasCurrentPeriod());
        $this->assertSame(70000, FixedTicketPrice::basePrice());
        $this->assertSame(5000, FixedTicketPrice::childInsurance());
    }

    public function test_el_primer_dia_del_periodo_siguiente_rige_el_nuevo(): void
    {
        $this->seasonPeriods();
        $this->travelTo(Carbon::parse('2026-12-02 00:00'));

        $this->assertSame(168000, FixedTicketPrice::forPassage(withChild: true, isRoundTrip: false));
    }

    public function test_el_ultimo_dia_de_un_periodo_sigue_su_monto(): void
    {
        $this->seasonPeriods();
        $this->travelTo(Carbon::parse('2026-12-01 23:59'));

        $this->assertSame(70000, FixedTicketPrice::basePrice());
    }

    public function test_despues_del_ultimo_periodo_sigue_rigiendo_su_monto(): void
    {
        $this->seasonPeriods();
        $this->travelTo(Carbon::parse('2027-03-15 10:00'));

        $this->assertSame(160000, FixedTicketPrice::basePrice());
    }

    public function test_sin_periodo_vigente_no_hay_montos(): void
    {
        $this->seasonPeriods();
        $this->travelTo(Carbon::parse('2026-11-19 10:00'));

        $this->assertFalse(FixedTicketPrice::hasCurrentPeriod());
        $this->assertNull(FixedTicketPrice::periodFor(today()));
        $this->assertSame(0, FixedTicketPrice::basePrice());
    }

    public function test_period_for_resuelve_cualquier_fecha(): void
    {
        $this->seasonPeriods();

        $this->assertSame(5000, FixedTicketPrice::periodFor(Carbon::parse('2026-11-20'))['seguro']);
        $this->assertSame(8000, FixedTicketPrice::periodFor(Carbon::parse('2026-12-02'))['seguro']);
        $this->assertNull(FixedTicketPrice::periodFor(Carbon::parse('2026-11-19')));
    }

    // ====================== Cálculo ======================

    public function test_calcula_el_precio_de_cada_tipo_de_venta(): void
    {
        $this->configureFixedPrice(true, 5000, 800);

        $this->assertSame(5000, FixedTicketPrice::forPassage(withChild: false, isRoundTrip: false));
        $this->assertSame(5800, FixedTicketPrice::forPassage(withChild: true, isRoundTrip: false));
        $this->assertSame(10000, FixedTicketPrice::forPassage(withChild: false, isRoundTrip: true));
        $this->assertSame(11600, FixedTicketPrice::forPassage(withChild: true, isRoundTrip: true));
    }

    // ====================== Reparto del pasaje ======================

    public function test_un_pasaje_par_se_reparte_en_mitades(): void
    {
        $this->assertSame([78000.0, 78000.0], FixedTicketPrice::split(156000, 2));
    }

    public function test_un_pasaje_impar_no_deja_centavos_el_peso_que_sobra_va_a_la_ida(): void
    {
        $this->assertSame([7501.0, 7500.0], FixedTicketPrice::split(15001, 2));
    }

    public function test_los_centavos_del_pasaje_quedan_en_la_ida(): void
    {
        $this->assertSame([50.01, 50.0], FixedTicketPrice::split('100.01', 2));
        $this->assertSame([7500.5, 7500.0], FixedTicketPrice::split('15000.50', 2));
        $this->assertSame([7501.99, 7500.0], FixedTicketPrice::split('15001.99', 2));
    }

    public function test_un_pasaje_en_pesos_enteros_nunca_deja_centavos(): void
    {
        foreach ([1, 3, 15001, 32000, 99999, 156001, 999999] as $passage) {
            foreach (FixedTicketPrice::split($passage, 2) as $leg) {
                $this->assertSame(0.0, fmod($leg, 1.0), "Pasaje {$passage}");
            }
        }
    }

    public function test_solo_ida_no_se_reparte(): void
    {
        $this->assertSame([70000.0], FixedTicketPrice::split(70000, 1));
    }

    public function test_el_reparto_siempre_suma_el_pasaje(): void
    {
        foreach (['0', '0.01', '0.03', '1', '99.99', '12345.67', '999999'] as $passage) {
            [$outbound, $return] = FixedTicketPrice::split($passage, 2);

            $this->assertSame((int) round((float) $passage * 100), (int) round($outbound * 100) + (int) round($return * 100), "Pasaje {$passage}");
            $this->assertGreaterThanOrEqual($return, $outbound);
        }
    }

    public function test_con_seguro_cero_el_menor_no_suma(): void
    {
        $this->configureFixedPrice(true, 5000, 0);

        $this->assertSame(5000, FixedTicketPrice::forPassage(withChild: true, isRoundTrip: false));
        $this->assertSame(0, FixedTicketPrice::insuranceDelta(hadChild: false, hasChild: true, saleDate: now()));
    }

    // ====================== Ajuste del seguro ======================

    public function test_el_ajuste_del_seguro_suma_resta_o_no_cambia(): void
    {
        $this->configureFixedPrice(true, 5000, 800);

        $this->assertSame(800, FixedTicketPrice::insuranceDelta(hadChild: false, hasChild: true, saleDate: now()));
        $this->assertSame(-800, FixedTicketPrice::insuranceDelta(hadChild: true, hasChild: false, saleDate: now()));
        $this->assertSame(0, FixedTicketPrice::insuranceDelta(hadChild: true, hasChild: true, saleDate: now()));
        $this->assertSame(0, FixedTicketPrice::insuranceDelta(hadChild: false, hasChild: false, saleDate: now()));
    }

    public function test_el_ajuste_usa_el_seguro_del_periodo_de_la_venta(): void
    {
        $this->seasonPeriods();
        $this->travelTo(Carbon::parse('2026-12-05 10:00'));

        $this->assertSame(-5000, FixedTicketPrice::insuranceDelta(hadChild: true, hasChild: false, saleDate: Carbon::parse('2026-11-25 10:00')));
        $this->assertSame(8000, FixedTicketPrice::insuranceDelta(hadChild: false, hasChild: true, saleDate: Carbon::parse('2026-12-03 10:00')));
    }

    public function test_una_venta_anterior_al_primer_periodo_usa_el_mas_antiguo(): void
    {
        $this->seasonPeriods();

        $this->assertSame(5000, FixedTicketPrice::insuranceDelta(hadChild: false, hasChild: true, saleDate: Carbon::parse('2026-10-10 10:00')));
    }

    public function test_el_dia_de_la_venta_se_toma_en_la_zona_horaria_de_la_app(): void
    {
        $this->seasonPeriods();

        // 02/12 02:00 UTC = 01/12 23:00 en Salta: todavía rige el período del 20/11.
        $saleDate = Carbon::parse('2026-12-02 02:00:00', 'UTC');

        $this->assertSame(5000, FixedTicketPrice::insuranceDelta(hadChild: false, hasChild: true, saleDate: $saleDate));
    }

    // ====================== Fotografía ======================

    public function test_la_fotografia_cambia_si_cambia_la_configuracion(): void
    {
        $this->configureFixedPrice(true, 5000, 800);
        $before = FixedTicketPrice::snapshot();

        $this->assertSame('1|5000|800|', $before);

        $this->configureFixedPrice(true, 6000, 800);
        $this->assertNotSame($before, FixedTicketPrice::snapshot());

        Setting::set(Setting::PRECIO_FIJO_ACTIVO, '0');
        $this->assertSame('0|6000|800|', FixedTicketPrice::snapshot());
    }

    public function test_la_fotografia_cambia_al_cruzar_la_medianoche_a_otro_periodo(): void
    {
        $this->seasonPeriods();

        $this->travelTo(Carbon::parse('2026-12-01 23:55'));
        $before = FixedTicketPrice::snapshot();

        $this->travelTo(Carbon::parse('2026-12-02 00:05'));

        $this->assertSame('1|70000|5000|', $before);
        $this->assertSame('1|160000|8000|', FixedTicketPrice::snapshot());
    }

    public function test_la_fotografia_no_cambia_al_cruzar_la_medianoche_en_el_mismo_periodo(): void
    {
        $this->seasonPeriods();

        $this->travelTo(Carbon::parse('2026-11-25 23:55'));
        $before = FixedTicketPrice::snapshot();

        $this->travelTo(Carbon::parse('2026-11-26 00:05'));

        $this->assertSame($before, FixedTicketPrice::snapshot());
    }

    // ====================== Datos de precio del pasaje ======================

    public function test_con_precio_fijo_el_pasaje_registra_modo_fijo_y_el_seguro_de_hoy(): void
    {
        $this->configureFixedPrice(true, 5000, 800);

        $this->assertSame(
            ['price_mode' => Ticket::PRICE_MODE_FIXED, 'child_insurance' => 800],
            FixedTicketPrice::pricingAttributes(),
        );
    }

    public function test_el_seguro_registrado_es_el_del_periodo_de_hoy(): void
    {
        $this->travelTo(Carbon::parse('2026-12-05 10:00'));
        $this->seasonPeriods();

        $this->assertSame(8000, FixedTicketPrice::pricingAttributes()['child_insurance']);
    }

    public function test_con_precio_a_mano_el_pasaje_registra_modo_manual_sin_seguro(): void
    {
        $this->configureFixedPrice(false, 5000, 800);

        $this->assertSame(
            ['price_mode' => Ticket::PRICE_MODE_MANUAL, 'child_insurance' => null],
            FixedTicketPrice::pricingAttributes(),
        );
    }

    // ====================== Clases de asiento ======================

    /**
     * Período de hoy con boleto 16000, seguro 6000 y "Planta alta" 14000 /
     * "Planta baja" 18000.
     *
     * @return array{alta: SeatClass, baja: SeatClass}
     */
    private function twoClassPeriod(): array
    {
        $alta = SeatClass::factory()->create(['name' => 'Planta alta']);
        $baja = SeatClass::factory()->create(['name' => 'Planta baja']);

        Setting::set(Setting::PRECIO_FIJO_ACTIVO, '1');
        $this->setFixedPricePeriods([
            ['desde' => today()->format('Y-m-d'), 'boleto' => 16000, 'seguro' => 6000, 'clases' => [$alta->id => 14000, $baja->id => 18000]],
        ]);

        return ['alta' => $alta, 'baja' => $baja];
    }

    public function test_un_periodo_sin_clases_se_lee_y_cobra_igual_que_antes(): void
    {
        $this->configureFixedPrice(true, 5000, 800);

        $period = FixedTicketPrice::periodFor(today());

        $this->assertSame([], $period['clases']);
        $this->assertSame(5000, FixedTicketPrice::forLeg(null, false));
        $this->assertSame(5800, FixedTicketPrice::forLeg(null, true));
        $this->assertSame(11600, FixedTicketPrice::forPassage(true, true));
        $this->assertSame([5800.0, 5800.0], FixedTicketPrice::split(FixedTicketPrice::forPassage(true, true), 2));
    }

    public function test_cada_clase_cobra_su_precio_completo_mas_el_seguro(): void
    {
        ['alta' => $alta, 'baja' => $baja] = $this->twoClassPeriod();

        $this->assertSame(16000, FixedTicketPrice::forLeg(null, false));
        $this->assertSame(14000, FixedTicketPrice::forLeg($alta->id, false));
        $this->assertSame(24000, FixedTicketPrice::forLeg($baja->id, true));
        $this->assertSame(18000, FixedTicketPrice::classPrice($baja->id, FixedTicketPrice::periodFor(today())));
    }

    public function test_ida_y_vuelta_en_clases_distintas_con_menor(): void
    {
        ['alta' => $alta, 'baja' => $baja] = $this->twoClassPeriod();
        $snapshot = FixedTicketPrice::snapshot();

        $this->assertSame(20000, FixedTicketPrice::legFromSnapshot($snapshot, $alta->id, true));
        $this->assertSame(24000, FixedTicketPrice::legFromSnapshot($snapshot, $baja->id, true));
        $this->assertSame(44000, FixedTicketPrice::passageFromSnapshot($snapshot, true, [$alta->id, $baja->id]));
    }

    public function test_una_clase_sin_precio_no_tiene_precio(): void
    {
        ['alta' => $alta] = $this->twoClassPeriod();
        $cama = SeatClass::factory()->create(['name' => 'Cama']);

        $this->assertNull(FixedTicketPrice::forLeg($cama->id, false));
        $this->assertNull(FixedTicketPrice::passageFromSnapshot(FixedTicketPrice::snapshot(), false, [$alta->id, $cama->id]));
        $this->assertSame([$cama->id], FixedTicketPrice::classesWithoutPrice([$alta->id, $cama->id]));
    }

    public function test_se_ignoran_los_precios_de_clases_borradas_y_los_montos_invalidos(): void
    {
        ['alta' => $alta, 'baja' => $baja] = $this->twoClassPeriod();
        $this->setFixedPricePeriods([
            ['desde' => today()->format('Y-m-d'), 'boleto' => 16000, 'seguro' => 6000, 'clases' => [$alta->id => '14000', $baja->id => '18000.5', 999 => 5000]],
        ]);

        $this->assertSame([$alta->id => 14000], FixedTicketPrice::periodFor(today())['clases']);

        $alta->delete();

        $this->assertSame([], FixedTicketPrice::periodFor(today())['clases']);
    }

    public function test_la_fotografia_incluye_las_clases_y_se_leen_los_dos_formatos(): void
    {
        ['alta' => $alta, 'baja' => $baja] = $this->twoClassPeriod();
        [$first, $second] = $alta->id < $baja->id ? [$alta, $baja] : [$baja, $alta];
        $prices = [$alta->id => 14000, $baja->id => 18000];

        $this->assertSame("1|16000|6000|{$first->id}:{$prices[$first->id]},{$second->id}:{$prices[$second->id]}", FixedTicketPrice::snapshot());
        $this->assertSame(
            ['activo' => true, 'boleto' => 5000, 'seguro' => 800, 'clases' => []],
            FixedTicketPrice::parseSnapshot('1|5000|800'),
        );
        $this->assertSame(5800, FixedTicketPrice::fromSnapshot('1|5000|800', true, false));
        $this->assertNull(FixedTicketPrice::parseSnapshot('basura'));
    }

    public function test_la_fotografia_se_compara_por_montos(): void
    {
        ['alta' => $alta, 'baja' => $baja] = $this->twoClassPeriod();
        $snapshot = FixedTicketPrice::snapshot();
        $period = FixedTicketPrice::periodFor(today());

        $this->assertTrue(FixedTicketPrice::snapshotMatchesCurrent($snapshot, [$alta->id, null]));

        // Cambia una clase que la venta no usa: sigue coincidiendo.
        $this->setFixedPricePeriods([array_merge($period, ['clases' => [$alta->id => 14000, $baja->id => 19000]])]);
        $this->assertTrue(FixedTicketPrice::snapshotMatchesCurrent($snapshot, [$alta->id]));
        $this->assertFalse(FixedTicketPrice::snapshotMatchesCurrent($snapshot, [$baja->id]));

        // Cambia el seguro: no coincide aunque nadie viaje con menor, como antes.
        $this->setFixedPricePeriods([array_merge($period, ['seguro' => 7000])]);
        $this->assertFalse(FixedTicketPrice::snapshotMatchesCurrent($snapshot, [$alta->id]));
    }

    public function test_una_fotografia_vieja_sin_clases_coincide_si_no_cambio_nada(): void
    {
        $this->configureFixedPrice(true, 5000, 800);

        $this->assertTrue(FixedTicketPrice::snapshotMatchesCurrent('1|5000|800', [null, null]));
        $this->assertFalse(FixedTicketPrice::snapshotMatchesCurrent('1|6000|800', [null]));
        $this->assertFalse(FixedTicketPrice::snapshotMatchesCurrent('0|5000|800', [null]));

        Setting::set(Setting::PRECIO_FIJO_ACTIVO, '0');
        $this->assertTrue(FixedTicketPrice::snapshotMatchesCurrent('0|1|1', [null]));
    }

    public function test_clases_sin_precio_cuentan_el_vigente_y_los_futuros_pero_no_los_pasados(): void
    {
        $this->travelTo(Carbon::parse('2026-11-25 10:00'));
        $periods = [
            'pasado' => ['desde' => '2026-11-01', 'clases' => []],
            'vigente' => ['desde' => '2026-11-20', 'clases' => [7 => 18000]],
            'futuro' => ['desde' => '2026-12-02', 'clases' => [7 => '']],
        ];

        $this->assertSame(['futuro' => [7]], FixedTicketPrice::missingClassPrices($periods, [7]));
        $this->assertSame([], FixedTicketPrice::missingClassPrices($periods, []));
    }

    public function test_con_precio_fijo_apagado_ninguna_clase_falta_de_precio(): void
    {
        $cama = SeatClass::factory()->create(['name' => 'Cama']);
        $this->configureFixedPrice(false, 5000, 800);

        $this->assertSame([], FixedTicketPrice::classesWithoutPrice([$cama->id]));
    }
}
