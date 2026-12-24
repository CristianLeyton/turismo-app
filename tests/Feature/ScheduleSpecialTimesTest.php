<?php

namespace Tests\Feature;

use App\Filament\Client\Schemas\ClientTicketAssignForm;
use App\Filament\Resources\Tickets\Pages\CreateTicket;
use App\Filament\Resources\Tickets\Schemas\TicketRescheduleForm;
use App\Filament\Resources\Trips\Pages\ManageTrips;
use App\Models\Schedule;
use App\Models\ScheduleSpecialTime;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\TicketEdit;
use App\Models\User;
use App\Services\ScheduleSpecialTimesService;
use App\Services\TripTimesService;
use App\Support\ClientAdvanceNotice;
use App\Support\SaleCutoff;
use Carbon\Carbon;
use Filament\Forms\Components\Select;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Horas especiales de un horario en una fecha: rigen solo ese día y en todos
 * los lugares que muestran o usan la hora (spec special-times).
 */
class ScheduleSpecialTimesTest extends TestCase
{
    use CreatesSpecialTimesRoutes, RefreshDatabase;

    private const SPECIAL = '2026-12-31';

    private const NORMAL = '2026-12-30';

    private Schedule $schedule;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::flushCache();
        $this->travelTo(Carbon::parse('2026-12-24 10:00:00'));
        $this->schedule = $this->saltaTartagal();
    }

    protected function tearDown(): void
    {
        Setting::flushCache();

        parent::tearDown();
    }

    // ====================== Regla ======================

    public function test_la_fecha_especial_reemplaza_las_horas_y_las_demas_no_cambian(): void
    {
        $this->loadSpecialTimes();

        $special = $this->createTrip($this->schedule, self::SPECIAL);
        $normal = $this->createTrip($this->schedule, self::NORMAL);

        $this->assertSame(['14:00', '21:00'], [$special->departure_time->format('H:i'), $special->arrival_time->format('H:i')]);
        $this->assertSame(['16:30', '23:00'], [$normal->departure_time->format('H:i'), $normal->arrival_time->format('H:i')]);
        $this->assertSame('2026-12-31 14:45', $special->departureDateTimeForStop($this->location('Gral. Güemes')->id)->format('Y-m-d H:i'));
        $this->assertSame('2026-12-30 17:20', $normal->departureDateTimeForStop($this->location('Gral. Güemes')->id)->format('Y-m-d H:i'));
    }

    public function test_otro_horario_de_la_misma_fecha_conserva_sus_horas(): void
    {
        $this->loadSpecialTimes();

        $this->assertSame('18:00', $this->createTrip($this->saltaOran(), self::SPECIAL)->departure_time->format('H:i'));
    }

    public function test_una_parada_sin_hora_especial_conserva_la_habitual(): void
    {
        ScheduleSpecialTime::create([
            'date' => self::SPECIAL,
            'schedule_id' => $this->schedule->id,
            'location_id' => $this->location('Salta')->id,
            'time' => '14:00',
        ]);

        $trip = $this->createTrip($this->schedule, self::SPECIAL);
        $pichanal = $this->location('Pichanal')->id;

        $this->assertSame('14:00', $trip->departure_time->format('H:i'));
        $this->assertSame('23:00', $trip->arrival_time->format('H:i'));
        $this->assertSame('21:10', $trip->route->getDepartureTimeForStop($pichanal, $trip->schedule)->format('H:i'));
        $this->assertSame('21:10', $trip->route->getArrivalTimeForStop($pichanal, $trip->schedule)->format('H:i'));
    }

    public function test_no_se_puede_repetir_fecha_horario_y_parada(): void
    {
        $row = [
            'date' => self::SPECIAL,
            'schedule_id' => $this->schedule->id,
            'location_id' => $this->location('Salta')->id,
            'time' => '14:00',
        ];
        ScheduleSpecialTime::create($row);

        $this->expectException(UniqueConstraintViolationException::class);
        ScheduleSpecialTime::create($row);
    }

    public function test_guardar_el_horario_de_una_fecha_no_pisa_las_horas_habituales(): void
    {
        $this->loadSpecialTimes();

        $dated = $this->createTrip($this->schedule, self::SPECIAL)->schedule;
        $dated->update(['name' => 'Tarde']);

        $fresh = $this->schedule->fresh();
        $this->assertSame('Tarde', $fresh->name);
        $this->assertSame(['16:30', '23:00'], [$fresh->formatted_departure_time, $fresh->formatted_arrival_time]);
    }

    public function test_el_horario_de_una_fecha_se_puede_pedir_para_otra(): void
    {
        $this->loadSpecialTimes();

        $dated = $this->schedule->forDate(self::SPECIAL);

        $this->assertSame('14:00', $dated->formatted_departure_time);
        $this->assertSame('16:30', $dated->forDate(self::NORMAL)->formatted_departure_time);
        $this->assertSame('14:00', $dated->forDate(self::SPECIAL)->formatted_departure_time);
    }

    public function test_varios_viajes_leen_las_horas_especiales_una_sola_vez(): void
    {
        $this->loadSpecialTimes();
        $trips = collect([self::SPECIAL, self::NORMAL, '2026-12-29', '2026-12-28'])
            ->map(fn (string $date) => $this->createTrip($this->schedule, $date)->fresh('schedule'));

        app(\App\Support\SpecialTimes::class)->flush();
        DB::enableQueryLog();
        $trips->each(fn ($trip) => $trip->departure_time);
        $queries = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'schedule_special_times'));

        $this->assertCount(1, $queries);
    }

    // ====================== Boletos y viajes ======================

    public function test_un_boleto_ya_vendido_muestra_la_hora_nueva_sin_modificarse(): void
    {
        $ticket = $this->createTicket($this->createTrip($this->schedule, self::SPECIAL), 'Gral. Güemes', 'Tartagal')->fresh();
        $before = $ticket->getAttributes();
        $this->assertStringContainsString('17:20', $this->ticketSummary($ticket));

        $this->loadSpecialTimes();

        foreach ([$this->ticketSummary($ticket->fresh()), $this->ticketPdf($ticket->fresh())] as $html) {
            $this->assertStringContainsString('14:45', $html);
            $this->assertStringContainsString('21:00', $html);
            $this->assertStringNotContainsString('17:20', $html);
            $this->assertStringNotContainsString('16:30', $html);
        }

        $this->assertSame($before, $ticket->fresh()->getAttributes());
        $this->assertSame(0, TicketEdit::count());
    }

    public function test_el_link_publico_entrega_el_pdf_con_la_hora_nueva(): void
    {
        $ticket = $this->createTicket($this->createTrip($this->schedule, self::SPECIAL), 'Salta', 'Tartagal');
        $this->loadSpecialTimes();

        $html = '';
        View::composer('tickets.pdf.passenger-tickets', function ($view) use (&$html, &$rendering): void {
            if (! $rendering) {
                $rendering = true;
                $html = view('tickets.pdf.passenger-tickets', $view->getData())->render();
            }
        });

        $this->get(route('boletos.share.pdf', $ticket->fresh()->shareToken()))->assertOk();

        $this->assertStringContainsString('14:00', $html);
        $this->assertStringNotContainsString('16:30', $html);
    }

    public function test_en_un_ida_y_vuelta_solo_cambia_el_tramo_de_la_fecha_especial(): void
    {
        $back = $this->createSchedule('Tartagal - Salta', '00:05', '06:30', ['Tartagal' => 0, 'Salta' => 385]);
        $this->loadSpecialTimes();

        $ida = $this->createTicket($this->createTrip($this->schedule, self::SPECIAL), 'Salta', 'Tartagal', ['is_round_trip' => true]);
        $vuelta = $this->createTicket($this->createTrip($back, '2027-01-04'), 'Tartagal', 'Salta', [
            'is_round_trip' => true,
            'is_return_leg' => true,
            'sale_id' => $ida->sale_id,
            'passenger_id' => $ida->passenger_id,
        ]);

        $html = $this->ticketSummary($ida->fresh());

        $this->assertStringContainsString('14:00', $html);
        $this->assertStringContainsString('00:05', $html);
        $this->assertSame('00:05', $vuelta->fresh()->getBoardingDepartureTime()->format('H:i'));
    }

    public function test_el_listado_de_viajes_muestra_las_horas_de_cada_fecha(): void
    {
        $this->loadSpecialTimes();
        $special = $this->createTrip($this->schedule, self::SPECIAL);
        $normal = $this->createTrip($this->schedule, self::NORMAL);
        $this->createTicket($special, 'Salta', 'Tartagal');
        $this->createTicket($normal, 'Salta', 'Tartagal');
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ManageTrips::class)
            ->assertTableColumnStateSet('departure_time', '14:00 - 21:00', $special)
            ->assertTableColumnStateSet('departure_time', '16:30 - 23:00', $normal);
    }

    public function test_la_lista_de_pasajeros_y_su_pdf_usan_las_horas_especiales(): void
    {
        $this->loadSpecialTimes();
        $trip = $this->createTrip($this->schedule, self::SPECIAL);
        $this->createTicket($trip, 'Gral. Güemes', 'Embarcación');
        $trip = $trip->fresh();
        $passengers = $trip->getPassengersWithDetails();

        $this->assertStringContainsString('14:00', view('filament.trips.trip-details', ['trip' => $trip, 'passengers' => $passengers])->render());
        $this->assertStringContainsString('14:00', view('pdf.trip-details', ['trip' => $trip, 'passengers' => $passengers, 'passengersCount' => 1])->render());
        $this->assertSame(['14:45', '19:10'], array_values(collect($trip->getTicketsWithDetails()->first())->only(['departure_time', 'arrival_time'])->all()));
    }

    // ====================== Venta, reprogramación y clientes ======================

    public function test_la_venta_ofrece_las_horas_de_la_fecha_elegida(): void
    {
        $this->loadSpecialTimes();
        $this->actingAs(User::factory()->vendedor()->create());

        $this->assertSame(['14:00 - 21:00 · Coche Salta - Tartagal'], $this->saleOptions(self::SPECIAL));
        $this->assertSame(['16:30 - 23:00 · Coche Salta - Tartagal'], $this->saleOptions(self::NORMAL));
    }

    public function test_el_resumen_de_la_venta_coincide_con_el_boleto(): void
    {
        $this->loadSpecialTimes();
        $trip = $this->createTrip($this->schedule, self::SPECIAL);
        $ticket = $this->createTicket($trip, 'Gral. Güemes', 'Pichanal');

        $times = app(TripTimesService::class)->getLegTimes($trip, $this->schedule->fresh(), $ticket->origin_location_id, $ticket->destination_location_id);

        $this->assertSame(['14:45', '18:40'], [$times['departure']->format('H:i'), $times['arrival']->format('H:i')]);
        $this->assertSame('14:45', $ticket->getBoardingDepartureTime()->format('H:i'));
        $this->assertSame('18:40', $ticket->getBoardingArrivalTime()->format('H:i'));
    }

    public function test_la_vuelta_del_mismo_dia_se_compara_con_las_horas_de_esa_fecha(): void
    {
        // Habitual: la ida sale 15:00 y la vuelta 16:30. Con la vuelta a las
        // 14:00, ese día ya no hay vuelta posible.
        $ida = $this->createSchedule('Tartagal - Salta', '15:00', '22:00', ['Tartagal' => 0, 'Salta' => 420]);
        $this->loadSpecialTimes();
        $this->actingAs(User::factory()->vendedor()->create());

        $this->assertCount(1, $this->returnOptions($ida, self::NORMAL));
        $this->assertCount(0, $this->returnOptions($ida, self::SPECIAL));
    }

    public function test_el_cierre_de_ventas_cuenta_desde_la_hora_especial(): void
    {
        $this->loadSpecialTimes();
        Setting::set(Setting::VENTA_LIMITE_HORAS, '1');
        $this->actingAs(User::factory()->vendedor()->create());
        $salta = $this->location('Salta')->id;
        $trip = $this->createTrip($this->schedule, self::SPECIAL);

        $this->travelTo(Carbon::parse(self::SPECIAL.' 14:59:00'));
        $this->assertNull(SaleCutoff::blockReasonForSchedule(self::SPECIAL, $this->schedule, $salta));
        $this->assertNull(SaleCutoff::blockReasonForTrip($trip, $salta, 'ida'));

        $this->travelTo(Carbon::parse(self::SPECIAL.' 15:01:00'));
        $this->assertNotNull(SaleCutoff::blockReasonForSchedule(self::SPECIAL, $this->schedule, $salta));
        $this->assertNotNull(SaleCutoff::blockReasonForTrip($trip, $salta, 'ida'));
        $this->assertSame([], $this->saleOptions(self::SPECIAL));
    }

    public function test_la_anticipacion_del_cliente_cuenta_desde_la_hora_especial(): void
    {
        $this->loadSpecialTimes();
        Setting::set(Setting::CLIENT_ADVANCE_NOTICE_HOURS, '24');

        $this->travelTo(Carbon::parse(self::NORMAL.' 14:00:00'));
        $this->assertTrue(ClientAdvanceNotice::allows($this->schedule, self::SPECIAL));

        $this->travelTo(Carbon::parse(self::NORMAL.' 15:00:00'));
        $this->assertFalse(ClientAdvanceNotice::allows($this->schedule, self::SPECIAL));
    }

    public function test_reprogramacion_y_panel_de_clientes_ofrecen_las_horas_de_la_fecha(): void
    {
        $this->loadSpecialTimes();
        $segment = [$this->location('Salta')->id, $this->location('Tartagal')->id];

        $this->assertStringContainsString('14:00 - 21:00', $this->callPrivate(TicketRescheduleForm::class, 'scheduleOptions', ...[...$segment, new Ticket, self::SPECIAL])[$this->schedule->id]);
        $this->assertStringContainsString('16:30 - 23:00', $this->callPrivate(TicketRescheduleForm::class, 'scheduleOptions', ...[...$segment, new Ticket, self::NORMAL])[$this->schedule->id]);
        $this->assertSame('14:00 - 21:00', $this->callPrivate(ClientTicketAssignForm::class, 'scheduleOptions', ...[...$segment, self::SPECIAL])[$this->schedule->id]);
        $this->assertSame('16:30 - 23:00', $this->callPrivate(ClientTicketAssignForm::class, 'scheduleOptions', ...[...$segment, self::NORMAL])[$this->schedule->id]);
    }

    // ====================== Helpers ======================

    /** Carga del 31/12: Salta 14:00, Güemes 14:45 y el resto 2 h 30 antes. */
    private function loadSpecialTimes(): void
    {
        $service = app(ScheduleSpecialTimesService::class);
        $service->save($this->schedule, self::SPECIAL, $service->plan($this->schedule, self::SPECIAL, -150, ['Gral. Güemes' => '14:45']));
    }

    private function ticketSummary(Ticket $ticket): string
    {
        return view('tickets.infolist-summary-header', ['record' => $ticket])->render();
    }

    private function ticketPdf(Ticket $ticket): string
    {
        return view('tickets.pdf.passenger-tickets', [
            'sale' => $ticket->sale,
            'tickets' => collect([$ticket]),
            'passenger' => $ticket->passenger,
            'isRoundTrip' => false,
        ])->render();
    }

    /**
     * @return list<string>
     */
    private function saleOptions(string $date): array
    {
        return $this->selectOptions('schedule_id', [
            'bus_id' => (string) $this->schedule->route->bus_id,
            'origin_location_id' => (string) $this->location('Salta')->id,
            'destination_location_id' => (string) $this->location('Tartagal')->id,
            'departure_date' => $date,
        ]);
    }

    /**
     * @return list<string>
     */
    private function returnOptions(Schedule $ida, string $date): array
    {
        return $this->selectOptions('return_schedule_id', [
            'bus_id' => (string) $ida->route->bus_id,
            'origin_location_id' => (string) $this->location('Tartagal')->id,
            'destination_location_id' => (string) $this->location('Salta')->id,
            'departure_date' => $date,
            'schedule_id' => (string) $ida->id,
            'is_round_trip' => true,
            'return_date' => $date,
        ]);
    }

    /**
     * @param  array<string, mixed>  $state
     * @return list<string>
     */
    private function selectOptions(string $field, array $state): array
    {
        $page = Livewire::test(CreateTicket::class);

        foreach ($state as $key => $value) {
            $page->set("data.{$key}", $value);
        }

        $select = collect($page->instance()->form->getFlatFields(withHidden: true))
            ->first(fn ($component): bool => $component instanceof Select && $component->getName() === $field);

        return array_values($select->getOptions());
    }

    private function callPrivate(string $class, string $method, mixed ...$arguments): mixed
    {
        return (new ReflectionMethod($class, $method))->invoke(null, ...$arguments);
    }
}
