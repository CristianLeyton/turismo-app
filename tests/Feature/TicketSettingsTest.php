<?php

namespace Tests\Feature;

use App\Filament\Pages\TicketSettings;
use App\Filament\Resources\Tickets\Pages\RescheduleTicket;
use App\Filament\Resources\Tickets\TicketResource;
use App\Models\Bus;
use App\Models\Location;
use App\Models\Passenger;
use App\Models\Route;
use App\Models\RouteStop;
use App\Models\Sale;
use App\Models\Schedule;
use App\Models\Seat;
use App\Models\SeatClass;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\Trip;
use App\Models\User;
use App\Support\FixedTicketPrice;
use App\Support\Permissions;
use App\Support\ServiceDays;
use Filament\Actions\Testing\TestAction;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class TicketSettingsTest extends TestCase
{
    use ConfiguresFixedPrice;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'Admin',
            'email' => 'admin-settings@test.local',
            'username' => 'admin-settings',
            'password' => bcrypt('secreto123'),
            'is_admin' => true,
        ]);

        // El admin de estos tests configura Calendario y Seguridad; los casos
        // sin esos permisos usan adminWithoutTabPermissions().
        Permissions::syncToDatabase();
        $this->admin->givePermissionTo([TicketSettings::CALENDAR_PERMISSION, TicketSettings::SECURITY_PERMISSION]);
    }

    /**
     * Administrador con los permisos por defecto (sin calendario ni seguridad) más los indicados.
     */
    private function adminWithoutTabPermissions(string ...$permissions): User
    {
        $admin = User::factory()->admin()->create();
        $admin->givePermissionTo($permissions);

        return $admin->refresh();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Setting::flushCache();

        parent::tearDown();
    }

    // ====================== Página Configuración ======================

    public function test_la_pagina_configuracion_renderiza_para_admin(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(TicketSettings::class)
            ->assertOk()
            ->assertSee('Parámetros')
            ->assertSee('Confirmación de contraseña')
            ->assertSee('Al borrar boletos')
            ->assertSee('Al reprogramar boletos')
            ->assertSee('Al editar boletos');

        $response = $this->get(TicketSettings::getUrl());

        $response->assertOk();
        $response->assertSee('Configuración');
    }

    public function test_no_admin_no_puede_acceder_a_configuracion(): void
    {
        $vendedor = User::create([
            'name' => 'Vendedor',
            'email' => 'vendedor-settings@test.local',
            'username' => 'vendedor-settings',
            'password' => bcrypt('password'),
            'is_admin' => false,
        ]);

        $this->actingAs($vendedor);

        $this->assertFalse(TicketSettings::canAccess());
        $this->assertFalse(TicketSettings::shouldRegisterNavigation());

        $response = $this->get(TicketSettings::getUrl());

        $response->assertForbidden();
    }

    public function test_guardar_configuracion_persiste_los_toggles(): void
    {
        $this->actingAs($this->admin);

        $this->assertFalse(Setting::getBool(Setting::REQUIRE_PASSWORD_TICKET_DELETE));
        $this->assertFalse(Setting::getBool(Setting::REQUIRE_PASSWORD_TICKET_RESCHEDULE));
        $this->assertFalse(Setting::getBool(Setting::REQUIRE_PASSWORD_TICKET_EDIT));

        Livewire::test(TicketSettings::class)
            ->set('data.require_password_ticket_delete', true)
            ->set('data.require_password_ticket_reschedule', true)
            ->set('data.require_password_ticket_edit', true)
            ->call('save')
            ->assertOk();

        $this->assertTrue(Setting::getBool(Setting::REQUIRE_PASSWORD_TICKET_DELETE));
        $this->assertTrue(Setting::getBool(Setting::REQUIRE_PASSWORD_TICKET_RESCHEDULE));
        $this->assertTrue(Setting::getBool(Setting::REQUIRE_PASSWORD_TICKET_EDIT));

        $this->assertDatabaseHas('settings', [
            'key' => Setting::REQUIRE_PASSWORD_TICKET_DELETE,
            'value' => '1',
        ]);

        // Apagarlos de vuelta.
        Livewire::test(TicketSettings::class)
            ->set('data.require_password_ticket_delete', false)
            ->call('save');

        $this->assertFalse(Setting::getBool(Setting::REQUIRE_PASSWORD_TICKET_DELETE));
    }

    // ====================== Venta fuera de término (horas) ======================

    public function test_la_pagina_muestra_las_horas_de_venta_y_el_default_es_cinco(): void
    {
        $this->actingAs($this->admin);

        Setting::flushCache();

        Livewire::test(TicketSettings::class)
            ->assertOk()
            ->assertSee('Venta fuera de término')
            ->assertSee('Horas de venta después de la salida')
            ->assertSet('data.venta_limite_horas', Setting::VENTA_LIMITE_HORAS_DEFAULT);
    }

    public function test_guardar_persiste_las_horas_de_venta(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(TicketSettings::class)
            ->set('data.venta_limite_horas', 8)
            ->call('save')
            ->assertOk();

        $this->assertDatabaseHas('settings', [
            'key' => Setting::VENTA_LIMITE_HORAS,
            'value' => '8',
        ]);

        $this->assertSame(8, Setting::ventaLimiteHoras());

        // 0 es válido: desactiva el límite.
        Livewire::test(TicketSettings::class)
            ->set('data.venta_limite_horas', 0)
            ->call('save');

        $this->assertSame(0, Setting::ventaLimiteHoras());

        // Un valor negativo se normaliza a 0 (nunca habilita "al revés").
        Setting::set(Setting::VENTA_LIMITE_HORAS, '-3');
        $this->assertSame(0, Setting::ventaLimiteHoras());
    }

    // ====================== Días de servicio ======================

    public function test_la_pagina_carga_los_dias_de_servicio_actuales(): void
    {
        Carbon::setTestNow('2026-09-01');
        $this->actingAs($this->admin);
        $ruta = $this->makeCalendarRoute('Orán - Salta');

        Livewire::test(TicketSettings::class)
            ->assertSee('Días con servicio de cada ruta')
            ->assertSet('data.route_weekdays', ["route_{$ruta->id}" => ['1', '2', '3', '4', '5', '6']])
            ->assertSet('data.service_exceptions', fn (array $items): bool => array_values($items) === [
                ['date' => '2026-09-13', 'has_service' => '1', 'reason' => null, 'route_ids' => []],
            ]);
    }

    public function test_guardar_un_feriado_deja_la_fecha_sin_servicio(): void
    {
        Carbon::setTestNow('2026-09-01');
        $this->actingAs($this->admin);

        $this->assertTrue(\App\Support\ServiceDays::hasService('2026-12-25'));

        Livewire::test(TicketSettings::class)
            ->set('data.service_exceptions', [
                'a' => ['date' => '2026-09-13', 'has_service' => '1', 'reason' => null],
                'b' => ['date' => '2026-12-25', 'has_service' => '0', 'reason' => 'Navidad'],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        Setting::flushCache();

        $this->assertFalse(\App\Support\ServiceDays::hasService('2026-12-25'));
        $this->assertSame('Navidad', \App\Support\ServiceDays::exceptionFor('2026-12-25')['reason']);
        $this->assertTrue(\App\Support\ServiceDays::hasService('2026-09-13'));
        $this->assertSame([1, 2, 3, 4, 5, 6], Setting::serviceWeekdays());
    }

    public function test_guardar_una_excepcion_para_una_sola_ruta(): void
    {
        Carbon::setTestNow('2026-09-01');
        $this->actingAs($this->admin);
        $bus = Bus::create(['name' => 'Linea R', 'plate' => 'RRR111', 'seat_count' => 4, 'floors' => 1]);
        $ida = Route::create(['name' => 'Orán - Salta', 'bus_id' => $bus->id, 'is_active' => true]);
        $vuelta = Route::create(['name' => 'Salta - Orán', 'bus_id' => $bus->id, 'is_active' => true]);

        Livewire::test(TicketSettings::class)
            ->assertSee('Todas las rutas')
            ->set('data.service_exceptions', [
                'a' => ['date' => '2026-12-24', 'has_service' => '0', 'reason' => 'Mantenimiento', 'route_ids' => [(string) $ida->id]],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        Setting::flushCache();

        $this->assertSame([$ida->id], Setting::serviceExceptions()[0]['route_ids']);
        $this->assertFalse(ServiceDays::hasService('2026-12-24', $ida->id));
        $this->assertTrue(ServiceDays::hasService('2026-12-24', $vuelta->id));

        Livewire::test(TicketSettings::class)
            ->assertSet('data.service_exceptions', fn (array $items): bool => array_values($items)[0]['route_ids'] === [(string) $ida->id]);
    }

    public function test_las_rutas_inactivas_se_ofrecen_marcadas(): void
    {
        $this->actingAs($this->admin);
        $bus = Bus::create(['name' => 'Linea R', 'plate' => 'RRR111', 'seat_count' => 4, 'floors' => 1]);
        Route::create(['name' => 'Ruta vieja', 'bus_id' => $bus->id, 'is_active' => false]);

        Livewire::test(TicketSettings::class)
            ->set('data.service_exceptions', [
                'a' => ['date' => today()->addMonth()->format('Y-m-d'), 'has_service' => '0', 'reason' => null, 'route_ids' => []],
            ])
            ->assertSee('Ruta vieja (inactiva)');
    }

    public function test_una_ruta_eliminada_se_quita_de_la_excepcion(): void
    {
        Carbon::setTestNow('2026-09-01');
        $this->actingAs($this->admin);
        $bus = Bus::create(['name' => 'Linea R', 'plate' => 'RRR111', 'seat_count' => 4, 'floors' => 1]);
        $ida = Route::create(['name' => 'Orán - Salta', 'bus_id' => $bus->id, 'is_active' => true]);
        $borrada = Route::create(['name' => 'Borrada', 'bus_id' => $bus->id, 'is_active' => true]);
        Setting::set(Setting::SERVICE_EXCEPTIONS, json_encode([
            ['date' => '2026-12-24', 'has_service' => false, 'reason' => null, 'route_ids' => [$ida->id, $borrada->id]],
        ]));
        $borrada->delete();

        Livewire::test(TicketSettings::class)
            ->assertSet('data.service_exceptions', fn (array $items): bool => array_values($items)[0]['route_ids'] === [(string) $ida->id])
            ->call('save')
            ->assertHasNoFormErrors();

        Setting::flushCache();

        $this->assertSame([$ida->id], Setting::serviceExceptions()[0]['route_ids']);
    }

    public function test_guardar_los_dias_de_una_ruta(): void
    {
        $this->actingAs($this->admin);
        $ida = $this->makeCalendarRoute('Orán - Salta');
        $vuelta = $this->makeCalendarRoute('Salta - Orán');

        Livewire::test(TicketSettings::class)
            ->set("data.route_weekdays.route_{$ida->id}", ['5', '2'])
            ->call('save')
            ->assertHasNoFormErrors();

        Setting::flushCache();

        $this->assertSame([$ida->id => [2, 5], $vuelta->id => [1, 2, 3, 4, 5, 6]], Setting::routeWeekdays());
        $this->assertFalse(ServiceDays::hasService('2026-12-23', $ida->id), 'El miércoles no es día de la ida.');
        $this->assertTrue(ServiceDays::hasService('2026-12-23', $vuelta->id));
        $this->assertDatabaseMissing('settings', ['key' => Setting::SERVICE_WEEKDAYS]);
    }

    public function test_la_pestana_lista_todas_las_rutas_sin_dias_generales(): void
    {
        $this->actingAs($this->admin);
        $this->makeCalendarRoute('Orán - Salta');
        $this->makeCalendarRoute('Ruta vieja', active: false);
        $this->makeCalendarRoute('Ruta dada de baja')->delete();

        Livewire::test(TicketSettings::class)
            ->assertSee('Días con servicio de cada ruta')
            ->assertSee('Orán - Salta')
            ->assertSee('Ruta vieja (inactiva)')
            ->assertDontSee('Ruta dada de baja')
            ->assertDontSee('Días de la semana con servicio')
            ->assertDontSee('Todavía no hay rutas.');
    }

    public function test_sin_rutas_la_lista_avisa_que_no_hay(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(TicketSettings::class)
            ->assertSee('Todavía no hay rutas.');
    }

    public function test_una_ruta_no_configurada_aparece_con_los_dias_por_defecto(): void
    {
        $this->actingAs($this->admin);
        Setting::set(Setting::SERVICE_WEEKDAYS, json_encode([2, 3, 4, 5, 6]));
        $configurada = $this->makeCalendarRoute('Orán - Salta');
        $nueva = $this->makeCalendarRoute('Salta - Orán');
        Setting::set(Setting::ROUTE_WEEKDAYS, json_encode([['route_id' => $configurada->id, 'weekdays' => [2, 5]]]));

        Livewire::test(TicketSettings::class)
            ->assertSet("data.route_weekdays.route_{$configurada->id}", ['2', '5'])
            ->assertSet("data.route_weekdays.route_{$nueva->id}", ['2', '3', '4', '5', '6']);
    }

    public function test_una_ruta_eliminada_se_quita_de_los_dias_por_ruta(): void
    {
        $this->actingAs($this->admin);
        $ida = $this->makeCalendarRoute('Orán - Salta');
        $borrada = $this->makeCalendarRoute('Borrada');
        Setting::set(Setting::ROUTE_WEEKDAYS, json_encode([
            ['route_id' => $ida->id, 'weekdays' => [2]],
            ['route_id' => $borrada->id, 'weekdays' => [3]],
        ]));
        $borrada->delete();

        Livewire::test(TicketSettings::class)
            ->call('save')
            ->assertHasNoFormErrors();

        Setting::flushCache();

        $this->assertSame([$ida->id => [2]], Setting::routeWeekdays());
    }

    public function test_las_excepciones_se_cargan_ordenadas_por_fecha(): void
    {
        Carbon::setTestNow('2026-12-01');
        $this->actingAs($this->admin);
        Setting::set(Setting::SERVICE_EXCEPTIONS, json_encode([
            ['date' => '2026-12-28', 'has_service' => true, 'reason' => null],
            ['date' => '2026-12-21', 'has_service' => true, 'reason' => null],
        ]));

        Livewire::test(TicketSettings::class)
            ->assertSet('data.service_exceptions', fn (array $items): bool => array_column(array_values($items), 'date') === ['2026-12-21', '2026-12-28']);
    }

    public function test_cada_excepcion_muestra_su_resumen(): void
    {
        Carbon::setTestNow('2026-12-01');
        $this->actingAs($this->admin);
        $refuerzo = $this->makeCalendarRoute('El Charco - F. Varela (Refuerzo)');
        $vuelta = $this->makeCalendarRoute('F. Varela - El Charco');
        Setting::set(Setting::SERVICE_EXCEPTIONS, json_encode([
            ['date' => '2026-12-21', 'has_service' => true, 'reason' => null, 'route_ids' => [$refuerzo->id]],
            ['date' => '2026-12-25', 'has_service' => false, 'reason' => 'Navidad', 'route_ids' => []],
            ['date' => '2026-12-28', 'has_service' => true, 'reason' => null, 'route_ids' => [$refuerzo->id, $vuelta->id]],
        ]));

        Livewire::test(TicketSettings::class)
            ->assertSee('Lun 21/12/2026 · Con servicio · El Charco - F. Varela (Refuerzo)')
            ->assertSee('Vie 25/12/2026 · Sin servicio · Todas las rutas · Navidad')
            ->assertSee('Lun 28/12/2026 · Con servicio · El Charco - F. Varela (Refuerzo) y F. Varela - El Charco');
    }

    public function test_el_resumen_omite_el_tipo_mientras_no_se_elige(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(TicketSettings::class)
            ->set('data.service_exceptions', ['a' => ['date' => '2026-12-21', 'has_service' => null, 'reason' => null, 'route_ids' => []]])
            ->assertSee('Lun 21/12/2026 · Todas las rutas');
    }

    public function test_una_ruta_sin_dias_muestra_las_fechas_en_que_sale_por_excepcion(): void
    {
        Carbon::setTestNow('2026-12-01');
        $this->actingAs($this->admin);
        $refuerzo = $this->makeCalendarRoute('Oran - Salta (Refuerzo)');
        $normal = $this->makeCalendarRoute('Oran - Salta');
        Setting::set(Setting::ROUTE_WEEKDAYS, json_encode([
            ['route_id' => $refuerzo->id, 'weekdays' => []],
            ['route_id' => $normal->id, 'weekdays' => [2, 5]],
        ]));
        Setting::set(Setting::SERVICE_EXCEPTIONS, json_encode([
            ['date' => '2026-12-28', 'has_service' => true, 'reason' => null, 'route_ids' => []],
            ['date' => '2026-12-21', 'has_service' => true, 'reason' => null, 'route_ids' => [$refuerzo->id]],
            ['date' => '2026-12-23', 'has_service' => true, 'reason' => null, 'route_ids' => [$normal->id]],
            ['date' => '2026-12-25', 'has_service' => false, 'reason' => 'Navidad', 'route_ids' => []],
        ]));

        Livewire::test(TicketSettings::class)
            ->assertSee('Sale solo por excepción: 21/12 y 28/12.')
            ->assertDontSee('Sin días ni excepciones con servicio: no sale.');
    }

    public function test_una_ruta_sin_dias_ni_excepciones_avisa_que_no_sale(): void
    {
        $this->actingAs($this->admin);
        $refuerzo = $this->makeCalendarRoute('Oran - Salta (Refuerzo)');

        Livewire::test(TicketSettings::class)
            ->assertDontSee('Sin días ni excepciones con servicio: no sale.')
            ->set("data.route_weekdays.route_{$refuerzo->id}", [])
            ->assertSee('Sin días ni excepciones con servicio: no sale.');
    }

    public function test_cada_ruta_con_dias_muestra_sus_proximas_salidas_con_las_excepciones(): void
    {
        Carbon::setTestNow('2026-12-01');
        $this->actingAs($this->admin);
        $ruta = $this->makeCalendarRoute('Oran - Salta');
        $otra = $this->makeCalendarRoute('Salta - Oran');
        Setting::set(Setting::ROUTE_WEEKDAYS, json_encode([
            ['route_id' => $ruta->id, 'weekdays' => [2, 5]],
            ['route_id' => $otra->id, 'weekdays' => [2, 5]],
        ]));
        Setting::set(Setting::SERVICE_EXCEPTIONS, json_encode([
            ['date' => '2026-12-04', 'has_service' => false, 'reason' => null, 'route_ids' => []],
            ['date' => '2026-12-07', 'has_service' => true, 'reason' => null, 'route_ids' => [$ruta->id]],
        ]));

        Livewire::test(TicketSettings::class)
            ->assertSee('Próximas salidas: Mar 01/12, Lun 07/12, Mar 08/12 y Vie 11/12.')
            ->assertSee('Próximas salidas: Mar 01/12, Mar 08/12, Vie 11/12 y Mar 15/12.');
    }

    public function test_las_proximas_salidas_respetan_dos_excepciones_del_mismo_dia(): void
    {
        Carbon::setTestNow('2026-12-01');
        $this->actingAs($this->admin);
        $ida = $this->makeCalendarRoute('El Charco - F. Varela');
        $refuerzo = $this->makeCalendarRoute('El Charco - F. Varela (Refuerzo)');
        Setting::set(Setting::ROUTE_WEEKDAYS, json_encode([
            ['route_id' => $ida->id, 'weekdays' => [2, 5]],
            ['route_id' => $refuerzo->id, 'weekdays' => []],
        ]));
        Setting::set(Setting::SERVICE_EXCEPTIONS, json_encode([
            ['date' => '2026-12-08', 'has_service' => false, 'reason' => null, 'route_ids' => [$ida->id]],
            ['date' => '2026-12-08', 'has_service' => true, 'reason' => null, 'route_ids' => [$refuerzo->id]],
        ]));

        Livewire::test(TicketSettings::class)
            ->assertSee('Próximas salidas: Mar 01/12, Vie 04/12, Vie 11/12 y Mar 15/12.')
            ->assertSee('Sale solo por excepción: 08/12.');
    }

    public function test_las_proximas_salidas_se_actualizan_sin_guardar(): void
    {
        Carbon::setTestNow('2026-12-01');
        $this->actingAs($this->admin);
        $ruta = $this->makeCalendarRoute('Oran - Salta');

        Livewire::test(TicketSettings::class)
            ->set("data.route_weekdays.route_{$ruta->id}", ['7'])
            ->assertSee('Próximas salidas: Dom 06/12, Dom 13/12, Dom 20/12 y Dom 27/12.')
            ->set('data.service_exceptions', ['a' => ['date' => '2026-12-13', 'has_service' => '0', 'reason' => null, 'route_ids' => []]])
            ->assertSee('Próximas salidas: Dom 06/12, Dom 20/12, Dom 27/12 y Dom 03/01.');
    }

    public function test_una_ruta_con_todas_sus_salidas_bloqueadas_lo_avisa(): void
    {
        Carbon::setTestNow('2026-12-01');
        $this->actingAs($this->admin);
        $ruta = $this->makeCalendarRoute('Oran - Salta');
        $exceptions = [];

        for ($date = Carbon::parse('2026-12-01'); $date->lte(Carbon::parse('2027-12-01')); $date = $date->addWeek()) {
            $exceptions[] = ['date' => $date->format('Y-m-d'), 'has_service' => false, 'reason' => null, 'route_ids' => [$ruta->id]];
        }

        Setting::set(Setting::ROUTE_WEEKDAYS, json_encode([['route_id' => $ruta->id, 'weekdays' => [2]]]));
        Setting::set(Setting::SERVICE_EXCEPTIONS, json_encode($exceptions));

        Livewire::test(TicketSettings::class)
            ->assertSee('Las excepciones bloquean todas sus salidas del próximo año.');
    }

    public function test_en_escritorio_las_rutas_van_de_a_dos_por_fila(): void
    {
        $this->actingAs($this->admin);
        $this->makeCalendarRoute('Oran - Salta');

        $section = collect(Livewire::test(TicketSettings::class)->instance()->form->getFlatComponents())
            ->first(fn ($child): bool => $child instanceof \Filament\Schemas\Components\Section && $child->getHeading() === 'Días con servicio de cada ruta');

        $this->assertSame(1, $section->getColumns('default'));
        $this->assertSame(2, $section->getColumns('lg'));
    }

    public function test_los_dias_de_cada_ruta_son_botones_cortos_en_una_fila(): void
    {
        $this->actingAs($this->admin);
        $this->makeCalendarRoute('Oran - Salta');

        $field = collect(Livewire::test(TicketSettings::class)->instance()->form->getFlatComponents())
            ->first(fn ($child): bool => $child instanceof \Filament\Forms\Components\ToggleButtons);

        $this->assertTrue($field->isMultiple());
        $this->assertSame(['1' => 'Lu', '2' => 'Ma', '3' => 'Mi', '4' => 'Ju', '5' => 'Vi', '6' => 'Sá', '7' => 'Do'], $field->getOptions());
    }

    public function test_una_excepcion_nueva_no_trae_el_tipo_elegido(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(TicketSettings::class)
            ->set('data.service_exceptions', [])
            ->callAction(TestAction::make('add')->schemaComponent('service_exceptions'))
            ->assertSet('data.service_exceptions', fn (array $items): bool => count($items) === 1
                && array_values($items)[0]['has_service'] === null);
    }

    public function test_guardar_una_excepcion_sin_tipo_pide_elegirlo(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(TicketSettings::class)
            ->set('data.service_exceptions', ['a' => ['date' => today()->addWeek()->format('Y-m-d'), 'has_service' => null, 'reason' => null, 'route_ids' => []]])
            ->call('save')
            ->assertHasFormErrors(['service_exceptions.a.has_service' => 'Elegí si hay servicio.']);
    }

    public function test_una_excepcion_sin_rutas_avisa_que_alcanza_a_todas(): void
    {
        $this->actingAs($this->admin);
        $ruta = $this->makeCalendarRoute('Oran - Salta');
        $exception = ['date' => '2026-12-21', 'reason' => null, 'route_ids' => []];

        Livewire::test(TicketSettings::class)
            ->set('data.service_exceptions', ['a' => [...$exception, 'has_service' => null]])
            ->assertDontSee('Se bloquean todas las rutas ese día.')
            ->set('data.service_exceptions.a.has_service', '0')
            ->assertSee('Se bloquean todas las rutas ese día.')
            ->set('data.service_exceptions.a.has_service', '1')
            ->assertSee('Se habilitan todas las rutas ese día, también las que no tienen días.')
            ->set('data.service_exceptions.a.route_ids', [(string) $ruta->id])
            ->assertDontSee('Se habilitan todas las rutas ese día');
    }

    public function test_borrar_una_excepcion_pide_confirmacion(): void
    {
        $this->actingAs($this->admin);

        $repeater = collect(Livewire::test(TicketSettings::class)->instance()->form->getFlatComponents())
            ->first(fn ($child): bool => $child instanceof \Filament\Forms\Components\Repeater && $child->getName() === 'service_exceptions');

        $this->assertTrue($repeater->getDeleteAction()->isConfirmationRequired());
        $this->assertFalse($repeater->isItemLabelTruncated());
    }

    public function test_una_excepcion_nueva_sin_fecha_se_resume_como_nueva(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(TicketSettings::class)
            ->set('data.service_exceptions', ['a' => ['date' => null, 'has_service' => '0', 'reason' => null, 'route_ids' => []]])
            ->assertSee('Nueva excepción');
    }

    public function test_dos_excepciones_del_mismo_dia_con_rutas_distintas_se_guardan(): void
    {
        $this->actingAs($this->admin);
        [$ida, $refuerzo] = $this->makeTwoRoutes();
        $date = today()->addMonth()->format('Y-m-d');

        Livewire::test(TicketSettings::class)
            ->set('data.service_exceptions', [
                'a' => ['date' => $date, 'has_service' => '0', 'reason' => null, 'route_ids' => [(string) $ida->id]],
                'b' => ['date' => $date, 'has_service' => '1', 'reason' => 'Refuerzo', 'route_ids' => [(string) $refuerzo->id]],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame([
            ['date' => $date, 'has_service' => false, 'reason' => null, 'route_ids' => [$ida->id]],
            ['date' => $date, 'has_service' => true, 'reason' => 'Refuerzo', 'route_ids' => [$refuerzo->id]],
        ], Setting::serviceExceptions());
        $this->assertFalse(\App\Support\ServiceDays::hasService($date, $ida->id));
        $this->assertTrue(\App\Support\ServiceDays::hasService($date, $refuerzo->id));
    }

    public function test_la_misma_ruta_en_dos_excepciones_del_mismo_dia_se_rechaza(): void
    {
        $this->actingAs($this->admin);
        [$ida, $refuerzo] = $this->makeTwoRoutes();
        $date = today()->addMonth();

        Livewire::test(TicketSettings::class)
            ->set('data.service_exceptions', [
                'a' => ['date' => $date->format('Y-m-d'), 'has_service' => '0', 'reason' => null, 'route_ids' => [(string) $ida->id]],
                'b' => ['date' => $date->format('Y-m-d'), 'has_service' => '1', 'reason' => null, 'route_ids' => [(string) $refuerzo->id, (string) $ida->id]],
            ])
            ->call('save')
            ->assertHasFormErrors([
                'service_exceptions.a.route_ids' => "Orán - Salta ya está en otra excepción del {$date->format('d/m/Y')}.",
                'service_exceptions.b.route_ids' => "Orán - Salta ya está en otra excepción del {$date->format('d/m/Y')}.",
            ])
            ->assertHasNoFormErrors(['service_exceptions.a.date', 'service_exceptions.b.date']);

        $this->assertDatabaseMissing('settings', ['key' => Setting::SERVICE_EXCEPTIONS]);
    }

    public function test_varias_rutas_repetidas_se_nombran_juntas(): void
    {
        $this->actingAs($this->admin);
        [$ida, $refuerzo] = $this->makeTwoRoutes();
        $date = today()->addMonth();
        $both = [(string) $ida->id, (string) $refuerzo->id];

        Livewire::test(TicketSettings::class)
            ->set('data.service_exceptions', [
                'a' => ['date' => $date->format('Y-m-d'), 'has_service' => '0', 'reason' => null, 'route_ids' => $both],
                'b' => ['date' => $date->format('Y-m-d'), 'has_service' => '1', 'reason' => null, 'route_ids' => $both],
            ])
            ->call('save')
            ->assertHasFormErrors([
                'service_exceptions.a.route_ids' => "Orán - Salta y Orán - Salta (Refuerzo) ya están en otra excepción del {$date->format('d/m/Y')}.",
            ]);
    }

    public function test_una_excepcion_para_todas_las_rutas_con_otra_del_mismo_dia_se_rechaza(): void
    {
        $this->actingAs($this->admin);
        [, $refuerzo] = $this->makeTwoRoutes();
        $date = today()->addMonth()->format('Y-m-d');
        $message = 'Una excepción para todas las rutas tiene que ser la única de su fecha. Elegí las rutas.';

        Livewire::test(TicketSettings::class)
            ->set('data.service_exceptions', [
                'a' => ['date' => $date, 'has_service' => '0', 'reason' => 'Navidad', 'route_ids' => []],
                'b' => ['date' => $date, 'has_service' => '1', 'reason' => null, 'route_ids' => [(string) $refuerzo->id]],
            ])
            ->call('save')
            ->assertHasFormErrors([
                'service_exceptions.a.date' => $message,
                'service_exceptions.b.date' => $message,
            ]);

        $this->assertDatabaseMissing('settings', ['key' => Setting::SERVICE_EXCEPTIONS]);
    }

    public function test_dos_excepciones_para_todas_las_rutas_el_mismo_dia_se_rechazan(): void
    {
        $this->actingAs($this->admin);
        $date = today()->addMonth()->format('Y-m-d');

        Livewire::test(TicketSettings::class)
            ->set('data.service_exceptions', [
                'a' => ['date' => $date, 'has_service' => '0', 'reason' => null],
                'b' => ['date' => $date, 'has_service' => '1', 'reason' => null],
            ])
            ->call('save')
            ->assertHasFormErrors(['service_exceptions.a.date' => 'Una excepción para todas las rutas tiene que ser la única de su fecha. Elegí las rutas.']);

        $this->assertDatabaseMissing('settings', ['key' => Setting::SERVICE_EXCEPTIONS]);
    }

    public function test_la_misma_ruta_en_fechas_distintas_se_guarda(): void
    {
        $this->actingAs($this->admin);
        [$ida] = $this->makeTwoRoutes();

        Livewire::test(TicketSettings::class)
            ->set('data.service_exceptions', [
                'a' => ['date' => today()->addMonth()->format('Y-m-d'), 'has_service' => '0', 'reason' => null, 'route_ids' => [(string) $ida->id]],
                'b' => ['date' => today()->addMonth()->addDay()->format('Y-m-d'), 'has_service' => '0', 'reason' => null, 'route_ids' => [(string) $ida->id]],
                'c' => ['date' => today()->addMonths(2)->format('Y-m-d'), 'has_service' => '0', 'reason' => null, 'route_ids' => []],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertCount(3, Setting::serviceExceptions());
    }

    /**
     * Ruta normal y refuerzo del mismo sentido.
     *
     * @return array{0: Route, 1: Route}
     */
    private function makeTwoRoutes(): array
    {
        $bus = Bus::create(['name' => 'Linea R', 'plate' => 'RRR111', 'seat_count' => 4, 'floors' => 1]);

        return [
            Route::create(['name' => 'Orán - Salta', 'bus_id' => $bus->id, 'is_active' => true]),
            Route::create(['name' => 'Orán - Salta (Refuerzo)', 'bus_id' => $bus->id, 'is_active' => true]),
        ];
    }

    // ====================== Setting API ======================

    public function test_setting_get_bool_defaults_y_set(): void
    {
        $this->assertFalse(Setting::getBool(Setting::REQUIRE_PASSWORD_TICKET_DELETE, false));

        $this->assertTrue(Setting::getBool('clave.inexistente', true));

        Setting::set(Setting::REQUIRE_PASSWORD_TICKET_DELETE, '1');
        $this->assertTrue(Setting::getBool(Setting::REQUIRE_PASSWORD_TICKET_DELETE));

        Setting::set(Setting::REQUIRE_PASSWORD_TICKET_DELETE, '0');
        $this->assertFalse(Setting::getBool(Setting::REQUIRE_PASSWORD_TICKET_DELETE));

        // set() sobrescribe en lugar de duplicar.
        Setting::set(Setting::REQUIRE_PASSWORD_TICKET_DELETE, '1');
        $this->assertSame(1, Setting::query()->where('key', Setting::REQUIRE_PASSWORD_TICKET_DELETE)->count());
    }

    public function test_el_color_principal_por_defecto_es_fucsia_y_un_valor_corrupto_no_rompe(): void
    {
        $this->assertSame('#c026d3', Setting::primaryColor());

        Setting::set(Setting::PRIMARY_COLOR, '#10288C');
        $this->assertSame('#10288c', Setting::primaryColor());

        Setting::set(Setting::PRIMARY_COLOR, 'azul');
        $this->assertSame('#c026d3', Setting::primaryColor());

        Setting::set(Setting::PRIMARY_COLOR, '#12345');
        $this->assertSame('#c026d3', Setting::primaryColor());
    }

    public function test_los_selectores_detallados_estan_apagados_por_defecto(): void
    {
        $this->assertFalse(Setting::selectoresDetallados());

        Setting::set(Setting::SELECTORES_DETALLADOS, '1');
        $this->assertTrue(Setting::selectoresDetallados());
    }

    // ====================== Líneas de contacto: lectura ======================

    public function test_sin_configuracion_no_hay_lineas_de_contacto(): void
    {
        $this->assertSame([], Setting::contactLines());
    }

    public function test_las_lineas_de_contacto_descartan_entradas_invalidas_y_recortan_al_maximo(): void
    {
        Setting::set(Setting::CONTACT_LINES, json_encode([
            ['name' => ' Orán ', 'phone' => ' 3878-804506 '],
            ['name' => 'Sin teléfono', 'phone' => '  '],
            'texto suelto',
            ['name' => '', 'phone' => '3873-309893'],
            ['name' => 'Salta', 'phone' => '387 4123456'],
            ['name' => 'Cuarta', 'phone' => '111111'],
        ]));

        $this->assertSame([
            ['name' => 'Orán', 'phone' => '3878-804506', 'dial' => '3878804506'],
            ['name' => null, 'phone' => '3873-309893', 'dial' => '3873309893'],
            ['name' => 'Salta', 'phone' => '387 4123456', 'dial' => '3874123456'],
        ], Setting::contactLines());
        $this->assertSame(3, Setting::CONTACT_LINES_MAX);
    }

    public function test_el_destino_del_enlace_conserva_solo_digitos_y_el_mas_inicial(): void
    {
        $this->assertSame('+5493878804506', Setting::dialablePhone('+54 9 (3878) 804-506'));
        $this->assertSame('3878804506', Setting::dialablePhone('(3878) 80-4506'));
    }

    // ====================== Líneas de contacto: página ======================

    public function test_guardar_lineas_de_contacto_conserva_el_orden_y_se_ven_al_recargar(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(TicketSettings::class)
            ->assertSee('Líneas de contacto')
            ->assertSet('data.contact_lines', [])
            ->set('data.contact_lines', [
                'a' => ['name' => 'Orán', 'phone' => '3878-804506'],
                'b' => ['name' => 'Tartagal', 'phone' => ' 3873-309893 '],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        Setting::flushCache();

        $this->assertSame([
            ['name' => 'Orán', 'phone' => '3878-804506', 'dial' => '3878804506'],
            ['name' => 'Tartagal', 'phone' => '3873-309893', 'dial' => '3873309893'],
        ], Setting::contactLines());

        Livewire::test(TicketSettings::class)
            ->assertSet('data.contact_lines', fn (array $items): bool => array_values($items) === [
                ['name' => 'Orán', 'phone' => '3878-804506'],
                ['name' => 'Tartagal', 'phone' => '3873-309893'],
            ]);
    }

    public function test_una_linea_sin_nombre_se_guarda_con_nombre_nulo(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(TicketSettings::class)
            ->set('data.contact_lines', ['a' => ['name' => '', 'phone' => '3878-804506']])
            ->call('save')
            ->assertHasNoFormErrors();

        Setting::flushCache();

        $this->assertNull(Setting::contactLines()[0]['name']);
    }

    public function test_un_telefono_con_letras_se_rechaza_sin_guardar(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(TicketSettings::class)
            ->set('data.contact_lines', ['a' => ['name' => 'Orán', 'phone' => 'llamar al 3878']])
            ->call('save')
            ->assertHasFormErrors(['contact_lines.a.phone' => 'regex'])
            ->assertSee('Ingresá un teléfono válido (solo números, espacios, guiones, paréntesis y +).');

        $this->assertDatabaseMissing('settings', ['key' => Setting::CONTACT_LINES]);
    }

    public function test_un_telefono_con_formato_internacional_se_acepta(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(TicketSettings::class)
            ->set('data.contact_lines', ['a' => ['name' => null, 'phone' => '+54 (3878) 804-506']])
            ->call('save')
            ->assertHasNoFormErrors();

        Setting::flushCache();

        $this->assertSame('+54 (3878) 804-506', Setting::contactLines()[0]['phone']);
        $this->assertSame('+543878804506', Setting::contactLines()[0]['dial']);
    }

    public function test_no_se_admiten_mas_lineas_que_el_maximo(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(TicketSettings::class)
            ->set('data.contact_lines', [
                'a' => ['name' => 'Uno', 'phone' => '111111'],
                'b' => ['name' => 'Dos', 'phone' => '222222'],
                'c' => ['name' => 'Tres', 'phone' => '333333'],
                'd' => ['name' => 'Cuatro', 'phone' => '444444'],
            ])
            ->call('save')
            ->assertHasFormErrors(['contact_lines' => 'max']);

        $this->assertDatabaseMissing('settings', ['key' => Setting::CONTACT_LINES]);
    }

    // ====================== Pestañas y errores ======================

    /**
     * Badge de cada pestaña, por label, tal como lo calcula el formulario.
     *
     * @return array<string, mixed>
     */
    // ====================== Panel de clientes ======================

    public function test_con_el_permiso_se_ve_la_pestana_clientes_desactivada_por_defecto(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());

        $component = Livewire::test(TicketSettings::class)
            ->assertSet('data.panel_clientes_activo', false)
            ->assertSee('Panel de clientes activo');

        $this->assertSame(
            ['Venta', 'Boleto', 'Calendario', 'Seguridad', 'Clientes', 'Apariencia'],
            array_keys($this->tabBadges($component)),
        );
    }

    public function test_sin_el_permiso_no_se_ve_la_pestana_clientes(): void
    {
        $this->actingAs($this->admin);

        $this->assertFalse($this->admin->can('settings.client_panel'));

        $component = Livewire::test(TicketSettings::class)
            ->assertDontSee('Panel de clientes activo');

        $this->assertSame(
            ['Venta', 'Boleto', 'Calendario', 'Seguridad'],
            array_keys($this->tabBadges($component)),
        );
    }

    public function test_con_el_permiso_se_activa_el_panel_de_clientes(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());

        Livewire::test(TicketSettings::class)
            ->set('data.panel_clientes_activo', true)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue(Setting::panelClientesActivo());
        $this->get('/clientes/login')->assertOk();

        Livewire::test(TicketSettings::class)
            ->assertSet('data.panel_clientes_activo', true)
            ->set('data.panel_clientes_activo', false)
            ->call('save');

        $this->assertFalse(Setting::panelClientesActivo());
    }

    public function test_sin_el_permiso_un_pedido_manipulado_no_cambia_el_panel(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(TicketSettings::class)
            ->set('data.panel_clientes_activo', true)
            ->set('data.require_password_ticket_delete', true)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue(Setting::getBool(Setting::REQUIRE_PASSWORD_TICKET_DELETE));
        $this->assertFalse(Setting::panelClientesActivo());
        $this->assertDatabaseMissing('settings', ['key' => Setting::PANEL_CLIENTES_ACTIVO]);
    }

    // ====================== Anticipación mínima de los clientes ======================

    public function test_la_anticipacion_muestra_24_horas_por_defecto(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        Setting::set(Setting::PANEL_CLIENTES_ACTIVO, '1');

        Livewire::test(TicketSettings::class)
            ->assertSet('data.client_advance_notice_hours', 24)
            ->assertSee('Anticipación mínima para elegir fecha');
    }

    public function test_la_anticipacion_se_guarda_incluido_cero(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        Setting::set(Setting::PANEL_CLIENTES_ACTIVO, '1');

        Livewire::test(TicketSettings::class)
            ->set('data.client_advance_notice_hours', 48)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(48, Setting::clientAdvanceNoticeHours());

        Livewire::test(TicketSettings::class)
            ->assertSet('data.client_advance_notice_hours', 48)
            ->set('data.client_advance_notice_hours', 0)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(0, Setting::clientAdvanceNoticeHours());
        $this->assertFalse(\App\Support\ClientAdvanceNotice::enabled());
    }

    /**
     * @return array<string, array{0: mixed, 1: string}>
     */
    public static function invalidAdvanceNoticeValues(): array
    {
        return [
            'texto' => ['abc', 'numeric'],
            'decimal' => [1.5, 'integer'],
            'negativo' => [-1, 'min'],
            'mayor al máximo' => [721, 'max'],
            'vacío' => [null, 'required'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidAdvanceNoticeValues')]
    public function test_la_anticipacion_rechaza_valores_invalidos(mixed $value, string $rule): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        Setting::set(Setting::PANEL_CLIENTES_ACTIVO, '1');
        Setting::set(Setting::CLIENT_ADVANCE_NOTICE_HOURS, '48');

        Livewire::test(TicketSettings::class)
            ->set('data.client_advance_notice_hours', $value)
            ->call('save')
            ->assertHasFormErrors(['client_advance_notice_hours' => $rule]);

        $this->assertSame(48, Setting::clientAdvanceNoticeHours(), 'Un valor inválido no se guarda.');
    }

    public function test_el_error_de_la_anticipacion_esta_en_voseo(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        Setting::set(Setting::PANEL_CLIENTES_ACTIVO, '1');

        Livewire::test(TicketSettings::class)
            ->set('data.client_advance_notice_hours', null)
            ->call('save')
            ->assertSee('Ingresá la cantidad de horas.');
    }

    public function test_la_anticipacion_no_se_ve_con_el_panel_apagado_y_aparece_al_encenderlo(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());

        Livewire::test(TicketSettings::class)
            ->assertSet('data.panel_clientes_activo', false)
            ->assertDontSee('Anticipación mínima para elegir fecha')
            ->set('data.panel_clientes_activo', true)
            ->assertSee('Anticipación mínima para elegir fecha');
    }

    public function test_guardar_con_el_campo_oculto_conserva_el_valor_y_no_lo_valida(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        Setting::set(Setting::CLIENT_ADVANCE_NOTICE_HOURS, '48');

        // Panel apagado: el campo no se muestra, ni se exige ni se pisa.
        Livewire::test(TicketSettings::class)
            ->set('data.panel_clientes_activo', false)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(48, Setting::clientAdvanceNoticeHours());
    }

    public function test_sin_el_permiso_un_pedido_manipulado_no_cambia_la_anticipacion(): void
    {
        $this->actingAs($this->admin);
        Setting::set(Setting::CLIENT_ADVANCE_NOTICE_HOURS, '48');

        Livewire::test(TicketSettings::class)
            ->set('data.panel_clientes_activo', true)
            ->set('data.client_advance_notice_hours', 2)
            ->set('data.require_password_ticket_delete', true)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(48, Setting::clientAdvanceNoticeHours());
    }

    public function test_la_anticipacion_pertenece_a_la_pestana_clientes(): void
    {
        $this->assertContains('client_advance_notice_hours', TicketSettings::TAB_FIELDS['Clientes']);
    }

    // ====================== Apariencia ======================

    /**
     * Ruta para el calendario, en un colectivo propio.
     */
    private function makeCalendarRoute(string $name, bool $active = true): Route
    {
        $bus = Bus::create(['name' => "Colectivo {$name}", 'plate' => strtoupper(substr(md5($name), 0, 7)), 'seat_count' => 4, 'floors' => 1]);

        return Route::create(['name' => $name, 'bus_id' => $bus->id, 'is_active' => $active]);
    }

    private function adminWithPermissions(string ...$permissions): User
    {
        Permissions::syncToDatabase();

        $this->admin->givePermissionTo($permissions);

        return $this->admin->refresh();
    }

    public function test_con_el_permiso_de_apariencia_se_ve_su_pestana_al_final(): void
    {
        $this->actingAs($this->adminWithPermissions(TicketSettings::APPEARANCE_PERMISSION));

        $component = Livewire::test(TicketSettings::class)
            ->assertSee('Color principal');

        $this->assertSame(
            ['Venta', 'Boleto', 'Calendario', 'Seguridad', 'Apariencia'],
            array_keys($this->tabBadges($component)),
        );
    }

    public function test_con_los_dos_permisos_se_ven_clientes_y_apariencia_en_orden(): void
    {
        $this->actingAs($this->adminWithPermissions(
            TicketSettings::CLIENT_PANEL_PERMISSION,
            TicketSettings::APPEARANCE_PERMISSION,
        ));

        $this->assertSame(
            ['Venta', 'Boleto', 'Calendario', 'Seguridad', 'Clientes', 'Apariencia'],
            array_keys($this->tabBadges(Livewire::test(TicketSettings::class))),
        );
    }

    public function test_sin_el_permiso_de_apariencia_no_se_ve_su_pestana(): void
    {
        $this->actingAs($this->admin);

        $this->assertFalse($this->admin->can(TicketSettings::APPEARANCE_PERMISSION));

        $component = Livewire::test(TicketSettings::class)
            ->assertDontSee('Color principal');

        $this->assertArrayNotHasKey('Apariencia', $this->tabBadges($component));
    }

    public function test_sin_configurar_el_color_principal_es_fucsia_y_la_vista_previa_lo_muestra(): void
    {
        $this->actingAs($this->adminWithPermissions(TicketSettings::APPEARANCE_PERMISSION));

        Livewire::test(TicketSettings::class)
            ->assertSet('data.primary_color', '#c026d3')
            ->assertSeeHtml('background-color: #c026d3');
    }

    public function test_la_vista_previa_muestra_el_color_elegido_sin_guardarlo(): void
    {
        $this->actingAs($this->adminWithPermissions(TicketSettings::APPEARANCE_PERMISSION));

        Livewire::test(TicketSettings::class)
            ->set('data.primary_color', '#10288c')
            ->assertSeeHtml('background-color: #10288c');

        $this->assertSame('#c026d3', Setting::primaryColor());
        $this->assertDatabaseMissing('settings', ['key' => Setting::PRIMARY_COLOR]);
    }

    public function test_con_el_permiso_se_guarda_el_color_principal(): void
    {
        $this->actingAs($this->adminWithPermissions(TicketSettings::APPEARANCE_PERMISSION));

        Livewire::test(TicketSettings::class)
            ->set('data.primary_color', '#10288C')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('#10288c', Setting::primaryColor());

        Livewire::test(TicketSettings::class)
            ->assertSet('data.primary_color', '#10288c');
    }

    public function test_un_color_invalido_se_rechaza_en_espanol_sin_guardar_nada(): void
    {
        $this->actingAs($this->adminWithPermissions(TicketSettings::APPEARANCE_PERMISSION));

        foreach (['azul', '#12345'] as $invalidColor) {
            Livewire::test(TicketSettings::class)
                ->set('data.venta_limite_horas', 8)
                ->set('data.primary_color', $invalidColor)
                ->call('save')
                ->assertHasFormErrors(['primary_color' => 'regex'])
                ->assertSee('Elegí un color válido');

            $this->assertSame(Setting::VENTA_LIMITE_HORAS_DEFAULT, Setting::ventaLimiteHoras());
            $this->assertDatabaseMissing('settings', ['key' => Setting::PRIMARY_COLOR]);
        }
    }

    public function test_sin_el_permiso_un_pedido_manipulado_no_cambia_el_color(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(TicketSettings::class)
            ->set('data.primary_color', '#10288c')
            ->set('data.require_password_ticket_delete', true)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue(Setting::getBool(Setting::REQUIRE_PASSWORD_TICKET_DELETE));
        $this->assertSame('#c026d3', Setting::primaryColor());
        $this->assertDatabaseMissing('settings', ['key' => Setting::PRIMARY_COLOR]);
    }

    // ====================== Selectores de origen y destino ======================

    public function test_con_el_permiso_se_ven_los_selectores_apagados_por_defecto_en_venta(): void
    {
        $this->actingAs($this->adminWithPermissions(TicketSettings::SALE_SELECTORS_PERMISSION));

        $component = Livewire::test(TicketSettings::class)
            ->assertSet('data.selectores_detallados', false)
            ->assertSee('Selectores de origen y destino detallados')
            ->assertSee('Venta con acompañante')
            ->assertSee('Venta fuera de término');

        // Es una sección de Venta, no una pestaña nueva.
        $this->assertSame(
            ['Venta', 'Boleto', 'Calendario', 'Seguridad'],
            array_keys($this->tabBadges($component)),
        );
    }

    public function test_sin_el_permiso_no_se_ve_la_seccion_de_selectores(): void
    {
        $this->actingAs($this->admin);

        $this->assertFalse($this->admin->can(TicketSettings::SALE_SELECTORS_PERMISSION));

        Livewire::test(TicketSettings::class)
            ->assertDontSee('Selectores de origen y destino detallados');
    }

    public function test_con_el_permiso_se_prenden_y_apagan_los_selectores_detallados(): void
    {
        $this->actingAs($this->adminWithPermissions(TicketSettings::SALE_SELECTORS_PERMISSION));

        Livewire::test(TicketSettings::class)
            ->set('data.selectores_detallados', true)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue(Setting::selectoresDetallados());

        Livewire::test(TicketSettings::class)
            ->assertSet('data.selectores_detallados', true)
            ->set('data.selectores_detallados', false)
            ->call('save');

        $this->assertFalse(Setting::selectoresDetallados());
    }

    public function test_sin_el_permiso_un_pedido_manipulado_no_cambia_los_selectores(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(TicketSettings::class)
            ->set('data.selectores_detallados', true)
            ->set('data.require_password_ticket_delete', true)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue(Setting::getBool(Setting::REQUIRE_PASSWORD_TICKET_DELETE));
        $this->assertFalse(Setting::selectoresDetallados());
        $this->assertDatabaseMissing('settings', ['key' => Setting::SELECTORES_DETALLADOS]);
    }

    // ====================== Observaciones de la venta ======================

    public function test_las_observaciones_estan_apagadas_por_defecto(): void
    {
        $this->assertFalse(Setting::observacionesActivas());

        Setting::set(Setting::OBSERVACIONES_VENTA, '1');
        $this->assertTrue(Setting::observacionesActivas());
    }

    public function test_con_el_permiso_se_ve_la_seccion_de_observaciones_apagada_en_venta(): void
    {
        $this->actingAs($this->adminWithPermissions(TicketSettings::SALE_OBSERVATIONS_PERMISSION));

        $component = Livewire::test(TicketSettings::class)
            ->assertSet('data.observaciones_activas', false)
            ->assertSee('Observaciones en la venta')
            ->assertSee('Venta con acompañante');

        // Es una sección de Venta, no una pestaña nueva.
        $this->assertSame(
            ['Venta', 'Boleto', 'Calendario', 'Seguridad'],
            array_keys($this->tabBadges($component)),
        );
        $this->assertContains('observaciones_activas', TicketSettings::TAB_FIELDS['Venta']);
    }

    public function test_sin_el_permiso_no_se_ve_la_seccion_de_observaciones(): void
    {
        $this->actingAs($this->admin);

        $this->assertFalse($this->admin->can(TicketSettings::SALE_OBSERVATIONS_PERMISSION));

        Livewire::test(TicketSettings::class)
            ->assertDontSee('Observaciones en la venta');
    }

    public function test_con_el_permiso_se_prenden_y_apagan_las_observaciones(): void
    {
        $this->actingAs($this->adminWithPermissions(TicketSettings::SALE_OBSERVATIONS_PERMISSION));

        Livewire::test(TicketSettings::class)
            ->set('data.observaciones_activas', true)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue(Setting::observacionesActivas());

        Livewire::test(TicketSettings::class)
            ->assertSet('data.observaciones_activas', true)
            ->set('data.observaciones_activas', false)
            ->call('save');

        $this->assertFalse(Setting::observacionesActivas());
    }

    public function test_sin_el_permiso_un_pedido_manipulado_no_cambia_las_observaciones(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(TicketSettings::class)
            ->set('data.observaciones_activas', true)
            ->set('data.require_password_ticket_delete', true)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue(Setting::getBool(Setting::REQUIRE_PASSWORD_TICKET_DELETE));
        $this->assertFalse(Setting::observacionesActivas());
        $this->assertDatabaseMissing('settings', ['key' => Setting::OBSERVACIONES_VENTA]);
    }

    // ====================== Precio fijo de los boletos ======================

    private function fixedPriceAdmin(): User
    {
        return $this->adminWithPermissions(TicketSettings::FIXED_PRICE_PERMISSION);
    }

    /**
     * Fila de la grilla de períodos como la manda el formulario.
     *
     * @return array{desde: ?string, boleto: mixed, seguro: mixed}
     */
    private function period(?string $from, mixed $base = '5000', mixed $insurance = '800'): array
    {
        return ['desde' => $from, 'boleto' => $base, 'seguro' => $insurance];
    }

    /**
     * Períodos tal como quedaron guardados en el JSON, sin pasar por la
     * lectura: así se ve que un período sin clases se guarda igual que antes.
     *
     * @return list<array<string, mixed>>
     */
    private function storedPeriods(): array
    {
        return json_decode((string) Setting::query()->where('key', Setting::PRECIO_FIJO_PERIODOS)->value('value'), true) ?? [];
    }

    // ====================== Precio por clase de asiento ======================

    /** Asigna la clase a un asiento activo de un colectivo nuevo. */
    private function assignSeatClass(SeatClass $class, bool $active = true): void
    {
        $bus = Bus::create(['name' => 'Clases '.$class->id, 'plate' => 'CL'.$class->id, 'seat_count' => 1, 'floors' => 1]);
        Seat::create(['bus_id' => $bus->id, 'seat_number' => 1, 'floor' => '1', 'row' => 0, 'column' => 0, 'is_active' => $active, 'seat_class_id' => $class->id]);
    }

    public function test_la_grilla_muestra_una_columna_por_clase(): void
    {
        Carbon::setTestNow('2026-11-21 10:00');
        SeatClass::factory()->create(['name' => 'Planta baja']);
        SeatClass::factory()->create(['name' => 'Planta alta']);
        Setting::set(Setting::PRECIO_FIJO_ACTIVO, '1');
        $this->setFixedPricePeriods([['desde' => '2026-11-20', 'boleto' => 16000, 'seguro' => 6000]]);
        $this->actingAs($this->fixedPriceAdmin());

        Livewire::test(TicketSettings::class)
            ->assertSeeInOrder(['Desde', 'Precio del boleto', 'Planta alta', 'Planta baja', 'Seguro para menores']);
    }

    public function test_sin_clases_la_grilla_y_el_guardado_quedan_como_antes(): void
    {
        Carbon::setTestNow('2026-11-21 10:00');
        Setting::set(Setting::PRECIO_FIJO_ACTIVO, '1');
        $this->setFixedPricePeriods([['desde' => '2026-11-20', 'boleto' => 16000, 'seguro' => 6000]]);
        $this->actingAs($this->fixedPriceAdmin());

        Livewire::test(TicketSettings::class)
            ->assertDontSee('Planta baja')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame([['desde' => '2026-11-20', 'boleto' => 16000, 'seguro' => 6000]], $this->storedPeriods());
        $this->assertSame(16000, FixedTicketPrice::forPassage(withChild: false, isRoundTrip: false));
        $this->assertSame(44000, FixedTicketPrice::forPassage(withChild: true, isRoundTrip: true));
    }

    public function test_se_guarda_y_se_relee_el_precio_de_cada_clase(): void
    {
        Carbon::setTestNow('2026-11-21 10:00');
        $alta = SeatClass::factory()->create(['name' => 'Planta alta']);
        $baja = SeatClass::factory()->create(['name' => 'Planta baja']);
        $this->actingAs($this->fixedPriceAdmin());

        Livewire::test(TicketSettings::class)
            ->set('data.precio_fijo_activo', true)
            ->set('data.precio_fijo_periodos', ['a' => $this->period('2026-11-20', '16000', '6000') + ['clases' => [$alta->id => '14000', $baja->id => '']]])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(
            [['desde' => '2026-11-20', 'boleto' => 16000, 'seguro' => 6000, 'clases' => [$alta->id => 14000]]],
            Setting::precioFijoPeriodos(),
        );

        $reloaded = Livewire::test(TicketSettings::class);
        $key = $this->periodKey($reloaded, '2026-11-20');
        $reloaded
            ->assertSet("data.precio_fijo_periodos.{$key}.clases.{$alta->id}", 14000)
            ->assertSet("data.precio_fijo_periodos.{$key}.clases.{$baja->id}", null);
    }

    public function test_el_precio_de_una_clase_no_acepta_centavos(): void
    {
        Carbon::setTestNow('2026-11-21 10:00');
        $baja = SeatClass::factory()->create(['name' => 'Planta baja']);
        $this->actingAs($this->fixedPriceAdmin());

        Livewire::test(TicketSettings::class)
            ->set('data.precio_fijo_activo', true)
            ->set('data.precio_fijo_periodos', ['a' => $this->period('2026-11-20') + ['clases' => [$baja->id => '18000.50']]])
            ->call('save')
            ->assertHasErrors(["data.precio_fijo_periodos.a.clases.{$baja->id}" => 'El monto tiene que ser un número entero, sin centavos.']);

        $this->assertSame([], Setting::precioFijoPeriodos());
    }

    public function test_una_clase_en_uso_sin_precio_en_el_vigente_no_guarda(): void
    {
        Carbon::setTestNow('2026-11-21 10:00');
        $baja = SeatClass::factory()->create(['name' => 'Planta baja']);
        $this->assignSeatClass($baja);
        $this->actingAs($this->fixedPriceAdmin());

        $component = Livewire::test(TicketSettings::class)
            ->set('data.precio_fijo_activo', true)
            ->set('data.precio_fijo_periodos', ['a' => $this->period('2026-11-20') + ['clases' => [$baja->id => '']]])
            ->call('save');

        $this->assertSame(
            ['Planta baja está asignada a asientos: cargá su precio.'],
            $component->errors()->get("data.precio_fijo_periodos.a.clases.{$baja->id}"),
        );
        $this->assertFalse(Setting::precioFijoActivo());
    }

    public function test_una_clase_en_uso_sin_precio_en_un_periodo_futuro_no_guarda(): void
    {
        Carbon::setTestNow('2026-11-21 10:00');
        $baja = SeatClass::factory()->create(['name' => 'Planta baja']);
        $this->assignSeatClass($baja);
        $this->actingAs($this->fixedPriceAdmin());

        $component = Livewire::test(TicketSettings::class)
            ->set('data.precio_fijo_activo', true)
            ->set('data.precio_fijo_periodos', [
                'a' => $this->period('2026-11-20') + ['clases' => [$baja->id => '18000']],
                'b' => $this->period('2026-12-02') + ['clases' => [$baja->id => null]],
            ])
            ->call('save')
            ->assertHasNoErrors(["data.precio_fijo_periodos.a.clases.{$baja->id}"]);

        $this->assertSame(
            ['Planta baja está asignada a asientos: cargá su precio.'],
            $component->errors()->get("data.precio_fijo_periodos.b.clases.{$baja->id}"),
        );

        $this->assertSame([], Setting::precioFijoPeriodos());
    }

    public function test_un_periodo_pasado_sin_precio_de_clase_se_guarda(): void
    {
        Carbon::setTestNow('2026-11-21 10:00');
        $baja = SeatClass::factory()->create(['name' => 'Planta baja']);
        $this->assignSeatClass($baja);
        $this->actingAs($this->fixedPriceAdmin());

        Livewire::test(TicketSettings::class)
            ->set('data.precio_fijo_activo', true)
            ->set('data.precio_fijo_periodos', [
                'a' => $this->period('2026-11-01') + ['clases' => [$baja->id => '']],
                'b' => $this->period('2026-11-20') + ['clases' => [$baja->id => '18000']],
            ])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(
            [['desde' => '2026-11-01', 'boleto' => 5000, 'seguro' => 800], ['desde' => '2026-11-20', 'boleto' => 5000, 'seguro' => 800, 'clases' => [$baja->id => 18000]]],
            $this->storedPeriods(),
        );
    }

    public function test_una_clase_sin_asientos_activos_puede_quedar_sin_precio(): void
    {
        Carbon::setTestNow('2026-11-21 10:00');
        $cama = SeatClass::factory()->create(['name' => 'Cama']);
        $this->assignSeatClass($cama, active: false);
        $this->actingAs($this->fixedPriceAdmin());

        Livewire::test(TicketSettings::class)
            ->set('data.precio_fijo_activo', true)
            ->set('data.precio_fijo_periodos', ['a' => $this->period('2026-11-20') + ['clases' => [$cama->id => '']]])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue(Setting::precioFijoActivo());
    }

    public function test_el_precio_de_una_clase_borrada_deja_de_guardarse(): void
    {
        Carbon::setTestNow('2026-11-21 10:00');
        $cama = SeatClass::factory()->create(['name' => 'Cama']);
        Setting::set(Setting::PRECIO_FIJO_ACTIVO, '1');
        $this->setFixedPricePeriods([['desde' => '2026-11-20', 'boleto' => 16000, 'seguro' => 6000, 'clases' => [$cama->id => 25000]]]);
        $ticket = $this->ticketWithClass($cama);
        $cama->delete();
        $this->actingAs($this->fixedPriceAdmin());

        Livewire::test(TicketSettings::class)
            ->assertDontSee('Cama')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame([['desde' => '2026-11-20', 'boleto' => 16000, 'seguro' => 6000]], $this->storedPeriods());
        $this->assertSame(25000, $ticket->fresh()->seat_class_price);
        $this->assertSame('Cama', $ticket->fresh()->seat_class_name);
    }

    /** Boleto ya vendido que registró la clase. */
    private function ticketWithClass(SeatClass $class): Ticket
    {
        $ticket = $this->legacyTicketSoldAt('2026-11-20 10:00:00', Ticket::PRICE_MODE_FIXED);
        $ticket->update(['seat_class_id' => $class->id, 'seat_class_name' => $class->name, 'seat_class_price' => 25000]);

        return $ticket->fresh();
    }

    /**
     * La grilla muestra el aviso de cobertura de hoy. Se compara el texto en
     * el error bag: `assertHasErrors` corta el mensaje en los dos puntos.
     */
    private function assertNoCurrentPeriodError(Testable $component): void
    {
        $component->assertHasErrors(['data.precio_fijo_periodos']);

        $this->assertContains(
            'Tiene que haber un precio vigente para hoy: cargá un período que empiece hoy o antes.',
            $component->errors()->get('data.precio_fijo_periodos'),
        );
    }

    public function test_con_el_permiso_se_ve_la_seccion_de_precio_fijo_apagada_y_sin_periodos(): void
    {
        $this->actingAs($this->fixedPriceAdmin());

        $component = Livewire::test(TicketSettings::class)
            ->assertSet('data.precio_fijo_activo', false)
            ->assertSet('data.precio_fijo_periodos', [])
            ->assertSee('Precio de los boletos')
            ->assertSee('Precio fijo activo')
            ->assertDontSee('Períodos de precio')
            ->assertDontSee('Seguro para menores');

        $this->assertSame(
            ['Venta', 'Boleto', 'Calendario', 'Seguridad'],
            array_keys($this->tabBadges($component)),
        );
        $this->assertContains('precio_fijo_activo', TicketSettings::TAB_FIELDS['Venta']);
        $this->assertContains('precio_fijo_periodos', TicketSettings::TAB_FIELDS['Venta']);
        $this->assertNotContains('precio_fijo_boleto', TicketSettings::TAB_FIELDS['Venta']);
        $this->assertNotContains('precio_fijo_seguro_menor', TicketSettings::TAB_FIELDS['Venta']);
    }

    public function test_sin_el_permiso_no_se_ve_la_seccion_de_precio_fijo(): void
    {
        $this->actingAs($this->admin);

        $this->assertFalse($this->admin->can(TicketSettings::FIXED_PRICE_PERMISSION));

        Livewire::test(TicketSettings::class)
            ->assertDontSee('Precio de los boletos')
            ->assertDontSee('Precio fijo activo')
            ->assertDontSee('Períodos de precio');
    }

    public function test_con_el_permiso_se_prende_el_precio_fijo_con_un_periodo(): void
    {
        Carbon::setTestNow('2026-11-21 10:00');
        $this->actingAs($this->fixedPriceAdmin());

        Livewire::test(TicketSettings::class)
            ->set('data.precio_fijo_activo', true)
            ->assertSee('Períodos de precio')
            ->set('data.precio_fijo_periodos', ['a' => $this->period('2026-11-21')])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue(Setting::precioFijoActivo());
        $this->assertSame([['desde' => '2026-11-21', 'boleto' => 5000, 'seguro' => 800]], $this->storedPeriods());
        $this->assertSame(5800, FixedTicketPrice::forPassage(withChild: true, isRoundTrip: false));
    }

    public function test_la_grilla_muestra_el_hasta_calculado(): void
    {
        Carbon::setTestNow('2026-11-21 10:00');
        Setting::set(Setting::PRECIO_FIJO_ACTIVO, '1');
        $this->setFixedPricePeriods([
            ['desde' => '2026-11-20', 'boleto' => 70000, 'seguro' => 5000],
            ['desde' => '2026-12-02', 'boleto' => 160000, 'seguro' => 8000],
        ]);
        $this->actingAs($this->fixedPriceAdmin());

        Livewire::test(TicketSettings::class)
            ->assertSeeInOrder([
                'Desde 20/11/2026 · Hasta 01/12/2026',
                'Desde 02/12/2026 · en adelante',
            ]);
    }

    public function test_la_grilla_marca_solo_el_periodo_vigente(): void
    {
        Carbon::setTestNow('2026-11-25 10:00');
        Setting::set(Setting::PRECIO_FIJO_ACTIVO, '1');
        $this->setFixedPricePeriods([
            ['desde' => '2026-11-01', 'boleto' => 60000, 'seguro' => 4000],
            ['desde' => '2026-11-20', 'boleto' => 70000, 'seguro' => 5000],
            ['desde' => '2026-12-02', 'boleto' => 160000, 'seguro' => 8000],
        ]);
        $this->actingAs($this->fixedPriceAdmin());

        $html = Livewire::test(TicketSettings::class)->html();

        $this->assertSame(1, substr_count($html, '· Vigente'));
        $this->assertStringContainsString('Desde 20/11/2026 · Hasta 01/12/2026 · Vigente', $html);
    }

    public function test_el_hasta_refleja_la_grilla_sin_guardar(): void
    {
        Carbon::setTestNow('2026-11-21 10:00');
        $this->actingAs($this->fixedPriceAdmin());

        Livewire::test(TicketSettings::class)
            ->set('data.precio_fijo_activo', true)
            ->set('data.precio_fijo_periodos', [
                'a' => $this->period('2026-12-02'),
                'b' => $this->period('2026-11-20'),
            ])
            ->assertSee('Desde 20/11/2026 · Hasta 01/12/2026 · Vigente')
            ->assertSee('Desde 02/12/2026 · en adelante');
    }

    public function test_los_periodos_se_guardan_ordenados_y_se_conservan_los_pasados(): void
    {
        Carbon::setTestNow('2026-11-21 10:00');
        $this->actingAs($this->fixedPriceAdmin());

        Livewire::test(TicketSettings::class)
            ->set('data.precio_fijo_activo', true)
            ->set('data.precio_fijo_periodos', [
                'a' => $this->period('2026-12-02', '160000', '8000'),
                'b' => $this->period('2026-11-20', '70000', '5000'),
                'c' => $this->period('2026-10-01', '50000', '3000'),
            ])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(
            ['2026-10-01', '2026-11-20', '2026-12-02'],
            array_column(Setting::precioFijoPeriodos(), 'desde'),
        );
        $this->assertSame(
            ['2026-10-01', '2026-11-20', '2026-12-02'],
            array_column(json_decode(Setting::query()->where('key', Setting::PRECIO_FIJO_PERIODOS)->value('value'), true), 'desde'),
        );

        // Al recargar, la grilla muestra primero el período más antiguo.
        Livewire::test(TicketSettings::class)
            ->assertSeeInOrder(['Desde 01/10/2026', 'Desde 20/11/2026', 'Desde 02/12/2026']);
    }

    public function test_apagar_el_precio_fijo_conserva_los_periodos(): void
    {
        Carbon::setTestNow('2026-11-21 10:00');
        Setting::set(Setting::PRECIO_FIJO_ACTIVO, '1');
        $periods = [
            ['desde' => '2026-11-20', 'boleto' => 70000, 'seguro' => 5000],
            ['desde' => '2026-12-02', 'boleto' => 160000, 'seguro' => 8000],
        ];
        $this->setFixedPricePeriods($periods);
        $this->actingAs($this->fixedPriceAdmin());

        Livewire::test(TicketSettings::class)
            ->set('data.precio_fijo_activo', false)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertFalse(Setting::precioFijoActivo());
        $this->assertSame($periods, $this->storedPeriods());

        Livewire::test(TicketSettings::class)
            ->set('data.precio_fijo_activo', true)
            ->assertSee('Desde 20/11/2026 · Hasta 01/12/2026')
            ->assertSee('Desde 02/12/2026 · en adelante');
    }

    public function test_apagado_no_valida_los_periodos(): void
    {
        Carbon::setTestNow('2026-11-21 10:00');
        Setting::set(Setting::PRECIO_FIJO_ACTIVO, '1');
        $this->setFixedPricePeriods([['desde' => '2026-11-20', 'boleto' => 5000, 'seguro' => 800]]);
        $this->actingAs($this->fixedPriceAdmin());

        Livewire::test(TicketSettings::class)
            ->set('data.precio_fijo_activo', false)
            ->set('data.precio_fijo_periodos', ['a' => $this->period('2026-12-02', '0', '-1')])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertFalse(Setting::precioFijoActivo());
        $this->assertSame([['desde' => '2026-11-20', 'boleto' => 5000, 'seguro' => 800]], $this->storedPeriods());
    }

    public function test_prender_el_precio_fijo_sin_periodos_no_guarda_nada(): void
    {
        Carbon::setTestNow('2026-11-21 10:00');
        $this->actingAs($this->fixedPriceAdmin());

        Livewire::test(TicketSettings::class)
            ->set('data.venta_limite_horas', 8)
            ->set('data.precio_fijo_activo', true)
            ->call('save')
            ->tap(fn (Testable $component) => $this->assertNoCurrentPeriodError($component));

        $this->assertFalse(Setting::precioFijoActivo());
        $this->assertSame(Setting::VENTA_LIMITE_HORAS_DEFAULT, Setting::ventaLimiteHoras());
    }

    public function test_prender_sin_el_precio_del_boleto_no_guarda_nada(): void
    {
        Carbon::setTestNow('2026-11-21 10:00');
        $this->actingAs($this->fixedPriceAdmin());

        Livewire::test(TicketSettings::class)
            ->set('data.venta_limite_horas', 8)
            ->set('data.precio_fijo_activo', true)
            ->set('data.precio_fijo_periodos', ['a' => $this->period('2026-11-21', '', '800')])
            ->call('save')
            ->assertHasErrors(['data.precio_fijo_periodos.a.boleto' => 'Ingresá el precio del boleto.']);

        $this->assertFalse(Setting::precioFijoActivo());
        $this->assertSame([], Setting::precioFijoPeriodos());
        $this->assertSame(Setting::VENTA_LIMITE_HORAS_DEFAULT, Setting::ventaLimiteHoras());
    }

    public function test_un_periodo_sin_fecha_no_guarda_nada(): void
    {
        Carbon::setTestNow('2026-11-21 10:00');
        $this->actingAs($this->fixedPriceAdmin());

        Livewire::test(TicketSettings::class)
            ->set('data.precio_fijo_activo', true)
            ->set('data.precio_fijo_periodos', [
                'a' => $this->period('2026-11-21'),
                'b' => $this->period(null),
            ])
            ->call('save')
            ->assertHasErrors(['data.precio_fijo_periodos.b.desde' => 'Ingresá la fecha desde la que rige el período.']);

        $this->assertFalse(Setting::precioFijoActivo());
        $this->assertSame([], Setting::precioFijoPeriodos());
    }

    public function test_dos_periodos_con_el_mismo_desde_no_se_guardan(): void
    {
        Carbon::setTestNow('2026-11-21 10:00');
        $this->actingAs($this->fixedPriceAdmin());

        Livewire::test(TicketSettings::class)
            ->set('data.precio_fijo_activo', true)
            ->set('data.precio_fijo_periodos', [
                'a' => $this->period('2026-11-21'),
                'b' => $this->period('2026-12-02'),
                'c' => $this->period('2026-12-02', '9000'),
            ])
            ->call('save')
            ->assertHasErrors(['data.precio_fijo_periodos.b.desde' => 'Hay más de un período que empieza el mismo día.']);

        $this->assertFalse(Setting::precioFijoActivo());
        $this->assertSame([], Setting::precioFijoPeriodos());
    }

    /**
     * @return array<string, array{string, string, string, string}>
     */
    public static function invalidFixedPriceAmounts(): array
    {
        return [
            'precio en cero' => ['boleto', '0', '800', 'El monto tiene que ser de al menos $1.'],
            'precio con centavos' => ['boleto', '5000.50', '800', 'El monto tiene que ser un número entero, sin centavos.'],
            'seguro fuera de rango' => ['seguro', '5000', '1000000', 'El monto no puede ser mayor a $999.999.'],
            'seguro negativo' => ['seguro', '5000', '-1', 'El monto no puede ser negativo.'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidFixedPriceAmounts')]
    public function test_los_montos_invalidos_del_precio_fijo_no_se_guardan(string $field, string $price, string $insurance, string $message): void
    {
        Carbon::setTestNow('2026-11-21 10:00');
        $this->actingAs($this->fixedPriceAdmin());

        Livewire::test(TicketSettings::class)
            ->set('data.precio_fijo_activo', true)
            ->set('data.precio_fijo_periodos', ['a' => $this->period('2026-11-21', $price, $insurance)])
            ->call('save')
            ->assertHasErrors(["data.precio_fijo_periodos.a.{$field}" => $message]);

        $this->assertFalse(Setting::precioFijoActivo());
        $this->assertDatabaseMissing('settings', ['key' => Setting::PRECIO_FIJO_PERIODOS]);
    }

    public function test_el_seguro_en_cero_se_guarda(): void
    {
        Carbon::setTestNow('2026-11-21 10:00');
        $this->actingAs($this->fixedPriceAdmin());

        Livewire::test(TicketSettings::class)
            ->set('data.precio_fijo_activo', true)
            ->set('data.precio_fijo_periodos', ['a' => $this->period('2026-11-21', '5000', '0')])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue(Setting::precioFijoActivo());
        $this->assertSame(5000, FixedTicketPrice::forPassage(withChild: true, isRoundTrip: false));
    }

    // ---------------------- Cobertura del día de hoy ----------------------

    public function test_prender_solo_con_periodos_futuros_no_guarda_nada(): void
    {
        Carbon::setTestNow('2026-11-21 10:00');
        $this->actingAs($this->fixedPriceAdmin());

        Livewire::test(TicketSettings::class)
            ->set('data.venta_limite_horas', 8)
            ->set('data.precio_fijo_activo', true)
            ->set('data.precio_fijo_periodos', ['a' => $this->period('2026-12-02')])
            ->call('save')
            ->tap(fn (Testable $component) => $this->assertNoCurrentPeriodError($component))
            ->assertNotified('No se guardaron los cambios');

        $this->assertFalse(Setting::precioFijoActivo());
        $this->assertSame([], Setting::precioFijoPeriodos());
        $this->assertSame(Setting::VENTA_LIMITE_HORAS_DEFAULT, Setting::ventaLimiteHoras());
    }

    public function test_borrar_el_periodo_vigente_sin_otro_anterior_no_guarda(): void
    {
        Carbon::setTestNow('2026-11-21 10:00');
        Setting::set(Setting::PRECIO_FIJO_ACTIVO, '1');
        $periods = [
            ['desde' => '2026-11-20', 'boleto' => 70000, 'seguro' => 5000],
            ['desde' => '2026-12-02', 'boleto' => 160000, 'seguro' => 8000],
        ];
        $this->setFixedPricePeriods($periods);
        $this->actingAs($this->fixedPriceAdmin());

        Livewire::test(TicketSettings::class)
            ->set('data.precio_fijo_periodos', ['b' => $this->period('2026-12-02', '160000', '8000')])
            ->call('save')
            ->tap(fn (Testable $component) => $this->assertNoCurrentPeriodError($component));

        $this->assertSame($periods, $this->storedPeriods());
    }

    public function test_mover_el_desde_del_periodo_vigente_hacia_adelante_no_guarda(): void
    {
        Carbon::setTestNow('2026-11-21 10:00');
        Setting::set(Setting::PRECIO_FIJO_ACTIVO, '1');
        $this->setFixedPricePeriods([['desde' => '2026-11-20', 'boleto' => 70000, 'seguro' => 5000]]);
        $this->actingAs($this->fixedPriceAdmin());

        Livewire::test(TicketSettings::class)
            ->set('data.precio_fijo_periodos', ['a' => $this->period('2026-11-22', '70000', '5000')])
            ->call('save')
            ->assertHasErrors(['data.precio_fijo_periodos']);

        $this->assertSame('2026-11-20', Setting::precioFijoPeriodos()[0]['desde']);
    }

    public function test_borrar_el_periodo_vigente_con_uno_anterior_se_guarda(): void
    {
        Carbon::setTestNow('2026-11-21 10:00');
        Setting::set(Setting::PRECIO_FIJO_ACTIVO, '1');
        $this->setFixedPricePeriods([
            ['desde' => '2026-11-01', 'boleto' => 60000, 'seguro' => 4000],
            ['desde' => '2026-11-20', 'boleto' => 70000, 'seguro' => 5000],
            ['desde' => '2026-12-02', 'boleto' => 160000, 'seguro' => 8000],
        ]);
        $this->actingAs($this->fixedPriceAdmin());

        Livewire::test(TicketSettings::class)
            ->set('data.precio_fijo_periodos', [
                'a' => $this->period('2026-11-01', '60000', '4000'),
                'c' => $this->period('2026-12-02', '160000', '8000'),
            ])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(['2026-11-01', '2026-12-02'], array_column(Setting::precioFijoPeriodos(), 'desde'));
        $this->assertSame(60000, FixedTicketPrice::basePrice());
    }

    public function test_un_periodo_que_empieza_hoy_se_guarda(): void
    {
        Carbon::setTestNow('2026-11-21 00:00');
        $this->actingAs($this->fixedPriceAdmin());

        Livewire::test(TicketSettings::class)
            ->set('data.precio_fijo_activo', true)
            ->set('data.precio_fijo_periodos', ['a' => $this->period('2026-11-21')])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue(Setting::precioFijoActivo());
        $this->assertTrue(FixedTicketPrice::hasCurrentPeriod());
    }

    // ---------------------- Permiso ----------------------

    public function test_sin_el_permiso_guardar_conserva_el_precio_fijo(): void
    {
        Carbon::setTestNow('2026-11-21 10:00');
        Setting::set(Setting::PRECIO_FIJO_ACTIVO, '1');
        $this->setFixedPricePeriods([['desde' => '2026-11-20', 'boleto' => 5000, 'seguro' => 800]]);
        $this->actingAs($this->admin);

        Livewire::test(TicketSettings::class)
            ->set('data.venta_limite_horas', 8)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(8, Setting::ventaLimiteHoras());
        $this->assertTrue(Setting::precioFijoActivo());
        $this->assertSame([['desde' => '2026-11-20', 'boleto' => 5000, 'seguro' => 800]], $this->storedPeriods());
    }

    public function test_sin_el_permiso_un_pedido_manipulado_no_cambia_el_precio_fijo(): void
    {
        Carbon::setTestNow('2026-11-21 10:00');
        $this->actingAs($this->admin);

        Livewire::test(TicketSettings::class)
            ->set('data.precio_fijo_activo', true)
            ->set('data.precio_fijo_periodos', ['a' => $this->period('2026-11-21', '1', '0')])
            ->set('data.require_password_ticket_delete', true)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue(Setting::getBool(Setting::REQUIRE_PASSWORD_TICKET_DELETE));
        $this->assertFalse(Setting::precioFijoActivo());
        $this->assertDatabaseMissing('settings', ['key' => Setting::PRECIO_FIJO_ACTIVO]);
        $this->assertDatabaseMissing('settings', ['key' => Setting::PRECIO_FIJO_PERIODOS]);
    }

    // ====================== Pasajeros por venta ======================

    private function passengerLimitAdmin(string ...$extraPermissions): User
    {
        return $this->adminWithPermissions(TicketSettings::PASSENGER_LIMIT_PERMISSION, ...$extraPermissions);
    }

    public function test_el_limite_de_pasajeros_sin_configurar_es_4_y_se_acota_entre_1_y_8(): void
    {
        $this->assertSame(4, Setting::limitePasajerosVenta());

        Setting::set(Setting::LIMITE_PASAJEROS_VENTA, '6');
        $this->assertSame(6, Setting::limitePasajerosVenta());

        Setting::set(Setting::LIMITE_PASAJEROS_VENTA, '0');
        $this->assertSame(1, Setting::limitePasajerosVenta());

        Setting::set(Setting::LIMITE_PASAJEROS_VENTA, '50');
        $this->assertSame(8, Setting::limitePasajerosVenta());

        Setting::set(Setting::LIMITE_PASAJEROS_VENTA, 'muchos');
        $this->assertSame(4, Setting::limitePasajerosVenta());
    }

    public function test_con_el_permiso_se_ve_la_seccion_de_pasajeros_por_venta_con_4(): void
    {
        $this->actingAs($this->passengerLimitAdmin());

        Livewire::test(TicketSettings::class)
            ->assertSet('data.limite_pasajeros_venta', 4)
            ->assertSee('Pasajeros por venta')
            ->assertSee('Máximo de pasajeros por venta');

        $this->assertContains('limite_pasajeros_venta', TicketSettings::TAB_FIELDS['Venta']);
    }

    public function test_pasajeros_por_venta_va_despues_de_venta_fuera_de_termino_y_antes_del_precio_fijo(): void
    {
        $this->actingAs($this->passengerLimitAdmin(TicketSettings::FIXED_PRICE_PERMISSION));

        Livewire::test(TicketSettings::class)
            ->assertSeeInOrder(['Venta fuera de término', 'Pasajeros por venta', 'Precio de los boletos']);
    }

    public function test_sin_el_permiso_no_se_ve_la_seccion_de_pasajeros_por_venta(): void
    {
        $this->actingAs($this->admin);

        $this->assertFalse($this->admin->can(TicketSettings::PASSENGER_LIMIT_PERMISSION));

        Livewire::test(TicketSettings::class)
            ->assertDontSee('Pasajeros por venta')
            ->assertDontSee('Máximo de pasajeros por venta');
    }

    public function test_con_el_permiso_se_cambia_el_limite_de_pasajeros(): void
    {
        $this->actingAs($this->passengerLimitAdmin());

        Livewire::test(TicketSettings::class)
            ->set('data.limite_pasajeros_venta', '6')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(6, Setting::limitePasajerosVenta());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidPassengerLimits(): array
    {
        return [
            'cero' => ['0', 'La cantidad de pasajeros tiene que ser de al menos 1.'],
            'mayor al tope' => ['9', 'La cantidad de pasajeros no puede ser mayor a 8.'],
            'con decimales' => ['2.5', 'La cantidad de pasajeros tiene que ser un número entero.'],
            'vacío' => ['', 'Ingresá la cantidad de pasajeros.'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidPassengerLimits')]
    public function test_un_limite_de_pasajeros_invalido_no_guarda_nada(string $value, string $message): void
    {
        $this->actingAs($this->passengerLimitAdmin());

        Livewire::test(TicketSettings::class)
            ->set('data.venta_limite_horas', 8)
            ->set('data.limite_pasajeros_venta', $value)
            ->call('save')
            ->assertHasErrors(['data.limite_pasajeros_venta' => $message]);

        $this->assertDatabaseMissing('settings', ['key' => Setting::LIMITE_PASAJEROS_VENTA]);
        $this->assertSame(Setting::VENTA_LIMITE_HORAS_DEFAULT, Setting::ventaLimiteHoras());
    }

    public function test_sin_el_permiso_guardar_conserva_el_limite_de_pasajeros(): void
    {
        Setting::set(Setting::LIMITE_PASAJEROS_VENTA, '6');
        $this->actingAs($this->admin);

        Livewire::test(TicketSettings::class)
            ->set('data.venta_limite_horas', 8)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(8, Setting::ventaLimiteHoras());
        $this->assertSame(6, Setting::limitePasajerosVenta());
    }

    public function test_sin_el_permiso_un_pedido_manipulado_no_cambia_el_limite_de_pasajeros(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(TicketSettings::class)
            ->set('data.limite_pasajeros_venta', '8')
            ->set('data.require_password_ticket_delete', true)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue(Setting::getBool(Setting::REQUIRE_PASSWORD_TICKET_DELETE));
        $this->assertSame(4, Setting::limitePasajerosVenta());
        $this->assertDatabaseMissing('settings', ['key' => Setting::LIMITE_PASAJEROS_VENTA]);
    }

    // ====================== Emisión al finalizar la venta ======================

    public function test_con_el_permiso_de_emision_la_pestana_boleto_muestra_emision_y_contacto(): void
    {
        $this->actingAs($this->adminWithPermissions(TicketSettings::TICKET_EMISSION_PERMISSION));

        Livewire::test(TicketSettings::class)
            ->assertSee('Emisión al finalizar la venta')
            ->assertSee('Descargar PDF automáticamente al vender')
            ->assertSee('Líneas de contacto');
    }

    public function test_sin_el_permiso_de_emision_la_pestana_boleto_muestra_solo_contacto(): void
    {
        $this->actingAs($this->admin);

        $this->assertFalse($this->admin->can(TicketSettings::TICKET_EMISSION_PERMISSION));

        $component = Livewire::test(TicketSettings::class)
            ->assertDontSee('Emisión al finalizar la venta')
            ->assertDontSee('Descargar PDF automáticamente al vender')
            ->assertDontSee('Texto del mensaje de WhatsApp')
            ->assertSee('Líneas de contacto');

        $this->assertArrayHasKey('Boleto', $this->tabBadges($component));
    }

    public function test_con_el_permiso_de_emision_se_guardan_la_descarga_y_el_mensaje(): void
    {
        $this->actingAs($this->adminWithPermissions(TicketSettings::TICKET_EMISSION_PERMISSION));

        Livewire::test(TicketSettings::class)
            ->set('data.descarga_automatica_pdf', false)
            ->set('data.whatsapp_mensaje', 'Tu pasaje: {link}')
            ->call('save')
            ->assertHasNoFormErrors();

        Setting::flushCache();

        $this->assertFalse(Setting::descargaAutomaticaPdf());
        $this->assertSame('Tu pasaje: {link}', Setting::whatsappMensaje());
    }

    public function test_sin_el_permiso_de_emision_guardar_conserva_la_emision_por_link(): void
    {
        $this->actingAs($this->admin);

        Setting::set(Setting::DESCARGA_AUTOMATICA_PDF, '0');
        Setting::set(Setting::WHATSAPP_MENSAJE, 'Tu pasaje: {link}');

        Livewire::test(TicketSettings::class)
            ->set('data.venta_limite_horas', 8)
            ->call('save')
            ->assertHasNoFormErrors();

        Setting::flushCache();

        $this->assertSame(8, Setting::ventaLimiteHoras());
        $this->assertFalse(Setting::descargaAutomaticaPdf());
        $this->assertSame('Tu pasaje: {link}', Setting::whatsappMensaje());
    }

    public function test_sin_el_permiso_de_emision_un_pedido_manipulado_no_cambia_la_emision(): void
    {
        $this->actingAs($this->admin);

        Setting::set(Setting::DESCARGA_AUTOMATICA_PDF, '0');
        Setting::set(Setting::WHATSAPP_MENSAJE, 'Tu pasaje: {link}');

        Livewire::test(TicketSettings::class)
            ->set('data.descarga_automatica_pdf', true)
            ->set('data.whatsapp_mensaje', 'Otro: {link}')
            ->set('data.require_password_ticket_delete', true)
            ->call('save')
            ->assertHasNoErrors();

        Setting::flushCache();

        $this->assertTrue(Setting::getBool(Setting::REQUIRE_PASSWORD_TICKET_DELETE));
        $this->assertFalse(Setting::descargaAutomaticaPdf());
        $this->assertSame('Tu pasaje: {link}', Setting::whatsappMensaje());
    }

    private function tabBadges(Testable $component): array
    {
        $tabs = collect($component->instance()->form->getFlatComponents())
            ->first(fn ($child): bool => $child instanceof Tabs);

        return collect($tabs->getChildSchema()->getComponents())
            ->mapWithKeys(fn (Tab $tab): array => [$tab->getLabel() => $tab->getBadge()])
            ->all();
    }

    public function test_las_pestanas_estan_en_orden_y_sin_errores_no_tienen_badge(): void
    {
        $this->actingAs($this->admin);

        $component = Livewire::test(TicketSettings::class);

        $this->assertSame(
            ['Venta' => null, 'Boleto' => null, 'Calendario' => null, 'Seguridad' => null],
            $this->tabBadges($component),
        );
    }

    public function test_un_telefono_invalido_marca_la_pestana_boleto(): void
    {
        $this->actingAs($this->admin);

        $component = Livewire::test(TicketSettings::class)
            ->set('data.contact_lines', ['a' => ['name' => 'Orán', 'phone' => 'llamar al 3878']])
            ->call('save')
            ->assertHasFormErrors(['contact_lines.a.phone']);

        $this->assertSame(
            ['Venta' => null, 'Boleto' => 1, 'Calendario' => null, 'Seguridad' => null],
            $this->tabBadges($component),
        );

        $component
            ->set('data.contact_lines', ['a' => ['name' => 'Orán', 'phone' => '3878-804506']])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(
            ['Venta' => null, 'Boleto' => null, 'Calendario' => null, 'Seguridad' => null],
            $this->tabBadges($component),
        );
    }

    public function test_el_guardado_fallido_avisa_las_pestanas_con_errores(): void
    {
        $this->actingAs($this->admin);

        $component = Livewire::test(TicketSettings::class)
            ->set('data.contact_lines', ['a' => ['name' => 'Orán', 'phone' => 'llamar al 3878']])
            ->set('data.service_exceptions', ['a' => ['date' => null, 'has_service' => '0', 'reason' => null, 'route_ids' => []]])
            ->call('save')
            ->assertNotified(
                \Filament\Notifications\Notification::make()
                    ->title('No se guardaron los cambios')
                    ->body('Revisá los campos marcados en Boleto y Calendario.')
                    ->danger(),
            );

        $this->assertSame(
            ['Venta' => null, 'Boleto' => 1, 'Calendario' => 1, 'Seguridad' => null],
            $this->tabBadges($component),
        );
    }

    public function test_el_guardado_es_todo_o_nada(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(TicketSettings::class)
            ->set('data.venta_limite_horas', 8)
            ->set('data.contact_lines', ['a' => ['name' => 'Orán', 'phone' => 'llamar al 3878']])
            ->call('save')
            ->assertHasFormErrors(['contact_lines.a.phone']);

        Setting::flushCache();

        $this->assertSame(Setting::VENTA_LIMITE_HORAS_DEFAULT, Setting::ventaLimiteHoras());
        $this->assertDatabaseMissing('settings', ['key' => Setting::VENTA_LIMITE_HORAS]);
    }

    // ====================== Textos ======================

    public function test_la_explicacion_de_contrasena_aparece_una_sola_vez_y_los_permisos_van_en_tooltip(): void
    {
        $this->actingAs($this->admin);
        $this->makeCalendarRoute('Orán - Salta');

        $component = Livewire::test(TicketSettings::class)
            ->assertSeeText('Se pide la contraseña de quien hace la acción. Si no coincide, la acción no se ejecuta.')
            ->assertDontSeeText('Vender en días sin servicio');

        $this->assertSame(1, substr_count($component->html(), 'Si no coincide'));

        $calendarHint = collect($component->instance()->form->getFlatComponents())
            ->first(fn ($child): bool => $child instanceof \Filament\Schemas\Components\Section && $child->getHeading() === 'Días con servicio de cada ruta')
            ->getChildSchema(\Filament\Schemas\Components\Section::AFTER_HEADER_SCHEMA_KEY)
            ->getComponents()[0]
            ->getTooltip();

        $this->assertStringContainsString('Vender en días sin servicio', $calendarHint);
    }

    // ====================== Validaciones ======================

    public function test_las_horas_de_venta_con_decimales_se_rechazan(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(TicketSettings::class)
            ->set('data.venta_limite_horas', 2.5)
            ->call('save')
            ->assertHasFormErrors(['venta_limite_horas' => 'integer'])
            ->assertSee('La cantidad de horas tiene que ser un número entero.');

        $this->assertDatabaseMissing('settings', ['key' => Setting::VENTA_LIMITE_HORAS]);
    }

    public function test_las_horas_de_venta_mayores_al_maximo_se_rechazan_en_espanol(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(TicketSettings::class)
            ->set('data.venta_limite_horas', 800)
            ->call('save')
            ->assertHasFormErrors(['venta_limite_horas' => 'max'])
            ->assertSee('La cantidad de horas no puede ser mayor a 720.');
    }

    public function test_el_mensaje_de_whatsapp_sin_link_se_rechaza(): void
    {
        $this->actingAs($this->adminWithPermissions(TicketSettings::TICKET_EMISSION_PERMISSION));

        Livewire::test(TicketSettings::class)
            ->set('data.descarga_automatica_pdf', false)
            ->set('data.whatsapp_mensaje', 'Gracias por viajar con nosotros')
            ->call('save')
            ->assertHasFormErrors(['whatsapp_mensaje'])
            ->assertSee('El mensaje tiene que incluir {link}');

        $this->assertDatabaseMissing('settings', ['key' => Setting::WHATSAPP_MENSAJE]);
    }

    public function test_el_mensaje_de_whatsapp_demasiado_largo_se_rechaza(): void
    {
        $this->actingAs($this->adminWithPermissions(TicketSettings::TICKET_EMISSION_PERMISSION));

        Livewire::test(TicketSettings::class)
            ->set('data.descarga_automatica_pdf', false)
            ->set('data.whatsapp_mensaje', str_repeat('a', 300).' {link}')
            ->call('save')
            ->assertHasFormErrors(['whatsapp_mensaje' => 'max']);
    }

    public function test_el_mensaje_de_whatsapp_vacio_usa_el_texto_por_defecto(): void
    {
        $this->actingAs($this->adminWithPermissions(TicketSettings::TICKET_EMISSION_PERMISSION));

        Setting::set(Setting::WHATSAPP_MENSAJE, 'Tu pasaje: {link}');

        Livewire::test(TicketSettings::class)
            ->set('data.descarga_automatica_pdf', false)
            ->set('data.whatsapp_mensaje', '')
            ->call('save')
            ->assertHasNoFormErrors();

        Setting::flushCache();

        $this->assertSame(Setting::WHATSAPP_MENSAJE_DEFAULT, Setting::whatsappMensaje());
        $this->assertSame('Podés acceder a tu(s) boleto(s) desde aquí: {link}', Setting::whatsappMensaje());
    }

    public function test_el_mensaje_de_whatsapp_oculto_no_se_pierde_al_guardar(): void
    {
        $this->actingAs($this->adminWithPermissions(TicketSettings::TICKET_EMISSION_PERMISSION));

        Setting::set(Setting::DESCARGA_AUTOMATICA_PDF, '0');
        Setting::set(Setting::WHATSAPP_MENSAJE, 'Tu pasaje: {link}');

        Livewire::test(TicketSettings::class)
            ->set('data.descarga_automatica_pdf', true)
            ->call('save')
            ->assertHasNoFormErrors();

        Setting::flushCache();

        $this->assertTrue(Setting::descargaAutomaticaPdf());
        $this->assertSame('Tu pasaje: {link}', Setting::whatsappMensaje());

        Livewire::test(TicketSettings::class)
            ->set('data.descarga_automatica_pdf', false)
            ->assertSet('data.whatsapp_mensaje', 'Tu pasaje: {link}');
    }

    public function test_una_ruta_sin_dias_se_guarda(): void
    {
        $this->actingAs($this->admin);
        $refuerzo = $this->makeCalendarRoute('F. Varela - El Charco (Refuerzo)');

        Livewire::test(TicketSettings::class)
            ->set("data.route_weekdays.route_{$refuerzo->id}", [])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertDontSee('Elegí al menos un día con servicio.');

        Setting::flushCache();

        $this->assertSame([$refuerzo->id => []], Setting::routeWeekdays());
        $this->assertFalse(ServiceDays::hasService('2026-12-22', $refuerzo->id));
        $this->assertSame(Setting::SERVICE_WEEKDAYS_DEFAULT, Setting::serviceWeekdays());
    }

    public function test_una_excepcion_con_fecha_pasada_se_rechaza(): void
    {
        Carbon::setTestNow('2026-11-04');
        $this->actingAs($this->admin);

        Livewire::test(TicketSettings::class)
            ->set('data.service_exceptions', [
                'a' => ['date' => '2026-11-03', 'has_service' => '0', 'reason' => null],
            ])
            ->call('save')
            ->assertHasFormErrors(['service_exceptions.a.date' => 'after_or_equal'])
            ->assertSee('La fecha no puede ser anterior a hoy.');

        $this->assertDatabaseMissing('settings', ['key' => Setting::SERVICE_EXCEPTIONS]);
    }

    public function test_una_excepcion_para_hoy_se_acepta(): void
    {
        Carbon::setTestNow('2026-11-04');
        $this->actingAs($this->admin);

        Livewire::test(TicketSettings::class)
            ->set('data.service_exceptions', [
                'a' => ['date' => '2026-11-04', 'has_service' => '0', 'reason' => null],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        Setting::flushCache();

        $this->assertFalse(ServiceDays::hasService('2026-11-04'));
    }

    // ====================== Excepciones vencidas ======================

    public function test_las_excepciones_vencidas_se_quitan_al_guardar_y_se_avisa(): void
    {
        Carbon::setTestNow('2026-11-04');
        $this->actingAs($this->admin);

        Setting::set(Setting::SERVICE_EXCEPTIONS, json_encode([
            ['date' => '2026-09-13', 'has_service' => true, 'reason' => null],
            ['date' => '2026-12-25', 'has_service' => false, 'reason' => 'Navidad'],
        ]));

        Livewire::test(TicketSettings::class)
            ->assertSet('data.service_exceptions', fn (array $items): bool => array_values($items) === [
                ['date' => '2026-12-25', 'has_service' => '0', 'reason' => 'Navidad', 'route_ids' => []],
            ])
            ->set('data.venta_limite_horas', 6)
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified(
                \Filament\Notifications\Notification::make()
                    ->title('Configuración guardada')
                    ->body('Los cambios se aplicaron correctamente. Se quitó 1 excepción de una fecha que ya pasó.')
                    ->success(),
            );

        Setting::flushCache();

        $this->assertSame([
            ['date' => '2026-12-25', 'has_service' => false, 'reason' => 'Navidad', 'route_ids' => []],
        ], Setting::serviceExceptions());
    }

    // ====================== Borrar boleto ======================

    private function createOneWayTicket(string $date = '2026-10-01', array $userOverrides = []): Ticket
    {
        $oran = Location::firstOrCreate(['name' => 'Orán S'], ['is_active' => true]);
        $salta = Location::firstOrCreate(['name' => 'Salta S'], ['is_active' => true]);

        $bus = Bus::firstOrCreate(
            ['plate' => 'SSS111'],
            ['name' => 'Linea S', 'seat_count' => 4, 'floors' => 1],
        );
        foreach ([1, 2, 3, 4] as $n) {
            Seat::firstOrCreate(
                ['bus_id' => $bus->id, 'seat_number' => (string) $n],
                ['is_active' => true, 'floor' => '1'],
            );
        }

        $route = Route::firstOrCreate(
            ['name' => 'Orán - Salta S'],
            ['bus_id' => $bus->id, 'is_active' => true],
        );
        RouteStop::firstOrCreate(['route_id' => $route->id, 'location_id' => $oran->id, 'stop_order' => 1]);
        RouteStop::firstOrCreate(['route_id' => $route->id, 'location_id' => $salta->id, 'stop_order' => 2]);

        $schedule = Schedule::firstOrCreate(
            ['route_id' => $route->id, 'name' => 'Mañana S'],
            ['departure_time' => '08:00', 'arrival_time' => '12:00', 'is_active' => true],
        );

        $trip = Trip::firstOrCreate(
            ['route_id' => $route->id, 'schedule_id' => $schedule->id, 'trip_date' => $date],
            ['bus_id' => $bus->id],
        );

        $sale = Sale::create([
            'user_id' => $this->admin->id,
            'sale_date' => now(),
            'total_amount' => 100,
        ]);

        $passenger = Passenger::firstOrCreate(
            ['dni' => '77766655'],
            ['first_name' => 'Juana', 'last_name' => 'Sosa', 'passenger_type' => 'adult'],
        );

        return Ticket::create([
            'sale_id' => $sale->id,
            'trip_id' => $trip->id,
            'seat_id' => Seat::where('bus_id', $bus->id)->where('seat_number', '1')->first()->id,
            'passenger_id' => $passenger->id,
            'is_round_trip' => false,
            'origin_location_id' => $oran->id,
            'destination_location_id' => $salta->id,
            'price' => 100,
        ]);
    }

    public function test_borrar_boleto_sin_setting_no_pide_password(): void
    {
        $this->actingAs($this->admin);

        $ticket = $this->createOneWayTicket();

        $this->get(TicketResource::getUrl('view', ['record' => $ticket->id]))
            ->assertOk();

        $ticket->delete();

        $this->assertSoftDeleted($ticket);
    }

    public function test_borrar_boleto_con_password_incorrecta_no_elimina(): void
    {
        $this->actingAs($this->admin);

        Setting::set(Setting::REQUIRE_PASSWORD_TICKET_DELETE, '1');

        $ticket = $this->createOneWayTicket();

        Livewire::test(\App\Filament\Resources\Tickets\Pages\ViewTicket::class, ['record' => $ticket->id])
            ->callAction('delete', ['password' => 'clave-equivocada'])
            ->assertHasActionErrors(['password']);

        // El boleto sigue vivo.
        $this->assertNotSoftDeleted($ticket);

        // Y también sin password.
        Livewire::test(\App\Filament\Resources\Tickets\Pages\ViewTicket::class, ['record' => $ticket->id])
            ->callAction('delete', [])
            ->assertHasActionErrors(['password']);

        $this->assertNotSoftDeleted($ticket);
    }

    public function test_borrar_boleto_con_password_correcta_permite_eliminar(): void
    {
        $this->actingAs($this->admin);

        Setting::set(Setting::REQUIRE_PASSWORD_TICKET_DELETE, '1');

        $ticket = $this->createOneWayTicket();

        Livewire::test(\App\Filament\Resources\Tickets\Pages\ViewTicket::class, ['record' => $ticket->id])
            ->callAction('delete', ['password' => 'secreto123', 'motivo' => 'Prueba de borrado'])
            ->assertHasNoActionErrors();

        $this->assertSoftDeleted($ticket->fresh());
        $this->assertSame($this->admin->id, $ticket->fresh()->deleted_by);
        $this->assertSame('Prueba de borrado', $ticket->fresh()->deletion_reason);
    }

    // ====================== Reprogramar boleto ======================

    public function test_reprogramar_con_setting_activo_exige_password(): void
    {
        $this->actingAs($this->admin);

        Setting::set(Setting::REQUIRE_PASSWORD_TICKET_RESCHEDULE, '1');

        $ticket = $this->createOneWayTicket('2026-10-01');
        $originalTripId = $ticket->trip_id;

        // Via el servicio directamente (defensa server-side).
        $service = app(\App\Services\TicketRescheduleService::class);

        try {
            $service->reschedule($ticket, [
                'scope' => 'outbound',
                'date' => '2026-10-05',
                'schedule_id' => $ticket->trip->schedule_id,
                'seat_id' => $ticket->seat_id,
                'confirm_password' => 'clave-mala',
            ]);
            $this->fail('Se esperaba ValidationException por contraseña incorrecta.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('confirm_password', $e->errors());
        }

        $ticket->refresh();
        $this->assertSame($originalTripId, $ticket->trip_id);
        $this->assertSame(0, $ticket->dateChanges()->count());

        // Sin password tampoco pasa.
        try {
            $service->reschedule($ticket, [
                'scope' => 'outbound',
                'date' => '2026-10-05',
                'schedule_id' => $ticket->trip->schedule_id,
                'seat_id' => $ticket->seat_id,
            ]);
            $this->fail('Se esperaba ValidationException sin contraseña.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('confirm_password', $e->errors());
        }

        $ticket->refresh();
        $this->assertSame($originalTripId, $ticket->trip_id);
    }

    public function test_reprogramar_con_password_correcta_funciona(): void
    {
        $this->actingAs($this->admin);

        Setting::set(Setting::REQUIRE_PASSWORD_TICKET_RESCHEDULE, '1');

        $ticket = $this->createOneWayTicket('2026-10-01');

        $service = app(\App\Services\TicketRescheduleService::class);

        $result = $service->reschedule($ticket, [
            'scope' => 'outbound',
            'date' => '2026-10-05',
            'schedule_id' => $ticket->trip->schedule_id,
            'seat_id' => $ticket->seat_id,
            'confirm_password' => 'secreto123',
        ]);

        $ticket->refresh();

        $newTrip = Trip::query()->whereDate('trip_date', '2026-10-05')->where('schedule_id', $ticket->trip->schedule_id)->first();

        $this->assertNotNull($newTrip);
        $this->assertSame((int) $newTrip->id, (int) $ticket->trip_id);
        $this->assertSame(1, $ticket->dateChanges()->count());
    }

    public function test_reprogramar_sin_setting_no_pide_password(): void
    {
        $this->actingAs($this->admin);

        // Sin set(): el setting está apagado (default false).

        $ticket = $this->createOneWayTicket('2026-10-01');

        $service = app(\App\Services\TicketRescheduleService::class);

        $service->reschedule($ticket, [
            'scope' => 'outbound',
            'date' => '2026-10-05',
            'schedule_id' => $ticket->trip->schedule_id,
            'seat_id' => $ticket->seat_id,
            // Sin confirm_password: no debe importar.
        ]);

        $ticket->refresh();
        $this->assertSame(1, $ticket->dateChanges()->count());
    }

    public function test_el_formulario_de_reprogramacion_incluye_el_campo_cuando_el_setting_esta_activo(): void
    {
        $this->actingAs($this->admin);

        Setting::set(Setting::REQUIRE_PASSWORD_TICKET_RESCHEDULE, '1');

        $ticket = $this->createOneWayTicket('2026-10-01');

        $component = Livewire::test(RescheduleTicket::class, ['record' => $ticket->id]);

        $html = $component->html();

        $this->assertStringContainsString('Tu contraseña', $html, 'El form debe pedir la contraseña con el setting activo.');

        // Apagar el setting: el campo desaparece.
        Setting::set(Setting::REQUIRE_PASSWORD_TICKET_RESCHEDULE, '0');

        $component2 = Livewire::test(RescheduleTicket::class, ['record' => $ticket->id]);
        $this->assertStringNotContainsString('Tu contraseña', $component2->html());
    }

    // ====================== Permisos de Calendario y Seguridad ======================

    public function test_sin_los_permisos_de_pestanas_solo_se_ven_venta_y_boleto(): void
    {
        $this->actingAs($this->adminWithoutTabPermissions());

        $component = Livewire::test(TicketSettings::class)
            ->assertDontSee('Confirmación de contraseña')
            ->assertDontSee('Días de la semana con servicio');

        $this->assertSame(['Venta', 'Boleto'], array_keys($this->tabBadges($component)));
    }

    public function test_con_un_solo_permiso_de_pestana_se_ve_solo_esa(): void
    {
        $this->actingAs($this->adminWithoutTabPermissions(TicketSettings::SECURITY_PERMISSION));

        $component = Livewire::test(TicketSettings::class)
            ->assertSee('Confirmación de contraseña')
            ->assertDontSee('Días de la semana con servicio');

        $this->assertSame(['Venta', 'Boleto', 'Seguridad'], array_keys($this->tabBadges($component)));
    }

    public function test_sin_calendario_ni_seguridad_clientes_y_apariencia_siguen_en_orden(): void
    {
        $this->actingAs($this->adminWithoutTabPermissions(TicketSettings::APPEARANCE_PERMISSION));

        $this->assertSame(
            ['Venta', 'Boleto', 'Apariencia'],
            array_keys($this->tabBadges(Livewire::test(TicketSettings::class))),
        );

        $this->actingAs($this->adminWithoutTabPermissions(
            TicketSettings::CLIENT_PANEL_PERMISSION,
            TicketSettings::APPEARANCE_PERMISSION,
        ));

        $this->assertSame(
            ['Venta', 'Boleto', 'Clientes', 'Apariencia'],
            array_keys($this->tabBadges(Livewire::test(TicketSettings::class))),
        );
    }

    public function test_con_todos_los_permisos_se_ven_todas_las_pestanas_en_orden(): void
    {
        $this->actingAs($this->adminWithoutTabPermissions(
            TicketSettings::CALENDAR_PERMISSION,
            TicketSettings::SECURITY_PERMISSION,
            TicketSettings::CLIENT_PANEL_PERMISSION,
            TicketSettings::APPEARANCE_PERMISSION,
        ));

        $this->assertSame(
            ['Venta', 'Boleto', 'Calendario', 'Seguridad', 'Clientes', 'Apariencia'],
            array_keys($this->tabBadges(Livewire::test(TicketSettings::class))),
        );
    }

    public function test_sin_el_permiso_de_calendario_guardar_conserva_el_calendario(): void
    {
        Carbon::setTestNow('2026-11-04');
        Setting::set(Setting::SERVICE_WEEKDAYS, json_encode([1, 2, 3, 4, 5]));
        Setting::set(Setting::SERVICE_EXCEPTIONS, json_encode([
            ['date' => '2026-12-25', 'has_service' => false, 'reason' => 'Navidad'],
        ]));

        $this->actingAs($this->adminWithoutTabPermissions());

        Livewire::test(TicketSettings::class)
            ->set('data.venta_limite_horas', 8)
            ->call('save')
            ->assertHasNoFormErrors();

        Setting::flushCache();

        $this->assertSame(8, Setting::getInt(Setting::VENTA_LIMITE_HORAS));
        $this->assertSame([1, 2, 3, 4, 5], Setting::serviceWeekdays());
        $this->assertSame([
            ['date' => '2026-12-25', 'has_service' => false, 'reason' => 'Navidad', 'route_ids' => []],
        ], Setting::serviceExceptions());
    }

    public function test_sin_el_permiso_de_calendario_un_pedido_manipulado_no_cambia_el_calendario(): void
    {
        Carbon::setTestNow('2026-11-04');
        Setting::set(Setting::SERVICE_WEEKDAYS, json_encode([1, 2, 3, 4, 5]));
        $storedExceptions = Setting::serviceExceptions();

        $ruta = $this->makeCalendarRoute('Orán - Salta');
        Setting::set(Setting::ROUTE_WEEKDAYS, json_encode([['route_id' => $ruta->id, 'weekdays' => [2, 5]]]));

        $this->actingAs($this->adminWithoutTabPermissions());

        Livewire::test(TicketSettings::class)
            ->set('data.venta_limite_horas', 8)
            ->set('data.route_weekdays', ["route_{$ruta->id}" => ['7']])
            ->set('data.service_exceptions', [
                'a' => ['date' => '2026-12-25', 'has_service' => '0', 'reason' => 'Navidad'],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        Setting::flushCache();

        $this->assertSame(8, Setting::getInt(Setting::VENTA_LIMITE_HORAS));
        $this->assertSame([1, 2, 3, 4, 5], Setting::serviceWeekdays());
        $this->assertSame([$ruta->id => [2, 5]], Setting::routeWeekdays());
        $this->assertSame($storedExceptions, Setting::serviceExceptions());
        $this->assertNull(\App\Support\ServiceDays::exceptionFor('2026-12-25'));
    }

    public function test_sin_el_permiso_de_calendario_las_excepciones_vencidas_no_se_quitan_ni_se_avisan(): void
    {
        Carbon::setTestNow('2026-11-04');
        Setting::set(Setting::SERVICE_EXCEPTIONS, json_encode([
            ['date' => '2026-09-13', 'has_service' => true, 'reason' => null],
        ]));

        $this->actingAs($this->adminWithoutTabPermissions());

        Livewire::test(TicketSettings::class)
            ->set('data.venta_limite_horas', 6)
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified(
                \Filament\Notifications\Notification::make()
                    ->title('Configuración guardada')
                    ->body('Los cambios se aplicaron correctamente.')
                    ->success(),
            );

        Setting::flushCache();

        $this->assertSame([
            ['date' => '2026-09-13', 'has_service' => true, 'reason' => null, 'route_ids' => []],
        ], Setting::serviceExceptions());
    }

    public function test_sin_el_permiso_de_seguridad_guardar_conserva_la_confirmacion(): void
    {
        Setting::set(Setting::REQUIRE_PASSWORD_TICKET_DELETE, '1');

        $this->actingAs($this->adminWithoutTabPermissions());

        Livewire::test(TicketSettings::class)
            ->set('data.venta_limite_horas', 8)
            ->call('save')
            ->assertHasNoFormErrors();

        Setting::flushCache();

        $this->assertSame(8, Setting::getInt(Setting::VENTA_LIMITE_HORAS));
        $this->assertTrue(Setting::getBool(Setting::REQUIRE_PASSWORD_TICKET_DELETE));
    }

    public function test_sin_el_permiso_de_seguridad_un_pedido_manipulado_no_cambia_la_confirmacion(): void
    {
        Setting::set(Setting::REQUIRE_PASSWORD_TICKET_DELETE, '1');
        Setting::set(Setting::REQUIRE_PASSWORD_TICKET_RESCHEDULE, '1');
        Setting::set(Setting::REQUIRE_PASSWORD_TICKET_EDIT, '1');

        $this->actingAs($this->adminWithoutTabPermissions());

        Livewire::test(TicketSettings::class)
            ->set('data.venta_limite_horas', 8)
            ->set('data.require_password_ticket_delete', false)
            ->set('data.require_password_ticket_reschedule', false)
            ->set('data.require_password_ticket_edit', false)
            ->call('save')
            ->assertHasNoFormErrors();

        Setting::flushCache();

        $this->assertSame(8, Setting::getInt(Setting::VENTA_LIMITE_HORAS));
        $this->assertTrue(Setting::getBool(Setting::REQUIRE_PASSWORD_TICKET_DELETE));
        $this->assertTrue(Setting::getBool(Setting::REQUIRE_PASSWORD_TICKET_RESCHEDULE));
        $this->assertTrue(Setting::getBool(Setting::REQUIRE_PASSWORD_TICKET_EDIT));
    }

    public function test_la_pestana_calendario_oculta_no_aporta_errores(): void
    {
        $this->actingAs($this->adminWithoutTabPermissions());

        $component = Livewire::test(TicketSettings::class)
            ->set('data.contact_lines', ['a' => ['name' => 'Orán', 'phone' => 'llamar al 3878']])
            ->set('data.service_exceptions', ['a' => ['date' => null, 'has_service' => '0', 'reason' => null, 'route_ids' => []]])
            ->call('save')
            ->assertHasFormErrors(['contact_lines.a.phone'])
            ->assertHasNoFormErrors(['service_exceptions.a.date'])
            ->assertNotified(
                \Filament\Notifications\Notification::make()
                    ->title('No se guardaron los cambios')
                    ->body('Revisá los campos marcados en Boleto.')
                    ->danger(),
            );

        $this->assertSame(['Venta' => null, 'Boleto' => 1], $this->tabBadges($component));
    }

    // ====================== Borrar un período de precio ======================

    private function deletePeriod(string $item): TestAction
    {
        return TestAction::make('delete')->schemaComponent('precio_fijo_periodos')->arguments(['item' => $item]);
    }

    /** Dos períodos guardados, del 01/11 y del 20/11, con hoy en el segundo. */
    private function twoPeriodsPage(): Testable
    {
        Carbon::setTestNow('2026-11-25 10:00');
        Setting::set(Setting::PRECIO_FIJO_ACTIVO, '1');
        $this->setFixedPricePeriods([
            ['desde' => '2026-11-01', 'boleto' => 60000, 'seguro' => 4000],
            ['desde' => '2026-11-20', 'boleto' => 70000, 'seguro' => 5000],
        ]);
        $this->actingAs($this->fixedPriceAdmin());

        return Livewire::test(TicketSettings::class);
    }

    /** Clave de la fila de la grilla cuyo "Desde" es la fecha dada. */
    private function periodKey(Testable $component, string $from): string
    {
        foreach ($component->get('data.precio_fijo_periodos') as $key => $item) {
            if (Carbon::parse($item['desde'])->format('Y-m-d') === $from) {
                return (string) $key;
            }
        }

        $this->fail("No hay un período desde {$from}.");
    }

    /** Boleto de ida sin modo de precio ni fecha (por viajar), vendido en la fecha dada. */
    private function legacyTicketSoldAt(string $soldAt, ?string $priceMode = null): Ticket
    {
        $sale = Sale::create(['user_id' => $this->admin->id, 'sale_date' => $soldAt]);
        $sale->forceFill(['created_at' => $soldAt])->saveQuietly();
        $oran = Location::firstOrCreate(['name' => 'Orán S'], ['is_active' => true]);
        $salta = Location::firstOrCreate(['name' => 'Salta S'], ['is_active' => true]);

        return Ticket::create([
            'sale_id' => $sale->id,
            'passenger_id' => Passenger::create([
                'first_name' => 'Pasajero',
                'last_name' => 'Viejo',
                'dni' => (string) random_int(30000000, 39999999),
                'passenger_type' => 'adult',
            ])->id,
            'is_round_trip' => false,
            'is_return_leg' => false,
            'origin_location_id' => $oran->id,
            'destination_location_id' => $salta->id,
            'price' => 60000,
            'price_mode' => $priceMode,
        ]);
    }

    public function test_borrar_un_periodo_pide_confirmacion_y_al_confirmar_lo_quita(): void
    {
        $component = $this->twoPeriodsPage();
        $key = $this->periodKey($component, '2026-11-01');

        $component
            ->mountAction($this->deletePeriod($key))
            ->assertMountedActionModalSee('Borrar período')
            ->assertMountedActionModalSee('Vas a borrar el período desde el 01/11/2026. El cambio se aplica al guardar.')
            ->callMountedAction();

        $this->assertCount(1, $component->get('data.precio_fijo_periodos'));

        $component->call('save')->assertHasNoErrors();

        $this->assertSame([['desde' => '2026-11-20', 'boleto' => 70000, 'seguro' => 5000]], $this->storedPeriods());
    }

    public function test_cancelar_el_borrado_deja_la_grilla_como_estaba(): void
    {
        $component = $this->twoPeriodsPage();

        $component
            ->mountAction($this->deletePeriod($this->periodKey($component, '2026-11-01')))
            ->unmountAction();

        $this->assertCount(2, $component->get('data.precio_fijo_periodos'));
    }

    public function test_el_aviso_cuenta_los_boletos_anteriores_que_dependen_del_periodo(): void
    {
        $component = $this->twoPeriodsPage();
        $this->legacyTicketSoldAt('2026-11-10 09:00');
        $this->legacyTicketSoldAt('2026-11-12 09:00');

        $component
            ->mountAction($this->deletePeriod($this->periodKey($component, '2026-11-01')))
            ->assertMountedActionModalSee('2 boletos vendidos en este período todavía no viajaron y toman de acá el seguro para menores: si lo borrás, al agregarles o quitarles un menor van a usar el seguro de otro período.');
    }

    public function test_el_aviso_en_singular_con_un_solo_boleto(): void
    {
        $component = $this->twoPeriodsPage();
        $this->legacyTicketSoldAt('2026-11-10 09:00');

        $component
            ->mountAction($this->deletePeriod($this->periodKey($component, '2026-11-01')))
            ->assertMountedActionModalSee('1 boleto vendido en este período todavía no viajó');
    }

    public function test_sin_boletos_anteriores_la_confirmacion_es_simple(): void
    {
        $component = $this->twoPeriodsPage();
        $this->legacyTicketSoldAt('2026-11-10 09:00', Ticket::PRICE_MODE_FIXED);
        $this->legacyTicketSoldAt('2026-11-22 09:00');

        $component
            ->mountAction($this->deletePeriod($this->periodKey($component, '2026-11-01')))
            ->assertMountedActionModalDontSee('todavía no viaj');
    }

    public function test_el_periodo_mas_antiguo_cuenta_las_ventas_anteriores(): void
    {
        $component = $this->twoPeriodsPage();
        $this->legacyTicketSoldAt('2026-10-10 09:00');

        $component
            ->mountAction($this->deletePeriod($this->periodKey($component, '2026-11-01')))
            ->assertMountedActionModalSee('1 boleto vendido en este período todavía no viajó');
    }

    public function test_la_grilla_explica_que_los_boletos_guardan_su_seguro(): void
    {
        $this->twoPeriodsPage()
            ->assertSee('Los boletos guardan el seguro con que se vendieron', false);
    }
}
