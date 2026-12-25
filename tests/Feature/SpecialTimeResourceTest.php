<?php

namespace Tests\Feature;

use App\Filament\Clusters\Locations\LocationsCluster;
use App\Filament\Clusters\Locations\Resources\SpecialTimes\Pages\ManageSpecialTimes;
use App\Filament\Clusters\Locations\Resources\SpecialTimes\SpecialTimeResource;
use App\Models\Schedule;
use App\Models\ScheduleSpecialTime;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use App\Services\ScheduleSpecialTimesService;
use App\Support\Permissions;
use Carbon\Carbon;
use Filament\Actions\ActionGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Carga de horas especiales desde el panel (spec special-times).
 */
class SpecialTimeResourceTest extends TestCase
{
    use CreatesSpecialTimesRoutes, RefreshDatabase;

    private const DATE = '2026-12-31';

    private Schedule $tartagal;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::flushCache();
        $this->travelTo(Carbon::parse('2026-12-24 10:00:00'));
        Permissions::syncToDatabase();
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->tartagal = $this->saltaTartagal();
    }

    protected function tearDown(): void
    {
        Setting::flushCache();

        parent::tearDown();
    }

    // ====================== Permiso ======================

    public function test_vendedor_y_administrador_no_acceden_por_defecto(): void
    {
        foreach (['vendedor', 'admin'] as $role) {
            $this->actingAs(User::factory()->{$role}()->create());

            $this->assertFalse(SpecialTimeResource::canAccess());
            $this->get(SpecialTimeResource::getUrl('index'))->assertForbidden();
        }
    }

    public function test_un_rol_con_solo_ese_permiso_entra_a_destinos_y_puede_cargar(): void
    {
        $role = Role::create(['name' => 'Encargado', 'guard_name' => 'web']);
        $role->givePermissionTo('schedules.special_times');
        $user = User::factory()->create();
        $user->syncRoles([$role]);
        $this->actingAs($user);

        $this->assertTrue(LocationsCluster::canAccessClusteredComponents());
        $this->get(SpecialTimeResource::getUrl('index'))->assertOk();

        $this->load(['times' => $this->times(['Gral. Güemes' => '14:45', 'Salta' => '14:00'])])->assertHasNoFormErrors();
        $this->assertSame(2, ScheduleSpecialTime::count());
    }

    // ====================== Listado ======================

    public function test_muestra_una_fila_por_fecha_y_servicio_con_las_dos_horas(): void
    {
        $oran = $this->saltaOran();
        $this->shift($oran, self::DATE, -180);
        $this->shift($this->tartagal, self::DATE, -150);
        $this->shift($this->tartagal, '2026-12-25', -30);

        Livewire::test(ManageSpecialTimes::class)
            ->assertCountTableRecords(3)
            ->assertCanSeeTableRecords([
                $this->row($this->tartagal, '2026-12-25'),
                $this->row($this->tartagal),
                $this->row($oran),
            ], inOrder: true)
            ->assertTableColumnStateSet('habitual', '16:30 - 23:00', $this->row($this->tartagal))
            ->assertTableColumnStateSet('that_day', '14:00 - 21:00', $this->row($this->tartagal));
    }

    public function test_las_fechas_pasadas_se_consultan_pero_no_se_cambian(): void
    {
        $this->shift($this->tartagal, '2026-12-25', -30);
        $row = $this->row($this->tartagal, '2026-12-25');
        $this->travelTo(Carbon::parse('2026-12-26 10:00:00'));

        Livewire::test(ManageSpecialTimes::class)
            ->assertCanNotSeeTableRecords([$row])
            ->removeTableFilter('upcoming')
            ->assertCanSeeTableRecords([$row])
            ->assertTableActionHidden('editTimes', $row)
            ->assertTableActionHidden('restoreTimes', $row)
            ->assertTableActionVisible('passengers', $row);
    }

    // ====================== Carga ======================

    public function test_cambiar_la_salida_mueve_las_demas_y_conserva_las_correcciones(): void
    {
        $page = $this->setTime($this->openLoad(), 'Salta', '14:00');
        $this->assertSame(['14:00', '14:50', '18:40', '19:10', '21:00'], $this->states($page));

        $this->setTime($page, 'Gral. Güemes', '14:45');
        $this->assertSame(['14:00', '14:45', '18:40', '19:10', '21:00'], $this->states($page));

        $this->setTime($page, 'Salta', '14:30');
        $this->assertSame(['14:30', '15:15', '19:10', '19:40', '21:30'], $this->states($page));

        $this->setTime($page, 'Salta', null);
        $this->setTime($page, 'Salta', '14:00');
        $this->assertSame(['14:00', '14:45', '18:40', '19:10', '21:00'], $this->states($page));

        $page->callMountedAction()->assertHasNoFormErrors()->assertNotified('Horas especiales guardadas');

        $this->assertSame(
            ['Salta' => '14:00', 'Gral. Güemes' => '14:45', 'Pichanal' => '18:40', 'Embarcación' => '19:10', 'Tartagal' => '21:00'],
            $this->currentTimes(self::DATE),
        );
        $this->assertSame('16:30', $this->currentTimes('2026-12-30')['Salta']);
    }

    public function test_se_puede_cambiar_solo_la_salida(): void
    {
        $page = $this->setTime($this->openLoad(), 'Salta', '16:00');
        $page->set('mountedActions.0.data.move_others', false);
        $this->assertSame(['16:00', '17:20', '21:10', '21:40', '23:30'], $this->states($page));

        $this->setTime($page, 'Salta', '16:10');
        $this->assertSame(['16:10', '17:20', '21:10', '21:40', '23:30'], $this->states($page));

        $page->set('mountedActions.0.data.move_others', true);
        $this->assertSame(['16:10', '17:00', '20:50', '21:20', '23:10'], $this->states($page));
    }

    public function test_al_editar_la_salida_se_conservan_las_correcciones_guardadas(): void
    {
        $service = app(ScheduleSpecialTimesService::class);
        $service->save($this->tartagal, self::DATE, $service->plan($this->tartagal, self::DATE, -150, ['Gral. Güemes' => '14:45']));

        $page = Livewire::test(ManageSpecialTimes::class)->mountTableAction('editTimes', $this->row($this->tartagal));
        $this->setTime($page, 'Salta', '14:30');

        $this->assertSame('15:15', $this->state($page, 'Gral. Güemes'));
    }

    public function test_avisa_si_ese_dia_no_hay_servicio(): void
    {
        $this->openLoad()->assertMountedActionModalDontSee('Ese día no hay servicio');

        // El 25/12/2026 es viernes: se deja servicio solo los lunes.
        Setting::set(Setting::SERVICE_WEEKDAYS, '[1]');
        Setting::flushCache();

        $this->openLoad()->assertMountedActionModalSee('Ese día no hay servicio');
    }

    public function test_cambiar_una_parada_no_toca_la_llegada_del_boleto(): void
    {
        $this->load(['times' => $this->times(['Gral. Güemes' => '17:00'])])->assertHasNoFormErrors();

        $this->assertSame([$this->location('Gral. Güemes')->id], ScheduleSpecialTime::pluck('location_id')->all());
        $this->assertSame('16:30 - 23:00', $this->tartagal->forDate(self::DATE)->display_name);

        $ticket = $this->createTicket($this->createTrip($this->tartagal, self::DATE), 'Gral. Güemes', 'Tartagal');
        $times = $this->tartagal->route->getArrivalTimeForStop($ticket->destination_location_id, $ticket->trip->schedule);
        $this->assertSame('23:00', $times->format('H:i'));
    }

    public function test_aclara_cuando_el_boleto_muestra_otra_llegada(): void
    {
        $this->openLoad()->assertMountedActionModalSee('Hoy el boleto muestra 23:00 de llegada');
    }

    public function test_solo_ofrece_servicios_activos(): void
    {
        $oran = $this->saltaOran();
        $oran->update(['is_active' => false]);

        Livewire::test(ManageSpecialTimes::class)
            ->callAction('load', data: ['date' => self::DATE, 'schedule_id' => $oran->id, 'times' => []])
            ->assertHasFormErrors(['schedule_id']);

        $this->assertSame(0, ScheduleSpecialTime::count());
    }

    public function test_un_servicio_ya_cargado_avisa_y_se_reemplaza_completo(): void
    {
        $this->shift($this->tartagal, self::DATE, -150);

        $page = $this->openLoad()->assertMountedActionModalSee('Este servicio ya tiene horas especiales ese día');
        $this->assertSame('14:00', $this->state($page, 'Salta'));

        $page->fillForm(['times' => $this->times(['Salta' => '16:00'])])->callMountedAction()->assertHasNoFormErrors();

        $this->assertSame(1, ScheduleSpecialTime::count());
        $this->assertSame('16:00', $this->currentTimes(self::DATE)['Salta']);
    }

    public function test_el_aviso_de_dia_sin_servicio_usa_los_dias_de_la_ruta(): void
    {
        Setting::set(Setting::ROUTE_WEEKDAYS, json_encode([['route_id' => $this->tartagal->route_id, 'weekdays' => [1]]]));
        Setting::flushCache();

        $this->openLoad()->assertMountedActionModalSee('Ese día no hay servicio');
    }

    // ====================== Errores ======================

    public function test_horas_fuera_de_orden_marcan_la_parada_y_conservan_lo_escrito(): void
    {
        $page = $this->openLoad()
            ->fillForm(['times' => $this->times(['Salta' => '14:00', 'Gral. Güemes' => '13:00'])])
            ->goToNextWizardStep()
            ->assertHasFormErrors(['times.'.$this->location('Gral. Güemes')->id])
            ->assertMountedActionModalSee('Gral. Güemes (13:00) tiene que ser posterior a Salta (14:00).')
            ->assertNotDispatched('next-wizard-step');

        $this->assertSame('13:00', $this->state($page, 'Gral. Güemes'));

        $page->callMountedAction()->assertHasFormErrors(['times.'.$this->location('Gral. Güemes')->id]);
        $this->assertSame(0, ScheduleSpecialTime::count());

        $page->fillForm(['times' => $this->times(['Salta' => '14:00', 'Gral. Güemes' => '14:45'])])
            ->goToNextWizardStep()
            ->assertHasNoFormErrors();
    }

    public function test_una_parada_que_cruza_la_medianoche_se_rechaza(): void
    {
        $this->load(['times' => $this->times(['Tartagal' => '00:10'])])
            ->assertHasFormErrors(['times.'.$this->location('Tartagal')->id]);

        $this->assertSame(0, ScheduleSpecialTime::count());
    }

    public function test_sin_cambios_no_guarda_nada(): void
    {
        $this->load()
            ->assertHasFormErrors(['times.'.$this->location('Salta')->id])
            ->assertMountedActionModalSee('Todas las horas son las habituales')
            ->assertMountedActionModalDontSee('Para quitar las horas especiales');

        $this->assertSame(0, ScheduleSpecialTime::count());
    }

    public function test_editar_hasta_las_habituales_indica_como_quitarlas(): void
    {
        $this->shift($this->tartagal, self::DATE, -150);

        $page = Livewire::test(ManageSpecialTimes::class)->mountTableAction('editTimes', $this->row($this->tartagal));
        $this->setTime($page, 'Salta', '16:30')
            ->goToNextWizardStep()
            ->assertMountedActionModalSee('Para quitar las horas especiales, cerrá y usá');

        $this->assertSame('14:00', $this->currentTimes(self::DATE)['Salta']);
    }

    public function test_la_fecha_pasada_y_la_parada_vacia_se_rechazan(): void
    {
        $this->load(['date' => '2026-12-20', 'times' => $this->times(['Salta' => '14:00'])])
            ->assertHasFormErrors(['date']);
        $this->load(['times' => $this->times(['Salta' => null])])
            ->assertHasFormErrors(['times.'.$this->location('Salta')->id => 'required']);

        $this->assertSame(0, ScheduleSpecialTime::count());
    }

    public function test_mover_todo_fuera_del_dia_avisa_y_no_mueve_las_demas(): void
    {
        $page = $this->setTime($this->openLoad(), 'Salta', '17:10')
            ->assertHasFormErrors(['times.'.$this->location('Salta')->id])
            ->assertMountedActionModalSee('No se movieron las demás paradas: Tartagal pasaría al día siguiente.');
        $this->assertSame(['17:10', '17:20', '21:10', '21:40', '23:30'], $this->states($page));

        $this->setTime($page, 'Salta', '16:40')->assertHasNoFormErrors();
        $this->assertSame(['16:40', '17:30', '21:20', '21:50', '23:40'], $this->states($page));
    }

    // ====================== Revisión ======================

    public function test_la_revision_muestra_los_cambios_y_los_pasajeros_sin_guardar(): void
    {
        $trip = $this->createTrip($this->tartagal, self::DATE);
        $this->createTicket($trip, 'Salta', 'Tartagal');

        $this->openLoad()
            ->fillForm(['times' => $this->times(['Gral. Güemes' => '17:05'])])
            ->goToNextWizardStep()
            ->assertDispatched('next-wizard-step')
            ->assertMountedActionModalSee('Paradas que cambian')
            ->assertMountedActionModalSee('17:20 → 17:05')
            ->assertMountedActionModalSee('Hay 1 pasajero a avisar')
            ->assertMountedActionModalDontSee('16:30 →');

        $this->assertSame(0, ScheduleSpecialTime::count());
    }

    // ====================== Edición ======================

    public function test_edita_una_carga_hecha_por_comando(): void
    {
        $this->shift($this->tartagal, self::DATE, -150);

        $page = Livewire::test(ManageSpecialTimes::class)->mountTableAction('editTimes', $this->row($this->tartagal));
        $this->assertSame('14:00', $this->state($page, 'Salta'));

        $page->fillForm(['times' => [$this->location('Gral. Güemes')->id => '14:45']])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $times = $this->currentTimes(self::DATE);
        $this->assertSame(['14:00', '14:45', '21:00'], [$times['Salta'], $times['Gral. Güemes'], $times['Tartagal']]);
    }

    public function test_editar_no_permite_cambiar_de_servicio_ni_de_fecha(): void
    {
        $oran = $this->saltaOran();
        $this->shift($this->tartagal, self::DATE, -150);

        Livewire::test(ManageSpecialTimes::class)
            ->mountTableAction('editTimes', $this->row($this->tartagal))
            ->set('mountedActions.0.data.schedule_id', $oran->id)
            ->set('mountedActions.0.data.date', '2026-12-30')
            ->callMountedAction();

        $this->assertSame(0, ScheduleSpecialTime::where('schedule_id', $oran->id)->count());
        $this->assertSame(0, ScheduleSpecialTime::whereDate('date', '2026-12-30')->count());
        $this->assertSame('14:00', $this->currentTimes(self::DATE)['Salta']);
    }

    // ====================== Pasajeros y deshacer ======================

    public function test_lista_los_pasajeros_con_hora_nueva_telefono_y_vendedor(): void
    {
        $this->shift($this->tartagal, self::DATE, -150);
        $trip = $this->createTrip($this->tartagal, self::DATE);
        $withPhone = $this->createTicket($trip, 'Salta', 'Tartagal');
        $withPhone->sale->user->update(['name' => 'Carolina Ventas']);
        $withoutPhone = $this->createTicket($trip, 'Pichanal', 'Tartagal', ['seat_id' => $trip->bus->seats()->skip(1)->first()->id]);
        $withoutPhone->passenger->update(['first_name' => 'Pedro', 'phone_number' => null]);
        $deleted = $this->createTicket($trip, 'Salta', 'Tartagal', ['seat_id' => $trip->bus->seats()->skip(2)->first()->id]);
        $deleted->delete();

        Livewire::test(ManageSpecialTimes::class)
            ->mountTableAction('passengers', $this->row($this->tartagal))
            ->assertMountedActionModalSee(["N° {$withPhone->id} · Vendió Carolina Ventas", '3875550001', 'Sube en Salta a las 14:00'])
            ->assertMountedActionModalSee(["N° {$withoutPhone->id}", 'Pedro', 'Sin teléfono', 'Sube en Pichanal a las 18:40'])
            ->assertMountedActionModalSeeHtml('href="tel:3875550001"')
            ->assertMountedActionModalDontSee("N° {$deleted->id}");

        $this->assertSame(2, Ticket::count());
    }

    public function test_sin_boletos_informa_que_no_hay_a_quien_avisar(): void
    {
        $this->shift($this->tartagal, self::DATE, -150);

        Livewire::test(ManageSpecialTimes::class)
            ->mountTableAction('passengers', $this->row($this->tartagal))
            ->assertMountedActionModalSee('No hay pasajeros a avisar');
    }

    public function test_un_listado_abierto_sigue_sirviendo_si_otra_persona_guarda(): void
    {
        $this->shift($this->tartagal, self::DATE, -150);
        $row = $this->row($this->tartagal);
        $page = Livewire::test(ManageSpecialTimes::class);

        $this->shift($this->tartagal, self::DATE, -120);

        $page->mountTableAction('editTimes', $row);
        $this->assertSame('14:30', $this->state($page, 'Salta'));
    }

    public function test_volver_a_las_habituales_solo_afecta_a_ese_servicio(): void
    {
        $oran = $this->saltaOran();
        $this->shift($oran, self::DATE, -180);
        $this->shift($this->tartagal, self::DATE, -150);
        $this->createTicket($this->createTrip($this->tartagal, self::DATE), 'Salta', 'Tartagal');

        Livewire::test(ManageSpecialTimes::class)
            ->mountTableAction('restoreTimes', $this->row($this->tartagal))
            ->assertMountedActionModalSee('Hay 1 boleto vendido que va a volver a mostrar la hora habitual')
            ->callMountedAction()
            ->assertNotified('Horas habituales restauradas');

        $this->assertSame('16:30', $this->currentTimes(self::DATE)['Salta']);
        $this->assertSame('15:00 - 20:00', $oran->forDate(self::DATE)->display_name);
    }

    public function test_las_acciones_de_fila_tienen_menu_para_celular(): void
    {
        $actions = Livewire::test(ManageSpecialTimes::class)->instance()->getTable()->getRecordActions();

        $menu = collect($actions)->first(fn ($action): bool => $action instanceof ActionGroup);
        $this->assertSame('md:hidden', $menu->getExtraAttributes()['class']);
        $this->assertSame(['passengers', 'editTimes', 'restoreTimes'], array_keys($menu->getFlatActions()));

        $buttons = collect($actions)->reject(fn ($action): bool => $action instanceof ActionGroup);
        $this->assertCount(3, $buttons);
        $buttons->each(fn ($action) => $this->assertSame('hidden md:inline-flex', $action->getExtraAttributes()['class']));
    }

    // ====================== Ayudas ======================

    private function openLoad(): Testable
    {
        return Livewire::test(ManageSpecialTimes::class)
            ->mountAction('load')
            ->fillForm(['date' => self::DATE, 'schedule_id' => $this->tartagal->id]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function load(array $data = []): Testable
    {
        $page = $this->openLoad();

        return ($data === [] ? $page : $page->fillForm($data))->callMountedAction();
    }

    /**
     * Horas habituales del recorrido con los cambios indicados.
     *
     * @param  array<string, string|null>  $changes  Parada => hora.
     * @return array<int, string|null>
     */
    private function times(array $changes): array
    {
        return collect(['Salta' => '16:30', 'Gral. Güemes' => '17:20', 'Pichanal' => '21:10', 'Embarcación' => '21:40', 'Tartagal' => '23:30'])
            ->merge($changes)
            ->mapWithKeys(fn (?string $time, string $name): array => [$this->location($name)->id => $time])
            ->all();
    }

    private function state(Testable $page, string $stop): ?string
    {
        $time = $page->get('mountedActions.0.data.times.'.$this->location($stop)->id);

        return $time === null ? null : substr($time, 0, 5);
    }

    /** Escribe una hora como en el navegador, con sus efectos en vivo. */
    private function setTime(Testable $page, string $stop, ?string $time): Testable
    {
        return $page->set('mountedActions.0.data.times.'.$this->location($stop)->id, $time);
    }

    /**
     * @return list<string|null>
     */
    private function states(Testable $page): array
    {
        return array_map(fn (string $stop): ?string => $this->state($page, $stop), ['Salta', 'Gral. Güemes', 'Pichanal', 'Embarcación', 'Tartagal']);
    }

    private function shift(Schedule $schedule, string $date, int $minutes): void
    {
        $service = app(ScheduleSpecialTimesService::class);
        $service->save($schedule, $date, $service->plan($schedule, $date, $minutes));
    }

    private function row(Schedule $schedule, string $date = self::DATE): ScheduleSpecialTime
    {
        return ScheduleSpecialTime::where('schedule_id', $schedule->id)->whereDate('date', $date)->orderBy('id')->firstOrFail();
    }

    /**
     * @return array<string, string>
     */
    private function currentTimes(string $date): array
    {
        return app(ScheduleSpecialTimesService::class)->stops($this->tartagal, $date)->pluck('current', 'name')->all();
    }
}
