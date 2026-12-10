<?php

namespace Tests\Feature;

use App\Filament\Resources\Trips\Pages\ManageTrips;
use App\Filament\Resources\Trips\TripResource;
use App\Models\User;
use App\Support\ServiceDays;
use Filament\Forms\Components\DatePicker;
use Filament\Schemas\Schema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Días de servicio en el formulario de crear viaje (TripResource).
 *
 * Hoy el formulario no es accesible desde la UI (CreateAction comentado en
 * ManageTrips), así que se prueba el componente directamente.
 */
class ServiceDaysTripFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_sin_permiso_deshabilita_y_rechaza_el_dia_sin_servicio(): void
    {
        $this->actingAs(User::factory()->vendedor()->create());

        $field = $this->tripDateField();

        $this->assertContains('2026-10-04', $field->getDisabledDates());
        $this->assertTrue($this->validate($field, '2026-10-04')->fails());
        $this->assertFalse($this->validate($field, '2026-10-05')->fails());
    }

    public function test_con_permiso_permite_el_dia_sin_servicio(): void
    {
        $seller = User::factory()->vendedor()->create();
        $seller->givePermissionTo(ServiceDays::PERMISSION);
        $this->actingAs($seller);

        $field = $this->tripDateField();

        $this->assertSame([], $field->getDisabledDates());
        $this->assertFalse($this->validate($field, '2026-10-04')->fails());
    }

    public function test_el_filtro_por_fecha_del_listado_no_aplica_la_regla(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $bus = \App\Models\Bus::create(['name' => 'Linea F', 'plate' => 'FFF111', 'seat_count' => 4, 'floors' => 1]);
        $route = \App\Models\Route::create(['name' => 'Ruta F', 'bus_id' => $bus->id, 'is_active' => true]);
        $schedule = \App\Models\Schedule::create([
            'route_id' => $route->id,
            'name' => 'Mañana F',
            'departure_time' => '08:00',
            'arrival_time' => '12:00',
            'is_active' => true,
        ]);

        // Domingo 04/10/2026: sin servicio con la configuración inicial.
        $sundayTrip = \App\Models\Trip::create([
            'route_id' => $route->id,
            'schedule_id' => $schedule->id,
            'bus_id' => $bus->id,
            'trip_date' => '2026-10-04',
        ]);
        $mondayTrip = \App\Models\Trip::create([
            'route_id' => $route->id,
            'schedule_id' => $schedule->id,
            'bus_id' => $bus->id,
            'trip_date' => '2026-10-05',
        ]);

        // Los viajes del fixture no tienen pasajeros: se encienden para que la
        // lista los muestre y el test pruebe solo el filtro por fecha.
        Livewire::test(ManageTrips::class)
            ->filterTable('include_empty_trips', ['include_empty' => true])
            ->filterTable('trip_date', ['date' => '2026-10-04'])
            ->assertCanSeeTableRecords([$sundayTrip])
            ->assertCanNotSeeTableRecords([$mondayTrip]);
    }

    public function test_sin_permiso_la_ruta_bloqueada_rechaza_la_fecha_y_la_opuesta_la_acepta(): void
    {
        $this->actingAs(User::factory()->vendedor()->create());

        $bus = \App\Models\Bus::create(['name' => 'Linea T', 'plate' => 'TTT111', 'seat_count' => 4, 'floors' => 1]);
        $ida = \App\Models\Route::create(['name' => 'Orán - Salta T', 'bus_id' => $bus->id, 'is_active' => true]);
        $vuelta = \App\Models\Route::create(['name' => 'Salta - Orán T', 'bus_id' => $bus->id, 'is_active' => true]);
        \App\Models\Setting::set(\App\Models\Setting::SERVICE_EXCEPTIONS, json_encode([
            ['date' => '2026-10-06', 'has_service' => false, 'reason' => null, 'route_ids' => [$ida->id]],
        ]));

        $idaField = $this->tripDateField($ida->id);
        $this->assertContains('2026-10-06', $idaField->getDisabledDates());
        $this->assertTrue($this->validate($idaField, '2026-10-06')->fails());

        $vueltaField = $this->tripDateField($vuelta->id);
        $this->assertNotContains('2026-10-06', $vueltaField->getDisabledDates());
        $this->assertFalse($this->validate($vueltaField, '2026-10-06')->fails());
    }

    public function test_sin_permiso_una_ruta_sin_dias_solo_acepta_su_fecha_habilitada(): void
    {
        $this->actingAs(User::factory()->vendedor()->create());

        $bus = \App\Models\Bus::create(['name' => 'Linea T', 'plate' => 'TTT111', 'seat_count' => 4, 'floors' => 1]);
        $refuerzo = \App\Models\Route::create(['name' => 'Orán - Salta T (Refuerzo)', 'bus_id' => $bus->id, 'is_active' => true]);
        $normal = \App\Models\Route::create(['name' => 'Orán - Salta T', 'bus_id' => $bus->id, 'is_active' => true]);
        \App\Models\Setting::set(\App\Models\Setting::ROUTE_WEEKDAYS, json_encode([
            ['route_id' => $refuerzo->id, 'weekdays' => []],
        ]));
        \App\Models\Setting::set(\App\Models\Setting::SERVICE_EXCEPTIONS, json_encode([
            ['date' => '2026-10-05', 'has_service' => true, 'reason' => null, 'route_ids' => [$refuerzo->id]],
        ]));

        $refuerzoField = $this->tripDateField($refuerzo->id);
        $this->assertNotContains('2026-10-05', $refuerzoField->getDisabledDates());
        $this->assertFalse($this->validate($refuerzoField, '2026-10-05')->fails());
        $this->assertContains('2026-10-06', $refuerzoField->getDisabledDates());
        $this->assertTrue($this->validate($refuerzoField, '2026-10-06')->fails());

        $normalField = $this->tripDateField($normal->id);
        $this->assertNotContains('2026-10-06', $normalField->getDisabledDates(), 'La otra ruta sigue con los días por defecto.');
    }

    private function tripDateField(?int $routeId = null): DatePicker
    {
        $livewire = Livewire::test(ManageTrips::class)->instance();

        // El estado del formulario vive en el primer modal montado, como en
        // la acción de crear: así el campo lee la ruta elegida.
        $livewire->mountedActions = [['data' => ['route_id' => $routeId]]];
        $schema = TripResource::form(Schema::make($livewire)->operation('create')->statePath('mountedActions.0.data'));

        return collect($schema->getComponents())
            ->first(fn ($component) => $component instanceof DatePicker && $component->getName() === 'trip_date');
    }

    private function validate(DatePicker $field, string $date): \Illuminate\Validation\Validator
    {
        $customRules = array_filter(
            $field->getValidationRules(),
            fn ($rule) => $rule instanceof \Closure,
        );

        return Validator::make(['trip_date' => $date], ['trip_date' => array_values($customRules)]);
    }
}
