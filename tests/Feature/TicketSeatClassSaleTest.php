<?php

namespace Tests\Feature;

use App\Filament\Resources\Tickets\Pages\CreateTicket;
use App\Models\Bus;
use App\Models\Clients;
use App\Models\Location;
use App\Models\PaymentMethod;
use App\Models\Route;
use App\Models\RouteStop;
use App\Models\Sale;
use App\Models\Schedule;
use App\Models\Seat;
use App\Models\SeatClass;
use App\Models\SeatReservation;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\Trip;
use App\Models\User;
use App\Support\FixedTicketPrice;
use Carbon\Carbon;
use Filament\Support\Exceptions\Halt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Venta con clases de asiento: cada boleto cobra el precio de la clase de
 * su asiento (o la elegida para un tramo sin fecha), registra la clase, y
 * la emisión compara los precios que usa la venta.
 */
class TicketSeatClassSaleTest extends TestCase
{
    use ConfiguresFixedPrice;
    use RefreshDatabase;

    private Location $oran;

    private Location $salta;

    private Bus $bus;

    private Trip $outboundTrip;

    private Trip $returnTrip;

    private SeatClass $alta;

    private SeatClass $baja;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::flushCache();
        $this->travelTo(Carbon::parse('2026-10-01 07:00:00'));

        PaymentMethod::create(['code' => 'efectivo', 'label' => 'Efectivo', 'is_active' => true]);
        Cache::forget('payment_methods.options');
        Cache::forget('payment_methods.all');

        $seller = User::factory()->vendedor()->create();
        $seller->givePermissionTo('tickets.vender_sin_fecha');
        $this->actingAs($seller);

        Clients::create(['dni' => '12345678', 'nombre' => 'Juan', 'apellido' => 'Pérez', 'can_buy' => true]);

        $this->oran = Location::create(['name' => 'Orán C', 'is_active' => true]);
        $this->salta = Location::create(['name' => 'Salta C', 'is_active' => true]);

        $this->alta = SeatClass::factory()->create(['name' => 'Planta alta']);
        $this->baja = SeatClass::factory()->create(['name' => 'Planta baja']);

        $this->bus = Bus::create(['name' => 'Linea C', 'plate' => 'CCC111', 'seat_count' => 5, 'floors' => 2]);
        $classes = [1 => $this->baja, 2 => $this->baja, 3 => $this->alta, 4 => $this->alta, 5 => null];
        foreach ($classes as $number => $class) {
            Seat::create(['bus_id' => $this->bus->id, 'seat_number' => (string) $number, 'is_active' => true, 'floor' => '1', 'seat_class_id' => $class?->id]);
        }

        $this->configurePrices();

        $this->outboundTrip = $this->makeTrip($this->oran, $this->salta, '08:00', '2026-10-01');
        $this->returnTrip = $this->makeTrip($this->salta, $this->oran, '17:00', '2026-10-02');
    }

    protected function tearDown(): void
    {
        Setting::flushCache();

        parent::tearDown();
    }

    /** Boleto 16000, seguro 6000, "Planta alta" 14000 y "Planta baja" 18000. */
    private function configurePrices(bool $active = true, ?int $baja = 18000, int $insurance = 6000): void
    {
        Setting::set(Setting::PRECIO_FIJO_ACTIVO, $active ? '1' : '0');
        $this->setFixedPricePeriods([[
            'desde' => '2026-09-01',
            'boleto' => 16000,
            'seguro' => $insurance,
            'clases' => array_filter([$this->alta->id => 14000, $this->baja->id => $baja]),
        ]]);
    }

    // ====================== Precio y clase registrada ======================

    public function test_solo_ida_en_planta_baja(): void
    {
        $this->emit($this->oneWayPayload(seat: '1'));

        $ticket = Ticket::sole();
        $this->assertEquals(18000, $ticket->price);
        $this->assertSame($this->baja->id, $ticket->seat_class_id);
        $this->assertSame('Planta baja', $ticket->seat_class_name);
        $this->assertSame(18000, $ticket->seat_class_price);
        $this->assertSame(Ticket::PRICE_MODE_FIXED, $ticket->price_mode);
        $this->assertSame(6000, $ticket->child_insurance);
    }

    public function test_ida_y_vuelta_en_clases_distintas_con_menor(): void
    {
        $this->emit($this->roundTripPayload(seat: '3', returnSeat: '1', withChild: true));

        $ida = Ticket::where('is_return_leg', false)->sole();
        $vuelta = Ticket::where('is_return_leg', true)->sole();

        $this->assertEquals(20000, $ida->price);
        $this->assertSame('Planta alta', $ida->seat_class_name);
        $this->assertSame(14000, $ida->seat_class_price);
        $this->assertEquals(24000, $vuelta->price);
        $this->assertSame('Planta baja', $vuelta->seat_class_name);
        $this->assertSame(18000, $vuelta->seat_class_price);
        $this->assertEquals(44000, Sale::sole()->total_amount);
    }

    public function test_ida_y_vuelta_en_la_misma_clase_vale_lo_mismo_que_repartir(): void
    {
        $this->emit($this->roundTripPayload(seat: '3', returnSeat: '4'));

        $this->assertEquals([14000, 14000], Ticket::orderBy('is_return_leg')->pluck('price')->map(fn ($p): float => (float) $p)->all());
        $this->assertEquals(28000, Sale::sole()->total_amount);
    }

    public function test_un_asiento_sin_clase_en_un_colectivo_con_clases_registra_normal(): void
    {
        $this->emit($this->oneWayPayload(seat: '5'));

        $ticket = Ticket::sole();
        $this->assertEquals(16000, $ticket->price);
        $this->assertNull($ticket->seat_class_id);
        $this->assertSame('Normal', $ticket->seat_class_name);
        $this->assertSame(16000, $ticket->seat_class_price);
    }

    public function test_en_un_colectivo_sin_clases_no_registra_clase(): void
    {
        Seat::query()->update(['seat_class_id' => null]);

        $this->emit($this->oneWayPayload(seat: '1'));

        $ticket = Ticket::sole();
        $this->assertEquals(16000, $ticket->price);
        $this->assertNull($ticket->seat_class_id);
        $this->assertNull($ticket->seat_class_name);
        $this->assertNull($ticket->seat_class_price);
    }

    public function test_con_precio_a_mano_registra_solo_el_nombre_y_reparte_como_antes(): void
    {
        $this->configurePrices(active: false);

        $payload = $this->roundTripPayload(seat: '3', returnSeat: '1');
        $payload['passengers'][0]['price'] = 15001;
        $this->emit($payload);

        $ida = Ticket::where('is_return_leg', false)->sole();
        $vuelta = Ticket::where('is_return_leg', true)->sole();

        $this->assertEquals(7501, $ida->price);
        $this->assertEquals(7500, $vuelta->price);
        $this->assertSame('Planta alta', $ida->seat_class_name);
        $this->assertNull($ida->seat_class_price);
        $this->assertSame('Planta baja', $vuelta->seat_class_name);
        $this->assertNull($vuelta->seat_class_price);
        $this->assertSame(Ticket::PRICE_MODE_MANUAL, $ida->price_mode);
    }

    // ====================== Fotografía de la venta ======================

    public function test_si_cambio_el_precio_de_una_clase_usada_se_rechaza(): void
    {
        $payload = $this->oneWayPayload(seat: '1');
        $this->configurePrices(baja: 19000);

        $this->assertEmissionRejected($payload);
    }

    public function test_si_cambio_el_precio_de_una_clase_que_no_usa_se_emite(): void
    {
        $payload = $this->oneWayPayload(seat: '3');
        $this->configurePrices(baja: 19000);

        $this->emit($payload);

        $this->assertEquals(14000, Ticket::sole()->price);
    }

    public function test_si_cambio_el_seguro_se_rechaza_aunque_nadie_viaje_con_menor(): void
    {
        $payload = $this->oneWayPayload(seat: '3');
        $this->configurePrices(insurance: 7000);

        $this->assertEmissionRejected($payload);
    }

    public function test_una_venta_abierta_antes_de_las_clases_se_emite(): void
    {
        Seat::query()->update(['seat_class_id' => null]);
        $this->configureFixedPrice(true, 5000, 800, '2026-09-01');

        $this->emit($this->oneWayPayload(seat: '1', snapshot: '1|5000|800'));

        $this->assertEquals(5000, Ticket::sole()->price);
    }

    // ====================== Clase sin precio ======================

    public function test_una_clase_sin_precio_rechaza_la_emision(): void
    {
        $cama = SeatClass::factory()->create(['name' => 'Cama']);
        $this->seat('2')->update(['seat_class_id' => $cama->id]);

        $this->assertEmissionRejected(
            $this->oneWayPayload(seat: '2'),
            'Falta el precio de Cama. Pedile a un administrador que lo cargue.',
        );
    }

    public function test_con_precio_a_mano_una_clase_sin_precio_se_vende(): void
    {
        $cama = SeatClass::factory()->create(['name' => 'Cama']);
        $this->seat('2')->update(['seat_class_id' => $cama->id]);
        $this->configurePrices(active: false);

        $payload = $this->oneWayPayload(seat: '2');
        $payload['passengers'][0]['price'] = 9000;
        $this->emit($payload);

        $this->assertEquals(9000, Ticket::sole()->price);
        $this->assertSame('Cama', Ticket::sole()->seat_class_name);
    }

    // ====================== Tramos sin fecha ======================

    public function test_vuelta_sin_fecha_en_otra_clase(): void
    {
        $payload = $this->roundTripPayload(seat: '3', returnSeat: null, overrides: [
            'sell_without_date_vuelta' => true,
            'return_trip_id' => null,
            'return_seat_ids' => [],
        ]);
        $payload['passengers'][0]['return_seat_class'] = (string) $this->baja->id;

        $this->emit($payload);

        $ida = Ticket::where('is_return_leg', false)->sole();
        $vuelta = Ticket::where('is_return_leg', true)->sole();
        $this->assertEquals(14000, $ida->price);
        $this->assertEquals(18000, $vuelta->price);
        $this->assertNull($vuelta->trip_id);
        $this->assertSame('Planta baja', $vuelta->seat_class_name);
        $this->assertSame($this->baja->id, $vuelta->seat_class_id);
    }

    public function test_ambos_tramos_sin_fecha_en_normal(): void
    {
        $payload = $this->roundTripPayload(seat: null, returnSeat: null, withChild: true, overrides: [
            'sell_without_date_ida' => true,
            'sell_without_date_vuelta' => true,
            'trip_id' => null,
            'seat_ids' => [],
            'return_trip_id' => null,
            'return_seat_ids' => [],
        ]);
        $payload['passengers'][0]['outbound_seat_class'] = 'normal';
        $payload['passengers'][0]['return_seat_class'] = 'normal';

        $this->emit($payload);

        $this->assertEquals([22000, 22000], Ticket::orderBy('is_return_leg')->pluck('price')->map(fn ($p): float => (float) $p)->all());
        $this->assertSame(['Normal', 'Normal'], Ticket::orderBy('is_return_leg')->pluck('seat_class_name')->all());
    }

    public function test_una_clase_que_el_colectivo_no_tiene_se_rechaza(): void
    {
        $cama = SeatClass::factory()->create(['name' => 'Cama']);
        $payload = $this->roundTripPayload(seat: '3', returnSeat: null, overrides: [
            'sell_without_date_vuelta' => true,
            'return_trip_id' => null,
            'return_seat_ids' => [],
        ]);
        $payload['passengers'][0]['return_seat_class'] = (string) $cama->id;

        $this->assertEmissionRejected($payload, 'La clase elegida no existe en este colectivo.');
    }

    public function test_sin_elegir_la_clase_del_tramo_sin_fecha_se_rechaza(): void
    {
        $payload = $this->roundTripPayload(seat: '3', returnSeat: null, overrides: [
            'sell_without_date_vuelta' => true,
            'return_trip_id' => null,
            'return_seat_ids' => [],
        ]);

        $this->assertEmissionRejected($payload, 'La clase elegida no existe en este colectivo.');
    }

    public function test_en_un_colectivo_sin_clases_el_tramo_sin_fecha_no_registra_clase(): void
    {
        Seat::query()->update(['seat_class_id' => null]);
        $payload = $this->roundTripPayload(seat: '3', returnSeat: null, overrides: [
            'sell_without_date_vuelta' => true,
            'return_trip_id' => null,
            'return_seat_ids' => [],
        ]);

        $this->emit($payload);

        $vuelta = Ticket::where('is_return_leg', true)->sole();
        $this->assertEquals(16000, $vuelta->price);
        $this->assertNull($vuelta->seat_class_name);
    }

    // ====================== Paso Pasajeros ======================

    public function test_pasajeros_muestra_la_clase_y_el_precio_en_solo_ida(): void
    {
        $this->saleForm(seat: '1')
            ->assertSee('Planta baja · $18.000,00');
    }

    public function test_un_asiento_normal_muestra_solo_el_precio(): void
    {
        $this->saleForm(seat: '5')
            ->assertSee('$16.000,00')
            ->assertDontSee('Normal · $');
    }

    public function test_el_desglose_nombra_la_clase_de_cada_tramo(): void
    {
        $this->saleForm(seat: '3', returnSeat: '1')
            ->assertSee('$32.000,00')
            ->assertSee('Ida Planta alta $14.000 · Vuelta Planta baja $18.000');
    }

    public function test_el_precio_se_recalcula_al_cambiar_el_asiento(): void
    {
        $component = $this->saleForm(seat: '3')
            ->assertSee('Planta alta · $14.000,00');

        SeatReservation::create(['trip_id' => $this->outboundTrip->id, 'seat_id' => $this->seat('1')->id, 'user_session_id' => session()->getId(), 'expires_at' => now()->addMinutes(5)]);

        $component
            ->set('data.seat_ids', [$this->seat('1')->id])
            ->assertSee('Planta baja · $18.000,00')
            ->assertDontSee('Planta alta · $14.000,00');
    }

    public function test_la_vuelta_sin_fecha_pide_la_clase_del_colectivo(): void
    {
        $state = $this->formState(seat: '3', returnSeat: null);
        $state['sell_without_date_vuelta'] = true;
        $state['return_trip_id'] = null;

        $this->saleForm(state: $state)
            ->assertFormFieldVisible('passengers.0.return_seat_class')
            ->assertFormFieldHidden('passengers.0.outbound_seat_class')
            ->assertSee('Clase de la vuelta')
            ->fillForm(['passengers' => [array_merge($state['passengers'][0], ['return_seat_class' => (string) $this->baja->id])]])
            ->assertSee('Ida Planta alta $14.000 · Vuelta Planta baja $18.000');
    }

    public function test_en_un_colectivo_sin_clases_no_se_pide_la_clase(): void
    {
        Seat::query()->update(['seat_class_id' => null]);
        $state = $this->formState(seat: '3', returnSeat: null);
        $state['sell_without_date_vuelta'] = true;
        $state['return_trip_id'] = null;

        $this->saleForm(state: $state)
            ->assertFormFieldHidden('passengers.0.return_seat_class')
            ->assertDontSee('Clase de la vuelta');
    }

    // ====================== Helpers ======================

    /**
     * Formulario de venta cargado hasta el paso Pasajeros. Los asientos se
     * fijan después de los viajes: elegir un viaje limpia los asientos.
     *
     * @param  array<string, mixed>|null  $state
     */
    private function saleForm(string $seat = '1', ?string $returnSeat = 'none', ?array $state = null): \Livewire\Features\SupportTesting\Testable
    {
        $state ??= $this->formState($seat, $returnSeat);

        // El selector suelta los asientos que la sesión no tiene reservados.
        foreach ([[$state['trip_id'], $state['seat_ids']], [$state['return_trip_id'], $state['return_seat_ids']]] as [$tripId, $seatIds]) {
            foreach ($seatIds as $seatId) {
                SeatReservation::create(['trip_id' => $tripId, 'seat_id' => $seatId, 'user_session_id' => session()->getId(), 'expires_at' => now()->addMinutes(5)]);
            }
        }

        return Livewire::test(CreateTicket::class)
            ->fillForm($state)
            ->set('data.seat_ids', $state['seat_ids'])
            ->set('data.return_seat_ids', $state['return_seat_ids']);
    }

    /**
     * Estado del formulario de venta, con el pasajero en el paso Pasajeros.
     *
     * @return array<string, mixed>
     */
    private function formState(string $seat, ?string $returnSeat = 'none'): array
    {
        $isRoundTrip = $returnSeat !== 'none';

        return [
            'bus_id' => $this->bus->id,
            'origin_location_id' => $this->oran->id,
            'destination_location_id' => $this->salta->id,
            'trip_id' => $this->outboundTrip->id,
            'trip_search_status' => 'available',
            'seat_ids' => [$this->seat($seat)->id],
            'is_round_trip' => $isRoundTrip,
            'return_trip_id' => $isRoundTrip ? $this->returnTrip->id : null,
            'return_trip_search_status' => $isRoundTrip ? 'available' : null,
            'return_seat_ids' => $isRoundTrip && $returnSeat !== null ? [$this->seat($returnSeat)->id] : [],
            'passengers' => [[
                'passenger_number' => 1,
                'dni' => '12345678',
                'first_name' => 'Juan',
                'last_name' => 'Pérez',
                'travels_with_child' => false,
            ]],
        ];
    }

    private function assertEmissionRejected(array $payload, string $message = 'Cambió la configuración de precios. Revisá los precios de la venta y volvé a emitir.'): void
    {
        try {
            $this->emit($payload);
            $this->fail('La venta debió rechazarse.');
        } catch (Halt) {
            // OK: se frena antes de crear nada.
        }

        $this->assertSame(0, Sale::count());
        $this->assertSame(0, Ticket::count());

        $bodies = collect(session('filament.notifications', []))->pluck('body')->implode(' ');
        $this->assertStringContainsString($message, $bodies);
    }

    private function emit(array $data): Ticket
    {
        $method = new \ReflectionMethod(CreateTicket::class, 'handleRecordCreation');

        return $method->invoke(app(CreateTicket::class), $data);
    }

    private function seat(string $number): Seat
    {
        return Seat::where('bus_id', $this->bus->id)->where('seat_number', $number)->firstOrFail();
    }

    private function makeTrip(Location $from, Location $to, string $time, string $date): Trip
    {
        $route = Route::create(['name' => "{$from->name} - {$to->name}", 'bus_id' => $this->bus->id, 'is_active' => true]);
        RouteStop::create(['route_id' => $route->id, 'location_id' => $from->id, 'stop_order' => 1]);
        RouteStop::create(['route_id' => $route->id, 'location_id' => $to->id, 'stop_order' => 2]);

        $schedule = Schedule::create([
            'route_id' => $route->id,
            'name' => "Horario {$time}",
            'departure_time' => $time,
            'arrival_time' => '23:00',
            'is_active' => true,
        ]);

        return Trip::findOrCreateForBooking($schedule->id, $date, $from->id, $to->id)['trip'];
    }

    /**
     * @return array<string, mixed>
     */
    private function passenger(bool $withChild): array
    {
        return array_merge([
            'first_name' => 'Juan',
            'last_name' => 'Pérez',
            'dni' => '12345678',
            'phone_number' => '3881234567',
            'email' => null,
            'travels_with_child' => $withChild,
            'travels_with_pets' => false,
            'payment_method' => 'efectivo',
        ], $withChild ? ['child_data' => ['first_name' => 'Tomi', 'last_name' => 'Pérez', 'dni' => '55555555']] : []);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function roundTripPayload(?string $seat, ?string $returnSeat, bool $withChild = false, array $overrides = [], ?string $snapshot = null): array
    {
        return array_merge([
            'bus_id' => $this->bus->id,
            'sell_without_date_ida' => false,
            'sell_without_date_vuelta' => false,
            'passengers_count' => '1',
            'passengers' => [$this->passenger($withChild)],
            'origin_location_id' => $this->oran->id,
            'destination_location_id' => $this->salta->id,
            'is_round_trip' => true,
            'trip_id' => $this->outboundTrip->id,
            'seat_ids' => $seat === null ? [] : [$this->seat($seat)->id],
            'return_trip_id' => $this->returnTrip->id,
            'return_seat_ids' => $returnSeat === null ? [] : [$this->seat($returnSeat)->id],
            'fixed_price_snapshot' => $snapshot ?? FixedTicketPrice::snapshot(),
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    private function oneWayPayload(string $seat, bool $withChild = false, ?string $snapshot = null): array
    {
        return $this->roundTripPayload($seat, null, $withChild, [
            'is_round_trip' => false,
            'return_trip_id' => null,
            'return_seat_ids' => [],
        ], $snapshot);
    }
}
