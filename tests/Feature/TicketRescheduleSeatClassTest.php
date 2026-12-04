<?php

namespace Tests\Feature;

use App\Models\Bus;
use App\Models\Location;
use App\Models\Passenger;
use App\Models\PaymentMethod;
use App\Models\Route;
use App\Models\RouteStop;
use App\Models\Sale;
use App\Models\Schedule;
use App\Models\Seat;
use App\Models\SeatClass;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\TicketEdit;
use App\Models\Trip;
use App\Models\User;
use App\Services\TicketRescheduleService;
use Carbon\Carbon;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Cambio de asiento con clases: un boleto "fijo" con clase registrada solo
 * va a asientos de su clase, salvo el cambio de clase explícito del
 * personal, que toma el precio de la clase nueva del día de la venta.
 */
class TicketRescheduleSeatClassTest extends TestCase
{
    use ConfiguresFixedPrice;
    use RefreshDatabase;

    private TicketRescheduleService $service;

    private Location $oran;

    private Location $salta;

    private Bus $bus;

    private Route $routeIda;

    private Route $routeVuelta;

    private Schedule $scheduleIda;

    private Schedule $scheduleVuelta;

    private SeatClass $alta;

    private SeatClass $baja;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::flushCache();
        $this->travelTo(Carbon::parse('2026-12-05 10:00'));
        $this->service = app(TicketRescheduleService::class);

        PaymentMethod::create(['code' => 'efectivo', 'label' => 'Efectivo', 'is_active' => true]);
        PaymentMethod::create(['code' => 'transfer', 'label' => 'Transferencia', 'is_active' => true]);

        $this->alta = SeatClass::factory()->create(['name' => 'Planta alta']);
        $this->baja = SeatClass::factory()->create(['name' => 'Planta baja']);

        $this->oran = Location::create(['name' => 'Orán R', 'is_active' => true]);
        $this->salta = Location::create(['name' => 'Salta R', 'is_active' => true]);

        $this->bus = Bus::create(['name' => 'Linea R', 'plate' => 'RRR111', 'seat_count' => 6, 'floors' => 2]);
        $classes = [1 => $this->baja, 2 => $this->baja, 3 => $this->alta, 4 => $this->alta, 5 => null, 6 => null];
        foreach ($classes as $number => $class) {
            Seat::create(['bus_id' => $this->bus->id, 'seat_number' => (string) $number, 'is_active' => true, 'floor' => '1', 'seat_class_id' => $class?->id]);
        }

        // Período de la venta (25/11) y el de hoy (desde el 02/12), con "Planta baja" más cara.
        Setting::set(Setting::PRECIO_FIJO_ACTIVO, '1');
        $this->setFixedPricePeriods([
            ['desde' => '2026-11-20', 'boleto' => 16000, 'seguro' => 6000, 'clases' => [$this->alta->id => 14000, $this->baja->id => 18000]],
            ['desde' => '2026-12-02', 'boleto' => 17000, 'seguro' => 7000, 'clases' => [$this->alta->id => 15000, $this->baja->id => 20000]],
        ]);

        $this->routeIda = Route::create(['name' => 'Orán - Salta R', 'bus_id' => $this->bus->id, 'is_active' => true]);
        RouteStop::create(['route_id' => $this->routeIda->id, 'location_id' => $this->oran->id, 'stop_order' => 1]);
        RouteStop::create(['route_id' => $this->routeIda->id, 'location_id' => $this->salta->id, 'stop_order' => 2]);
        $this->routeVuelta = Route::create(['name' => 'Salta - Orán R', 'bus_id' => $this->bus->id, 'is_active' => true]);
        RouteStop::create(['route_id' => $this->routeVuelta->id, 'location_id' => $this->salta->id, 'stop_order' => 1]);
        RouteStop::create(['route_id' => $this->routeVuelta->id, 'location_id' => $this->oran->id, 'stop_order' => 2]);

        $this->scheduleIda = Schedule::create(['route_id' => $this->routeIda->id, 'name' => 'Mañana', 'departure_time' => '08:00', 'arrival_time' => '12:00', 'is_active' => true]);
        $this->scheduleVuelta = Schedule::create(['route_id' => $this->routeVuelta->id, 'name' => 'Tarde', 'departure_time' => '17:00', 'arrival_time' => '21:00', 'is_active' => true]);

        $admin = User::factory()->superAdmin()->create();
        $this->actingAs($admin);
    }

    protected function tearDown(): void
    {
        Setting::flushCache();

        parent::tearDown();
    }

    // ====================== Restricción de clase ======================

    public function test_dentro_de_la_misma_clase_conserva_el_precio(): void
    {
        $ticket = $this->sellOneWay('3', price: 14000, class: $this->alta);

        $this->reschedule($ticket, '4');

        $ticket->refresh();
        $this->assertSame($this->seat('4')->id, $ticket->seat_id);
        $this->assertEquals(14000, $ticket->price);
        $this->assertSame('Planta alta', $ticket->seat_class_name);
        $this->assertSame(0, TicketEdit::count());
    }

    public function test_otra_clase_se_rechaza_sin_cambiar_de_clase(): void
    {
        $ticket = $this->sellOneWay('3', price: 14000, class: $this->alta);

        $this->assertRejected(
            fn () => $this->reschedule($ticket, '1'),
            'El asiento 1 es de Planta baja y el boleto es de Planta alta. Elegí un asiento de Planta alta o usá "Cambiar de clase".',
        );

        $this->assertSame($this->seat('3')->id, $ticket->fresh()->seat_id);
    }

    public function test_un_boleto_normal_no_puede_ir_a_planta_baja(): void
    {
        $ticket = $this->sellOneWay('5', price: 16000, class: null, className: 'Normal');

        $this->assertRejected(fn () => $this->reschedule($ticket, '1'), 'El asiento 1 es de Planta baja y el boleto es de Normal.');
        $this->reschedule($ticket, '6');

        $this->assertSame($this->seat('6')->id, $ticket->fresh()->seat_id);
    }

    public function test_un_boleto_anterior_a_las_clases_va_a_cualquier_asiento(): void
    {
        $ticket = $this->sellOneWay('5', price: 16000, class: null, className: null);

        $this->reschedule($ticket, '1');

        $ticket->refresh();
        $this->assertSame($this->seat('1')->id, $ticket->seat_id);
        $this->assertEquals(16000, $ticket->price);
        $this->assertNull($ticket->seat_class_name);
    }

    public function test_un_boleto_manual_va_a_cualquier_asiento_y_registra_la_clase_nueva(): void
    {
        $ticket = $this->sellOneWay('3', price: 15000, class: $this->alta, mode: Ticket::PRICE_MODE_MANUAL, classPrice: null);

        $this->reschedule($ticket, '1');

        $ticket->refresh();
        $this->assertEquals(15000, $ticket->price);
        $this->assertSame('Planta baja', $ticket->seat_class_name);
        $this->assertSame($this->baja->id, $ticket->seat_class_id);
        $this->assertNull($ticket->seat_class_price);
        $this->assertSame(0, TicketEdit::count());
    }

    public function test_cambiar_de_clase_no_aplica_al_cliente(): void
    {
        $ticket = $this->sellOneWay('3', price: 14000, class: $this->alta);

        $this->assertRejected(
            fn () => $this->service->rescheduleForActor($ticket, $this->payload('1') + ['change_class' => true], null, false, 1),
            'El asiento 1 no es de la clase de tu boleto (Planta alta). Elegí un asiento de Planta alta.',
        );
    }

    // ====================== Cambio de clase por el personal ======================

    public function test_pasar_a_una_clase_mas_cara_con_el_precio_del_dia_de_la_venta(): void
    {
        $ticket = $this->sellOneWay('3', price: 14000, class: $this->alta);

        $this->reschedule($ticket, '1', changeClass: true);

        $ticket->refresh();
        $this->assertEquals(18000, $ticket->price);
        $this->assertSame('Planta baja', $ticket->seat_class_name);
        $this->assertSame($this->baja->id, $ticket->seat_class_id);
        $this->assertSame(18000, $ticket->seat_class_price);
        $this->assertEquals(18000, $ticket->sale->fresh()->total_amount);
        $this->assertSame('2026-11-25', $ticket->sale->fresh()->sale_date->format('Y-m-d'));
    }

    public function test_pasar_a_una_clase_mas_barata(): void
    {
        $ticket = $this->sellOneWay('1', price: 18000, class: $this->baja, classPrice: 18000);

        $this->reschedule($ticket, '3', changeClass: true);

        $this->assertEquals(14000, $ticket->fresh()->price);
    }

    public function test_con_menor_suma_el_seguro_registrado(): void
    {
        $ticket = $this->sellOneWay('3', price: 20000, class: $this->alta, withChild: true);

        $this->reschedule($ticket, '1', changeClass: true);

        $ticket->refresh();
        $this->assertEquals(24000, $ticket->price);
        $this->assertSame(6000, $ticket->child_insurance);
    }

    public function test_el_otro_tramo_no_cambia(): void
    {
        [$ida, $vuelta] = $this->sellRoundTrip('3', '4', $this->alta, 14000);

        $this->service->reschedule($vuelta, [
            'scope' => 'outbound',
            'date' => '2026-12-12',
            'schedule_id' => $this->scheduleVuelta->id,
            'seat_id' => $this->seat('1')->id,
            'change_class' => true,
        ]);

        $this->assertEquals(18000, $vuelta->fresh()->price);
        $this->assertEquals(14000, $ida->fresh()->price);
        $this->assertSame('Planta alta', $ida->fresh()->seat_class_name);
        $this->assertEquals(32000, $ida->sale->fresh()->total_amount);
    }

    public function test_el_historial_registra_el_precio_y_la_clase(): void
    {
        $ticket = $this->sellOneWay('3', price: 14000, class: $this->alta);

        $this->reschedule($ticket, '1', changeClass: true);

        $edits = TicketEdit::query()->where('ticket_id', $ticket->id)->orderBy('id')->get();
        $this->assertSame(
            [['price', 'Precio', '14000', '18000'], ['seat_class', 'Clase', 'Planta alta', 'Planta baja']],
            $edits->map(fn (TicketEdit $edit): array => [$edit->field, $edit->field_label, $edit->old_value, $edit->new_value])->all(),
        );
        $this->assertSame(TicketRescheduleService::CLASS_CHANGE_REASON, $edits->first()->reason);
        $this->assertSame(Auth::id(), $edits->first()->user_id);
    }

    public function test_puede_cambiar_el_metodo_de_pago_de_todo_el_boleto(): void
    {
        $ticket = $this->sellOneWay('3', price: 14000, class: $this->alta);

        $this->reschedule($ticket, '1', changeClass: true, extra: ['payment_method' => 'transfer']);

        $this->assertSame('transfer', $ticket->fresh()->payment_method);
        $this->assertTrue(TicketEdit::query()->where('field', TicketEdit::FIELD_PAYMENT_METHOD)->where('new_value', 'transfer')->exists());
    }

    public function test_el_metodo_nuevo_se_aplica_a_todo_el_pasaje(): void
    {
        [$ida, $vuelta] = $this->sellRoundTrip('3', '4', $this->alta, 14000);

        $this->rescheduleReturnToBaja($vuelta, ['payment_method' => 'transfer']);

        $this->assertEquals(18000, $vuelta->fresh()->price);
        $this->assertSame('transfer', $vuelta->fresh()->payment_method);
        $this->assertEquals(14000, $ida->fresh()->price);
        $this->assertSame('transfer', $ida->fresh()->payment_method);
        $this->assertEquals(32000, $ida->sale->fresh()->total_amount);

        $idaEdits = TicketEdit::query()->where('ticket_id', $ida->id)->get();
        $this->assertSame(
            [[TicketEdit::FIELD_PAYMENT_METHOD, 'efectivo', 'transfer', TicketRescheduleService::CLASS_CHANGE_REASON]],
            $idaEdits->map(fn (TicketEdit $edit): array => [$edit->field, $edit->old_value, $edit->new_value, $edit->reason])->all(),
        );
    }

    public function test_el_aviso_del_metodo_nombra_el_otro_boleto_del_pasaje(): void
    {
        [$ida, $vuelta] = $this->sellRoundTrip('3', '4', $this->alta, 14000);

        $this->page($ida)
            ->set('data.change_class', true)
            ->assertSee("Se aplica a todo el pasaje: también cambia en el boleto de vuelta N° {$vuelta->id}.");
    }

    public function test_solo_ida_no_muestra_aviso_de_pasaje(): void
    {
        $ticket = $this->sellOneWay('3', price: 14000, class: $this->alta);

        $this->page($ticket)
            ->set('data.change_class', true)
            ->assertDontSee('Se aplica a todo el pasaje')
            ->assertDontSee('Si lo cambiás, cambia para todo el boleto.');
    }

    public function test_con_el_otro_tramo_eliminado_el_metodo_cambia_solo_en_este_boleto(): void
    {
        [$ida, $vuelta] = $this->sellRoundTrip('3', '4', $this->alta, 14000);
        $ida->delete();

        $this->rescheduleReturnToBaja($vuelta, ['payment_method' => 'transfer']);

        $this->assertSame('transfer', $vuelta->fresh()->payment_method);
        $this->assertSame('efectivo', Ticket::withTrashed()->findOrFail($ida->id)->payment_method);
    }

    public function test_sin_tocar_el_metodo_un_pasaje_con_metodos_distintos_los_conserva(): void
    {
        [$ida, $vuelta] = $this->sellRoundTrip('3', '4', $this->alta, 14000);
        $ida->forceFill(['payment_method' => 'transfer'])->save();

        // El campo arranca con el método del boleto que se reprograma (la vuelta).
        $this->rescheduleReturnToBaja($vuelta, ['payment_method' => 'efectivo']);

        $this->assertEquals(18000, $vuelta->fresh()->price);
        $this->assertSame('efectivo', $vuelta->fresh()->payment_method);
        $this->assertSame('transfer', $ida->fresh()->payment_method);
        $this->assertFalse(TicketEdit::query()->where('field', TicketEdit::FIELD_PAYMENT_METHOD)->exists());
    }

    public function test_una_clase_sin_precio_rechaza_el_cambio(): void
    {
        $cama = SeatClass::factory()->create(['name' => 'Cama']);
        $this->seat('2')->update(['seat_class_id' => $cama->id]);
        $ticket = $this->sellOneWay('3', price: 14000, class: $this->alta);

        $this->assertRejected(
            fn () => $this->reschedule($ticket, '2', changeClass: true),
            'Falta el precio de Cama. Pedile a un administrador que lo cargue.',
        );

        $ticket->refresh();
        $this->assertEquals(14000, $ticket->price);
        $this->assertSame($this->seat('3')->id, $ticket->seat_id);
    }

    public function test_si_el_periodo_de_la_venta_no_tiene_la_clase_usa_el_de_hoy(): void
    {
        $cama = SeatClass::factory()->create(['name' => 'Cama']);
        $this->seat('2')->update(['seat_class_id' => $cama->id]);
        $periods = Setting::precioFijoPeriodos();
        $periods[1]['clases'][$cama->id] = 30000;
        $this->setFixedPricePeriods($periods);
        $ticket = $this->sellOneWay('3', price: 14000, class: $this->alta);

        $this->reschedule($ticket, '2', changeClass: true);

        $this->assertEquals(30000, $ticket->fresh()->price);
    }

    // ====================== Formulario de reprogramación ======================

    public function test_el_selector_marca_los_asientos_de_otra_clase(): void
    {
        $ticket = $this->sellOneWay('3', price: 14000, class: $this->alta);

        $html = $this->page($ticket)->html();

        $this->assertStringContainsString('title="Otra clase"', $html);
        $this->assertStringContainsString('title="Asiento 4 · Planta alta"', $html);
        $this->assertStringContainsString('Cambiar de clase', $html);
    }

    public function test_un_boleto_sin_clase_no_ve_restriccion_ni_cambio_de_clase(): void
    {
        $ticket = $this->sellOneWay('5', price: 16000, class: null, className: null);

        $html = $this->page($ticket)->html();

        $this->assertStringNotContainsString('title="Otra clase"', $html);
        $this->assertStringNotContainsString('Cambiar de clase', $html);
    }

    public function test_avisa_cuando_no_quedan_asientos_de_la_clase(): void
    {
        $ticket = $this->sellOneWay('3', price: 14000, class: $this->alta);
        $target = $this->trip($this->routeIda, $this->scheduleIda, '2026-12-10');
        foreach (['3', '4'] as $number) {
            $other = $this->sellOneWay($number, price: 14000, class: $this->alta);
            $other->update(['trip_id' => $target->id]);
        }

        $this->page($ticket)->assertSee('No quedan asientos de Planta alta en este viaje.');
    }

    public function test_cambiar_de_clase_muestra_la_diferencia_y_confirma(): void
    {
        $ticket = $this->sellOneWay('3', price: 14000, class: $this->alta);

        $this->page($ticket)
            ->set('data.change_class', true)
            ->assertSet('data.payment_method', 'efectivo')
            ->set('data.seat_ids', [$this->seat('1')->id])
            ->assertSee('Ida: Planta alta $14.000 → Planta baja $18.000 (+$4.000)')
            ->call('confirmReschedule');

        $ticket->refresh();
        $this->assertSame($this->seat('1')->id, $ticket->seat_id);
        $this->assertEquals(18000, $ticket->price);
        $this->assertSame('Planta baja', $ticket->seat_class_name);
    }

    public function test_el_modal_de_confirmacion_muestra_la_diferencia_del_cambio_de_clase(): void
    {
        $ticket = $this->sellOneWay('3', price: 14000, class: $this->alta);

        // El asiento llega al servidor recién al abrir el modal (el selector no
        // sincroniza en cada clic), así que la diferencia tiene que estar ahí.
        $this->page($ticket)
            ->set('data.change_class', true)
            ->set('data.seat_ids', [$this->seat('1')->id])
            ->mountAction($this->confirmAction())
            ->assertActionMounted($this->confirmAction())
            ->assertMountedActionModalSee('Ida: Planta alta $14.000 → Planta baja $18.000 (+$4.000)');
    }

    public function test_el_modal_de_confirmacion_no_muestra_diferencia_en_la_misma_clase(): void
    {
        $ticket = $this->sellOneWay('3', price: 14000, class: $this->alta);

        $this->page($ticket)
            ->set('data.change_class', true)
            ->set('data.seat_ids', [$this->seat('4')->id])
            ->mountAction($this->confirmAction())
            ->assertActionMounted($this->confirmAction())
            ->assertMountedActionModalDontSee('→ Planta');
    }

    public function test_sin_cambiar_de_clase_la_pagina_no_mueve_a_otra_clase(): void
    {
        $ticket = $this->sellOneWay('3', price: 14000, class: $this->alta);

        $this->page($ticket)
            ->set('data.seat_ids', [$this->seat('1')->id])
            ->call('confirmReschedule')
            ->assertNotified('No se pudo reprogramar');

        $this->assertSame($this->seat('3')->id, $ticket->fresh()->seat_id);
    }

    public function test_asignar_fecha_a_un_pendiente_respeta_su_clase(): void
    {
        $ticket = $this->sellOneWay('1', price: 18000, class: $this->baja, classPrice: 18000);
        $ticket->update(['trip_id' => null, 'seat_id' => null, 'bus_id' => $this->bus->id]);

        $html = $this->page($ticket->fresh())->html();

        $this->assertStringContainsString('title="Otra clase"', $html);
        $this->assertStringContainsString('title="Asiento 2 · Planta baja"', $html);
    }

    private function page(Ticket $ticket): \Livewire\Features\SupportTesting\Testable
    {
        return \Livewire\Livewire::test(\App\Filament\Resources\Tickets\Pages\RescheduleTicket::class, ['record' => $ticket->id])
            ->set('data.date', '2026-12-10')
            ->set('data.schedule_id', $this->scheduleIda->id);
    }

    // ====================== Helpers ======================

    /** Botón "Confirmar reprogramación", que vive en el pie del formulario. */
    private function confirmAction(): TestAction
    {
        return TestAction::make('confirm_reschedule')->schemaComponent('form-actions', 'content');
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function reschedule(Ticket $ticket, string $seat, bool $changeClass = false, array $extra = []): void
    {
        $this->service->reschedule($ticket, $this->payload($seat) + ($changeClass ? ['change_class' => true] : []) + $extra);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(string $seat): array
    {
        return [
            'scope' => 'outbound',
            'date' => '2026-12-10',
            'schedule_id' => $this->scheduleIda->id,
            'seat_id' => $this->seat($seat)->id,
        ];
    }

    /**
     * Reprograma la vuelta a un asiento "Planta baja" con "Cambiar de clase".
     *
     * @param  array<string, mixed>  $extra
     */
    private function rescheduleReturnToBaja(Ticket $vuelta, array $extra = []): void
    {
        $this->service->reschedule($vuelta, [
            'scope' => 'outbound',
            'date' => '2026-12-12',
            'schedule_id' => $this->scheduleVuelta->id,
            'seat_id' => $this->seat('1')->id,
            'change_class' => true,
        ] + $extra);
    }

    private function assertRejected(callable $action, string $message): void
    {
        try {
            $action();
            $this->fail('El cambio debió rechazarse.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString($message, implode(' ', array_merge(...array_values($e->errors()))));
        }
    }

    private function seat(string $number): Seat
    {
        return Seat::where('bus_id', $this->bus->id)->where('seat_number', $number)->firstOrFail();
    }

    private function sale(float $total): Sale
    {
        $sale = Sale::create(['user_id' => Auth::id(), 'sale_date' => '2026-11-25 10:00:00', 'total_amount' => $total]);
        $sale->forceFill(['created_at' => '2026-11-25 10:00:00'])->saveQuietly();

        return $sale;
    }

    private function passenger(): Passenger
    {
        return Passenger::create(['first_name' => 'Juan', 'last_name' => 'Pérez', 'dni' => (string) random_int(30000000, 39999999), 'passenger_type' => 'adult']);
    }

    private function trip(Route $route, Schedule $schedule, string $date): Trip
    {
        return Trip::create(['route_id' => $route->id, 'schedule_id' => $schedule->id, 'bus_id' => $this->bus->id, 'trip_date' => $date]);
    }

    private function sellOneWay(
        string $seat,
        float $price,
        ?SeatClass $class,
        string $mode = Ticket::PRICE_MODE_FIXED,
        ?int $classPrice = 14000,
        bool $withChild = false,
        ?string $className = 'from-class',
    ): Ticket {
        return Ticket::create([
            'sale_id' => $this->sale($price)->id,
            'trip_id' => $this->trip($this->routeIda, $this->scheduleIda, '2026-12-08')->id,
            'seat_id' => $this->seat($seat)->id,
            'passenger_id' => $this->passenger()->id,
            'is_round_trip' => false,
            'is_return_leg' => false,
            'travels_with_child' => $withChild,
            'origin_location_id' => $this->oran->id,
            'destination_location_id' => $this->salta->id,
            'price' => $price,
            'price_mode' => $className === null ? null : $mode,
            'child_insurance' => $mode === Ticket::PRICE_MODE_FIXED && $className !== null ? 6000 : null,
            'payment_method' => 'efectivo',
            'seat_class_id' => $class?->id,
            'seat_class_name' => $className === 'from-class' ? $class?->name : $className,
            'seat_class_price' => $className === null ? null : $classPrice,
        ]);
    }

    /**
     * @return array{0: Ticket, 1: Ticket}
     */
    private function sellRoundTrip(string $seat, string $returnSeat, SeatClass $class, int $price): array
    {
        $sale = $this->sale($price * 2);
        $passenger = $this->passenger();
        $tripIda = $this->trip($this->routeIda, $this->scheduleIda, '2026-12-08');
        $tripVuelta = $this->trip($this->routeVuelta, $this->scheduleVuelta, '2026-12-09');
        $common = [
            'sale_id' => $sale->id,
            'passenger_id' => $passenger->id,
            'is_round_trip' => true,
            'price' => $price,
            'price_mode' => Ticket::PRICE_MODE_FIXED,
            'child_insurance' => 6000,
            'payment_method' => 'efectivo',
            'seat_class_id' => $class->id,
            'seat_class_name' => $class->name,
            'seat_class_price' => $price,
        ];

        $ida = Ticket::create($common + [
            'trip_id' => $tripIda->id,
            'seat_id' => $this->seat($seat)->id,
            'return_trip_id' => $tripVuelta->id,
            'is_return_leg' => false,
            'origin_location_id' => $this->oran->id,
            'destination_location_id' => $this->salta->id,
        ]);
        $vuelta = Ticket::create($common + [
            'trip_id' => $tripVuelta->id,
            'seat_id' => $this->seat($returnSeat)->id,
            'is_return_leg' => true,
            'origin_location_id' => $this->salta->id,
            'destination_location_id' => $this->oran->id,
        ]);

        return [$ida, $vuelta];
    }
}
