<?php

namespace Tests\Feature;

use App\Filament\Resources\Tickets\Pages\ListTickets;
use App\Filament\Resources\Tickets\Pages\ViewTicket;
use App\Models\Bus;
use App\Models\Location;
use App\Models\Passenger;
use App\Models\Route;
use App\Models\RouteStop;
use App\Models\Sale;
use App\Models\Schedule;
use App\Models\Seat;
use App\Models\SeatClass;
use App\Models\Ticket;
use App\Models\Trip;
use App\Models\User;
use App\Services\TripExcelService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * La clase registrada del boleto se ve al lado del asiento en las vistas
 * internas ("14 · Planta baja"), nunca "Normal" ni en los boletos sin
 * clase, y no en el PDF del boleto.
 */
class SeatClassInternalViewsTest extends TestCase
{
    use RefreshDatabase;

    private Trip $trip;

    private Bus $bus;

    private Location $oran;

    private Location $salta;

    private Ticket $baja;

    private Ticket $normal;

    private Ticket $legacy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->oran = Location::create(['name' => 'Orán V', 'is_active' => true]);
        $this->salta = Location::create(['name' => 'Salta V', 'is_active' => true]);
        $this->bus = Bus::create(['name' => 'Coche V', 'plate' => 'VVV111', 'seat_count' => 20, 'floors' => 2]);

        $route = Route::create(['name' => 'Orán - Salta V', 'bus_id' => $this->bus->id, 'is_active' => true]);
        RouteStop::create(['route_id' => $route->id, 'location_id' => $this->oran->id, 'stop_order' => 1]);
        RouteStop::create(['route_id' => $route->id, 'location_id' => $this->salta->id, 'stop_order' => 2]);
        $schedule = Schedule::create(['route_id' => $route->id, 'name' => 'Mañana V', 'departure_time' => '08:00', 'arrival_time' => '12:00', 'is_active' => true]);
        $this->trip = Trip::create(['route_id' => $route->id, 'schedule_id' => $schedule->id, 'bus_id' => $this->bus->id, 'trip_date' => '2030-10-01']);

        $plantaBaja = SeatClass::factory()->create(['name' => 'Planta baja']);
        $this->baja = $this->ticket('14', 'Ana', ['seat_class_id' => $plantaBaja->id, 'seat_class_name' => 'Planta baja', 'seat_class_price' => 18000]);
        $this->normal = $this->ticket('3', 'Beto', ['seat_class_name' => 'Normal', 'seat_class_price' => 16000]);
        $this->legacy = $this->ticket('5', 'Ceci', []);

        $this->actingAs(User::factory()->superAdmin()->create());
    }

    public function test_ver_boleto_muestra_la_clase_al_lado_del_asiento(): void
    {
        $html = Livewire::test(ViewTicket::class, ['record' => $this->baja->id])->html();

        // Livewire intercala comentarios de bloque entre el número y la clase.
        $html = (string) preg_replace('/<!--.*?-->/s', '', $html);

        $this->assertStringContainsString('14<span class="text-lg font-semibold"> · Planta baja</span>', $html);
    }

    public function test_ver_boleto_no_muestra_normal_ni_clase_en_un_boleto_anterior(): void
    {
        $this->assertStringNotContainsString(' · Normal', Livewire::test(ViewTicket::class, ['record' => $this->normal->id])->html());
        $this->assertStringNotContainsString('</span> · ', Livewire::test(ViewTicket::class, ['record' => $this->legacy->id])->html());
        $this->assertNull($this->legacy->seatClassLabel());
        $this->assertNull($this->normal->seatClassLabel());
    }

    public function test_el_listado_tiene_la_columna_clase_oculta_por_defecto(): void
    {
        Livewire::test(ListTickets::class)
            ->assertTableColumnExists('seat_class_name')
            ->assertTableColumnStateSet('seat_class_name', 'Planta baja', $this->baja)
            ->assertTableColumnStateNotSet('seat_class_name', 'Planta baja', $this->legacy);

        $column = Livewire::test(ListTickets::class)->instance()->getTable()->getColumn('seat_class_name');
        $this->assertTrue($column->isToggleable());
        $this->assertTrue($column->isToggledHiddenByDefault());
        $this->assertSame('Clase', $column->getLabel());
    }

    public function test_el_modal_del_viaje_muestra_la_clase_al_lado_del_asiento(): void
    {
        $html = view('filament.trips.trip-details', [
            'trip' => $this->trip,
            'passengers' => $this->trip->getPassengersWithDetails(),
        ])->render();

        $this->assertStringContainsString('Asiento 14 · Planta baja', $html);
        $this->assertMatchesRegularExpression('/Asiento 3<\/span>/', $html);
        $this->assertMatchesRegularExpression('/Asiento 5<\/span>/', $html);
        $this->assertStringNotContainsString('Normal', $html);
    }

    public function test_el_pdf_y_el_excel_del_viaje_muestran_la_clase(): void
    {
        $passengers = $this->trip->getPassengersWithDetails();
        $stops = $this->trip->route->stops()->with('location')->get();

        $pdf = view('pdf.trip-details', [
            'trip' => $this->trip,
            'passengers' => $passengers,
            'firstStop' => $stops->first(),
            'lastStop' => $stops->last(),
            'stops' => $stops,
            'stopsCount' => $stops->count(),
            'passengersCount' => $passengers->count(),
        ])->render();
        $excel = app(TripExcelService::class)->generateTripDetailsExcel($this->trip)->view()->render();

        foreach ([$pdf, $excel] as $html) {
            $this->assertStringContainsString('14 · Planta baja', $html);
            $this->assertStringNotContainsString('Normal', $html);
        }
    }

    public function test_el_pdf_del_boleto_no_muestra_la_clase(): void
    {
        // El PDF ya muestra el piso del asiento ("Planta baja"/"Planta alta"):
        // se usa una clase con otro nombre para ver que la clase no aparece.
        $this->baja->update(['seat_class_name' => 'Semicama']);
        $ticket = $this->baja->fresh();
        $html = view('tickets.pdf.passenger-tickets', [
            'sale' => $ticket->sale,
            'tickets' => collect([$ticket]),
            'passenger' => $ticket->passenger,
            'hasChild' => false,
        ])->render();

        $this->assertStringNotContainsString('Semicama', $html);
    }

    /**
     * @param  array<string, mixed>  $class
     */
    private function ticket(string $seatNumber, string $name, array $class): Ticket
    {
        $seat = Seat::create(['bus_id' => $this->bus->id, 'seat_number' => $seatNumber, 'is_active' => true, 'floor' => '1']);
        $sale = Sale::create(['user_id' => User::factory()->vendedor()->create()->id, 'sale_date' => now(), 'total_amount' => 18000]);

        return Ticket::create([
            'sale_id' => $sale->id,
            'trip_id' => $this->trip->id,
            'seat_id' => $seat->id,
            'bus_id' => $this->bus->id,
            'passenger_id' => Passenger::create(['first_name' => $name, 'last_name' => 'Vista', 'dni' => (string) random_int(30000000, 39999999), 'passenger_type' => 'adult'])->id,
            'is_round_trip' => false,
            'is_return_leg' => false,
            'origin_location_id' => $this->oran->id,
            'destination_location_id' => $this->salta->id,
            'price' => 18000,
            'price_mode' => $class === [] ? null : Ticket::PRICE_MODE_FIXED,
        ] + $class);
    }
}
