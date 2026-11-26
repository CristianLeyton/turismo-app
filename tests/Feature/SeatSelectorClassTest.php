<?php

namespace Tests\Feature;

use App\Models\Bus;
use App\Models\Location;
use App\Models\Route;
use App\Models\RouteStop;
use App\Models\Schedule;
use App\Models\Seat;
use App\Models\SeatClass;
use App\Models\Setting;
use App\Models\Trip;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Selector de asientos con clases: franja de color, tooltip con la clase y
 * el precio, leyenda, asientos sin precio bloqueados y la restricción de
 * clase al reprogramar. Un colectivo sin clases se ve como siempre.
 */
class SeatSelectorClassTest extends TestCase
{
    use ConfiguresFixedPrice;
    use CreatesSalesRecords;
    use RefreshDatabase;

    private Bus $bus;

    private Trip $trip;

    private SeatClass $alta;

    private SeatClass $baja;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::flushCache();
        $this->travelTo(Carbon::parse('2026-10-01 07:00:00'));
        $this->actingAs(User::factory()->vendedor()->create());

        $this->alta = SeatClass::factory()->create(['name' => 'Planta alta', 'color' => '#0ea5e9']);
        $this->baja = SeatClass::factory()->create(['name' => 'Planta baja', 'color' => '#f97316']);

        $this->bus = Bus::create(['name' => 'Selector', 'plate' => 'SEL111', 'seat_count' => 4, 'floors' => 2]);
        $classes = [13 => $this->alta, 14 => $this->baja, 15 => $this->baja];
        foreach ($classes as $number => $class) {
            Seat::create(['bus_id' => $this->bus->id, 'seat_number' => (string) $number, 'is_active' => true, 'floor' => '1', 'row' => 1, 'column' => $number - 13, 'seat_class_id' => $class?->id]);
        }

        Setting::set(Setting::PRECIO_FIJO_ACTIVO, '1');
        $this->setFixedPricePeriods([[
            'desde' => '2026-09-01', 'boleto' => 16000, 'seguro' => 6000,
            'clases' => [$this->alta->id => 14000, $this->baja->id => 18000],
        ]]);

        $this->trip = $this->makeTrip();
    }

    protected function tearDown(): void
    {
        Setting::flushCache();

        parent::tearDown();
    }

    public function test_muestra_la_leyenda_y_el_color_de_cada_clase(): void
    {
        $html = $this->render();

        $this->assertStringContainsString('Planta alta $14.000', $html);
        $this->assertStringContainsString('Planta baja $18.000', $html);
        $this->assertStringContainsString('box-shadow: inset 0 -5px 0 #f97316', $html);
        $this->assertStringContainsString('box-shadow: inset 0 -5px 0 #0ea5e9', $html);
    }

    public function test_el_tooltip_muestra_la_clase_y_el_precio(): void
    {
        $this->assertStringContainsString('title="Asiento 14 · Planta baja · $18.000"', $this->render());
    }

    public function test_con_precio_fijo_apagado_muestra_las_clases_sin_precio(): void
    {
        Setting::set(Setting::PRECIO_FIJO_ACTIVO, '0');

        $html = $this->render();

        $this->assertStringContainsString('title="Asiento 14 · Planta baja"', $html);
        $this->assertStringNotContainsString('$18.000', $html);
        $this->assertMatchesRegularExpression('/Planta alta\s*<\/span>/', $html);
    }

    public function test_un_colectivo_sin_clases_se_ve_como_antes(): void
    {
        Seat::query()->update(['seat_class_id' => null]);

        $html = $this->render();

        $this->assertStringContainsString('title="Asiento 14"', $html);
        $this->assertStringNotContainsString('box-shadow: inset', $html);
        $this->assertStringNotContainsString('Planta alta', $html);
        $this->assertStringNotContainsString('Normal', $html);
    }

    public function test_un_asiento_ocupado_conserva_el_color_de_ocupado_y_la_marca_de_clase(): void
    {
        $ticket = $this->createSaleFor(User::factory()->create(), '2026-10-01 07:00:00')->tickets()->first();
        $ticket->update(['trip_id' => $this->trip->id, 'seat_id' => $this->seat('14')->id]);

        $html = $this->render();

        $this->assertMatchesRegularExpression('/title="Asiento ocupado"\s*style="box-shadow: inset 0 -5px 0 #f97316"/', $html);
    }

    public function test_los_asientos_de_una_clase_sin_precio_no_se_pueden_elegir(): void
    {
        $cama = SeatClass::factory()->create(['name' => 'Cama', 'color' => '#22c55e']);
        $this->seat('15')->update(['seat_class_id' => $cama->id]);

        $html = $this->render();

        $this->assertStringContainsString('title="Sin precio para Cama"', $html);
        $this->assertStringContainsString('title="Asiento 14 · Planta baja · $18.000"', $html);
    }

    public function test_al_reprogramar_los_asientos_de_otra_clase_no_se_pueden_elegir(): void
    {
        $html = $this->render(['seat_class_restriction' => (string) $this->baja->id, 'seat_class_restriction_name' => 'Planta baja', 'class_sale_pricing' => false]);

        $this->assertStringContainsString('title="Otra clase"', $html);
        $this->assertStringContainsString('title="Asiento 14 · Planta baja"', $html);
        $this->assertStringNotContainsString('No quedan asientos', $html);
    }

    public function test_avisa_cuando_no_quedan_asientos_de_la_clase(): void
    {
        $html = $this->render([
            'seat_class_restriction' => 'normal',
            'seat_class_restriction_name' => 'Normal',
            'seat_class_restriction_hint' => 'Elegí otro horario o comunicate con boletería.',
        ]);

        $this->assertStringContainsString('No quedan asientos de Normal en este viaje. Elegí otro horario o comunicate con boletería.', $html);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function render(array $data = []): string
    {
        return view('tickets.seat-selector', array_merge([
            'trip' => $this->trip,
            'trip_id' => $this->trip->id,
            'passengers_count' => 1,
            'fieldId' => 'seat_ids',
            'enable_reservation' => false,
            'class_sale_pricing' => true,
            '__livewire' => new class
            {
                public function getId(): string
                {
                    return 'test';
                }
            },
        ], $data))->render();
    }

    private function seat(string $number): Seat
    {
        return Seat::where('bus_id', $this->bus->id)->where('seat_number', $number)->firstOrFail();
    }

    private function makeTrip(): Trip
    {
        $from = Location::create(['name' => 'Orán S', 'is_active' => true]);
        $to = Location::create(['name' => 'Salta S', 'is_active' => true]);
        $route = Route::create(['name' => 'Orán - Salta S', 'bus_id' => $this->bus->id, 'is_active' => true]);
        RouteStop::create(['route_id' => $route->id, 'location_id' => $from->id, 'stop_order' => 1]);
        RouteStop::create(['route_id' => $route->id, 'location_id' => $to->id, 'stop_order' => 2]);

        $schedule = Schedule::create([
            'route_id' => $route->id,
            'name' => 'Mañana',
            'departure_time' => '08:00',
            'arrival_time' => '12:00',
            'is_active' => true,
        ]);

        return Trip::findOrCreateForBooking($schedule->id, '2026-10-01', $from->id, $to->id)['trip'];
    }
}
