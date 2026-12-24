<?php

namespace Tests\Feature;

use App\Models\Bus;
use App\Models\Location;
use App\Models\Passenger;
use App\Models\Route;
use App\Models\RouteStop;
use App\Models\Sale;
use App\Models\Schedule;
use App\Models\Seat;
use App\Models\Ticket;
use App\Models\Trip;
use App\Models\User;

/**
 * Recorridos para los tests de horas especiales, con las horas habituales de
 * los dos servicios que cambian el 31/12/2026.
 */
trait CreatesSpecialTimesRoutes
{
    /**
     * @param  array<string, int>  $stops  Nombre de parada => minutos desde la salida.
     */
    protected function createSchedule(string $name, string $departure, string $arrival, array $stops): Schedule
    {
        $bus = Bus::create(['name' => "Coche {$name}", 'plate' => fake()->unique()->bothify('??####'), 'seat_count' => 4, 'floors' => 1]);

        foreach (range(1, 4) as $number) {
            Seat::create(['bus_id' => $bus->id, 'seat_number' => (string) $number, 'is_active' => true, 'floor' => '1']);
        }

        $route = Route::create(['name' => $name, 'bus_id' => $bus->id, 'is_active' => true]);
        $order = 0;

        foreach ($stops as $stop => $offset) {
            RouteStop::create([
                'route_id' => $route->id,
                'location_id' => $this->location($stop)->id,
                'stop_order' => ++$order,
                'departure_offset_minutes' => $offset,
            ]);
        }

        return Schedule::create([
            'route_id' => $route->id,
            'departure_time' => $departure,
            'arrival_time' => $arrival,
            'is_active' => true,
        ]);
    }

    protected function saltaTartagal(): Schedule
    {
        return $this->createSchedule('Salta - Tartagal', '16:30', '23:00', [
            'Salta' => 0, 'Gral. Güemes' => 50, 'Pichanal' => 280, 'Embarcación' => 310, 'Tartagal' => 420,
        ]);
    }

    protected function saltaOran(): Schedule
    {
        return $this->createSchedule('Salta - Oran', '18:00', '22:30', [
            'Salta' => 0, 'Gral. Güemes' => 60, 'Pichanal' => 255, 'Orán' => 300,
        ]);
    }

    protected function location(string $name): Location
    {
        return Location::firstOrCreate(['name' => $name], ['is_active' => true]);
    }

    protected function createTrip(Schedule $schedule, string $date): Trip
    {
        return Trip::firstOrCreate(['schedule_id' => $schedule->id, 'trip_date' => $date.' 00:00:00'], [
            'route_id' => $schedule->route_id,
            'bus_id' => $schedule->route->bus_id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createTicket(Trip $trip, string $origin, string $destination, array $attributes = []): Ticket
    {
        $sale = isset($attributes['sale_id']) ? null : Sale::create([
            'user_id' => User::factory()->vendedor()->create()->id,
            'sale_date' => now(),
            'total_amount' => 15000,
        ]);

        $passenger = isset($attributes['passenger_id']) ? null : Passenger::create([
            'first_name' => 'Ana',
            'last_name' => 'Gómez',
            'dni' => (string) fake()->unique()->numberBetween(10000000, 40000000),
            'phone_number' => '3875550001',
            'passenger_type' => 'adult',
        ]);

        return Ticket::create([
            'sale_id' => $sale?->id,
            'trip_id' => $trip->id,
            'seat_id' => Seat::where('bus_id', $trip->bus_id)->first()->id,
            'passenger_id' => $passenger?->id,
            'is_round_trip' => false,
            'is_return_leg' => false,
            'origin_location_id' => $this->location($origin)->id,
            'destination_location_id' => $this->location($destination)->id,
            'price' => 15000,
            ...$attributes,
        ]);
    }
}
