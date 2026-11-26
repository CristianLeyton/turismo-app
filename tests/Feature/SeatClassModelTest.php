<?php

namespace Tests\Feature;

use App\Models\Bus;
use App\Models\Seat;
use App\Models\SeatClass;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeatClassModelTest extends TestCase
{
    use CreatesSalesRecords;
    use RefreshDatabase;

    public function test_una_clase_tiene_asientos(): void
    {
        $bus = Bus::create(['name' => 'Linea Test', 'plate' => 'CLS001', 'seat_count' => 2, 'floors' => 2]);
        $class = SeatClass::factory()->create(['name' => 'Planta baja']);

        $seat = Seat::create(['bus_id' => $bus->id, 'seat_number' => 1, 'floor' => '1', 'row' => 0, 'column' => 0, 'seat_class_id' => $class->id]);
        Seat::create(['bus_id' => $bus->id, 'seat_number' => 2, 'floor' => '2', 'row' => 0, 'column' => 0]);

        $this->assertSame([$seat->id], $class->seats()->pluck('id')->all());
        $this->assertTrue($seat->seatClass->is($class));
    }

    public function test_asientos_y_boletos_sin_clase_quedan_en_null_y_sin_cambiar_precios(): void
    {
        $sale = $this->createSaleFor(User::factory()->create(), '2026-11-20 10:00:00', [16000, 8000.5]);
        $bus = Bus::create(['name' => 'Linea Otra', 'plate' => 'CLS002', 'seat_count' => 1, 'floors' => 1]);
        $seat = Seat::create(['bus_id' => $bus->id, 'seat_number' => 1, 'floor' => '1', 'row' => 0, 'column' => 0]);

        $this->assertNull($seat->fresh()->seat_class_id);
        $this->assertNull($seat->fresh()->seatClass);

        foreach ($sale->tickets()->get() as $ticket) {
            $this->assertNull($ticket->seat_class_id);
            $this->assertNull($ticket->seat_class_name);
            $this->assertNull($ticket->seat_class_price);
            $this->assertFalse($ticket->hasRegisteredSeatClass());
        }

        $this->assertEqualsCanonicalizing([16000.0, 8000.5], $sale->tickets()->pluck('price')->map(fn ($price): float => (float) $price)->all());
        $this->assertSame(24000.5, (float) $sale->fresh()->total_amount);
    }

    public function test_borrar_la_clase_deja_el_nombre_y_el_precio_registrados_del_boleto(): void
    {
        $sale = $this->createSaleFor(User::factory()->create(), '2026-11-20 10:00:00', [18000]);
        $class = SeatClass::factory()->create(['name' => 'Cama']);
        $ticket = $sale->tickets()->first();
        $ticket->update(['seat_class_id' => $class->id, 'seat_class_name' => 'Cama', 'seat_class_price' => 18000]);

        $class->delete();

        $ticket = Ticket::find($ticket->id);
        $this->assertNull($ticket->seat_class_id);
        $this->assertSame('Cama', $ticket->seat_class_name);
        $this->assertSame(18000, $ticket->seat_class_price);
        $this->assertTrue($ticket->hasRegisteredSeatClass());
    }
}
