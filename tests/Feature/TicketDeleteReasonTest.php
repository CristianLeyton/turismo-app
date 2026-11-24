<?php

namespace Tests\Feature;

use App\Filament\Resources\TicketAudit\TicketAuditResource;
use App\Filament\Resources\Tickets\Pages\ViewTicket;
use App\Filament\Resources\Tickets\TicketResource;
use App\Models\Bus;
use App\Models\Location;
use App\Models\Passenger;
use App\Models\Route;
use App\Models\RouteStop;
use App\Models\Sale;
use App\Models\Schedule;
use App\Models\Seat;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\Trip;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Eliminación de boletos con MOTIVO obligatorio.
 *
 * El modal de `DeleteAction` (ViewTicket) exige un motivo, que se persiste en
 * `tickets.deletion_reason` antes del soft delete y se muestra en el detalle
 * de la auditoría de boletos (`ticket-audit-detail`) junto a la marca
 * "Eliminado".
 */
class TicketDeleteReasonTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'Admin',
            'email' => 'admin-delete-reason@test.local',
            'username' => 'admin-delete-reason',
            'password' => bcrypt('secreto123'),
            'is_admin' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Setting::flushCache();

        parent::tearDown();
    }

    /**
     * Escenario base: ruta Orán → Salta con un viaje y un pasaje vendido.
     * Usa firstOrCreate para poder invocarse varias veces en el mismo test.
     */
    private function createOneWayTicket(string $date = '2026-10-01'): Ticket
    {
        $oran = Location::firstOrCreate(['name' => 'Orán'], ['is_active' => true]);
        $salta = Location::firstOrCreate(['name' => 'Salta'], ['is_active' => true]);

        $bus = Bus::firstOrCreate(
            ['plate' => 'PPP111'],
            ['name' => 'Linea P', 'seat_count' => 4, 'floors' => 1],
        );
        foreach ([1, 2, 3, 4] as $n) {
            Seat::firstOrCreate(
                ['bus_id' => $bus->id, 'seat_number' => (string) $n],
                ['is_active' => true, 'floor' => '1'],
            );
        }

        $route = Route::firstOrCreate(
            ['name' => 'Orán - Salta P'],
            ['bus_id' => $bus->id, 'is_active' => true],
        );
        RouteStop::firstOrCreate(['route_id' => $route->id, 'location_id' => $oran->id, 'stop_order' => 1]);
        RouteStop::firstOrCreate(['route_id' => $route->id, 'location_id' => $salta->id, 'stop_order' => 2]);

        $schedule = Schedule::firstOrCreate(
            ['route_id' => $route->id, 'name' => 'Mañana P'],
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

    // ====================== Aviso del monto al eliminar ======================

    /** Usuario con el rol Administrador (reprograma y elimina, no vende sin fecha). */
    private function adminRoleUser(bool $withOpenDate): User
    {
        Permissions::syncToDatabase();

        if ($withOpenDate) {
            Role::findByName(Permissions::ROLE_ADMIN)->givePermissionTo('tickets.vender_sin_fecha');
        }

        return User::factory()->create()->assignRole(Permissions::ROLE_ADMIN);
    }

    /** Acción de eliminar montada (con su modal abierto) para el boleto. */
    private function mountedDelete(Ticket $ticket): \Filament\Actions\Action
    {
        $action = Livewire::test(ViewTicket::class, ['record' => $ticket->id])
            ->mountAction('delete')
            ->assertActionMounted('delete')
            ->instance()
            ->getMountedAction();

        $this->assertNotNull($action);

        return $action;
    }

    /** @return array<int, \Filament\Actions\Action> */
    private function deleteFooterActions(Ticket $ticket): array
    {
        // Filament las devuelve indexadas por nombre.
        return array_values($this->mountedDelete($ticket)->getExtraModalFooterActions());
    }

    public function test_el_modal_avisa_el_monto_el_vendedor_y_sugiere_la_fecha_abierta(): void
    {
        $this->actingAs($this->adminRoleUser(withOpenDate: true));
        $ticket = $this->createOneWayTicket();
        $ticket->update(['price' => 78000]);

        $this->assertSame(
            'Este boleto vale $78.000. Al eliminarlo se descuenta de las ventas de Admin.'
                .' Si el pasajero no viaja pero no se le devuelve el dinero, usá Reprogramar boleto > Dejar con fecha abierta.',
            $this->mountedDelete($ticket)->getModalDescription(),
        );

        $actions = $this->deleteFooterActions($ticket);

        $this->assertCount(1, $actions);
        $this->assertSame('Reprogramar boleto', $actions[0]->getLabel());
    }

    public function test_el_acceso_directo_lleva_a_reprogramar_sin_eliminar(): void
    {
        $this->actingAs($this->adminRoleUser(withOpenDate: true));
        $ticket = $this->createOneWayTicket();

        $action = $this->deleteFooterActions($ticket)[0];

        $this->assertSame(
            TicketResource::getUrl('reschedule', ['record' => $ticket]).'?ticket='.$ticket->id,
            $action->getUrl(),
        );
        $this->assertNotSoftDeleted($ticket);
    }

    public function test_sin_permiso_de_vender_sin_fecha_no_sugiere_la_fecha_abierta(): void
    {
        $this->actingAs($this->adminRoleUser(withOpenDate: false));
        $ticket = $this->createOneWayTicket();

        $this->assertSame(
            'Este boleto vale $100. Al eliminarlo se descuenta de las ventas de Admin.',
            $this->mountedDelete($ticket)->getModalDescription(),
        );
        $this->assertSame([], $this->deleteFooterActions($ticket));
    }

    public function test_eliminar_la_vuelta_descuenta_su_precio_y_restaurarla_lo_suma(): void
    {
        $this->actingAs($this->admin);
        $ida = $this->createOneWayTicket();
        $ida->update(['is_round_trip' => true, 'price' => 78000]);
        $vuelta = $ida->replicate(['share_token', 'active_seat_guard']);
        $vuelta->fill([
            'is_return_leg' => true,
            'price' => 78000,
            'trip_id' => null,
            'seat_id' => null,
            'origin_location_id' => $ida->destination_location_id,
            'destination_location_id' => $ida->origin_location_id,
        ])->save();

        $salesOf = fn (): float => (float) Livewire::test(\App\Livewire\SalesUserTickets::class, [
            'userId' => $this->admin->id,
            'from' => now()->subDay()->toDateString(),
            'to' => now()->addDay()->toDateString(),
            'payments' => [],
        ])->instance()->totals['ventas_total'];

        $this->assertSame(156000.0, $salesOf());

        Livewire::test(ViewTicket::class, ['record' => $vuelta->id])
            ->callAction('delete', ['motivo' => 'No viaja y se le devolvió'])
            ->assertHasNoActionErrors();

        $this->assertSame(78000.0, $salesOf());
        $this->assertEquals(78000, $ida->fresh()->price);

        Livewire::test(ViewTicket::class, ['record' => $vuelta->id])
            ->callAction('restore')
            ->assertHasNoActionErrors();

        $this->assertSame(156000.0, $salesOf());
    }

    public function test_el_modal_de_eliminar_exige_el_motivo(): void
    {
        $this->actingAs($this->admin);

        $ticket = $this->createOneWayTicket();

        Livewire::test(ViewTicket::class, ['record' => $ticket->id])
            ->callAction('delete', [])
            ->assertHasActionErrors(['motivo']);

        $this->assertNotSoftDeleted($ticket);
    }

    public function test_con_motivo_se_elimina_y_el_motivo_queda_guardado(): void
    {
        $this->actingAs($this->admin);

        $ticket = $this->createOneWayTicket();

        Livewire::test(ViewTicket::class, ['record' => $ticket->id])
            ->callAction('delete', ['motivo' => 'Venta duplicada en el sistema'])
            ->assertHasNoActionErrors();

        $deleted = $ticket->fresh();

        $this->assertSoftDeleted($deleted);
        $this->assertSame('Venta duplicada en el sistema', $deleted->deletion_reason);
        $this->assertSame($this->admin->id, $deleted->deleted_by);
    }

    public function test_el_motivo_es_obligatorio_tambien_cuando_se_pide_password(): void
    {
        $this->actingAs($this->admin);

        Setting::set(Setting::REQUIRE_PASSWORD_TICKET_DELETE, '1');

        $ticket = $this->createOneWayTicket();

        // Con la contraseña correcta pero sin motivo: no se elimina.
        Livewire::test(ViewTicket::class, ['record' => $ticket->id])
            ->callAction('delete', ['password' => 'secreto123'])
            ->assertHasActionErrors(['motivo']);

        $this->assertNotSoftDeleted($ticket);

        // Con los dos campos: se elimina y guarda el motivo.
        Livewire::test(ViewTicket::class, ['record' => $ticket->id])
            ->callAction('delete', ['password' => 'secreto123', 'motivo' => 'Pasajero canceló el viaje'])
            ->assertHasNoActionErrors();

        $deleted = $ticket->fresh();

        $this->assertSoftDeleted($deleted);
        $this->assertSame('Pasajero canceló el viaje', $deleted->deletion_reason);
    }

    public function test_el_detalle_del_historial_muestra_el_motivo_de_la_eliminacion(): void
    {
        $this->actingAs($this->admin);

        $ticket = $this->createOneWayTicket('2026-10-02');

        Livewire::test(ViewTicket::class, ['record' => $ticket->id])
            ->callAction('delete', ['motivo' => 'Doble carga de la venta 42'])
            ->assertHasNoActionErrors();

        $response = $this->get(TicketAuditResource::getUrl('view', ['record' => $ticket->id]));

        $response->assertOk();
        $response->assertSee('Eliminado');
        $response->assertSeeInOrder(['Motivo', 'Doble carga de la venta 42']);
    }

    public function test_un_boleto_eliminado_sin_motivo_historico_muestra_guion(): void
    {
        $this->actingAs($this->admin);

        // Borrado anterior a esta funcionalidad: sin motivo registrado.
        $ticket = $this->createOneWayTicket('2026-10-03');
        $ticket->deleted_by = $this->admin->id;
        $ticket->save();
        $ticket->delete();

        $response = $this->get(TicketAuditResource::getUrl('view', ['record' => $ticket->id]));

        $response->assertOk();
        $response->assertSeeInOrder(['Motivo', '—']);
        $response->assertDontSee('Venta duplicada');
    }

    // ====================== Restauración ======================

    public function test_restaurar_un_boleto_con_el_asiento_libre_lo_restaura(): void
    {
        $this->actingAs($this->admin);

        $ticket = $this->createOneWayTicket();
        $ticket->delete();

        Livewire::test(ViewTicket::class, ['record' => $ticket->id])
            ->callAction('restore');

        $this->assertFalse($ticket->fresh()->trashed());
    }

    public function test_restaurar_un_boleto_cuyo_asiento_se_revendio_se_rechaza_con_mensaje(): void
    {
        $this->actingAs($this->admin);

        $ticket = $this->createOneWayTicket();
        $ticket->delete();

        // El mismo asiento del mismo viaje se vendió a otro pasajero.
        $resold = $ticket->replicate(['share_token', 'active_seat_guard', 'deleted_at', 'deletion_reason']);
        $resold->save();
        $this->assertSame([$ticket->trip_id, $ticket->seat_id], [$resold->trip_id, $resold->seat_id]);

        Livewire::test(ViewTicket::class, ['record' => $ticket->id])
            ->callAction('restore')
            ->assertNotified('No se pudo restaurar el boleto');

        $this->assertTrue($ticket->fresh()->trashed(), 'El boleto debe seguir dado de baja.');
        $this->assertFalse($resold->fresh()->trashed());
    }
}
