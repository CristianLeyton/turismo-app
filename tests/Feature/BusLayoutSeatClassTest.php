<?php

namespace Tests\Feature;

use App\Filament\Resources\Buses\Pages\DesignBusLayout;
use App\Filament\Resources\SeatClasses\SeatClassResource;
use App\Models\Bus;
use App\Models\BusLayoutTemplate;
use App\Models\Seat;
use App\Models\SeatClass;
use App\Models\Setting;
use App\Models\User;
use App\Services\BusLayoutService;
use App\Support\Permissions;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Modo "Clase" del diseñador de colectivos: pintar la clase de los asientos
 * en el borrador, guardarla con el layout y no dejar guardar una clase sin
 * precio con el precio fijo prendido.
 */
class BusLayoutSeatClassTest extends TestCase
{
    use ConfiguresFixedPrice;
    use CreatesSalesRecords;
    use RefreshDatabase;

    private Bus $bus;

    private SeatClass $alta;

    private SeatClass $baja;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::flushCache();
        Permissions::syncToDatabase();
        $this->actingAs(User::factory()->superAdmin()->create());

        $this->bus = Bus::create(['name' => 'Dos pisos', 'plate' => 'CLS100', 'seat_count' => 4, 'floors' => 2]);
        Seat::create(['bus_id' => $this->bus->id, 'seat_number' => 1, 'floor' => '1', 'row' => 0, 'column' => 0, 'is_active' => true]);
        Seat::create(['bus_id' => $this->bus->id, 'seat_number' => 2, 'floor' => '1', 'row' => 0, 'column' => 1, 'is_active' => true]);
        Seat::create(['bus_id' => $this->bus->id, 'seat_number' => 3, 'floor' => '2', 'row' => 0, 'column' => 0, 'is_active' => true]);
        Seat::create(['bus_id' => $this->bus->id, 'seat_number' => 4, 'floor' => '2', 'row' => 0, 'column' => 1, 'is_active' => true]);

        $this->alta = SeatClass::factory()->create(['name' => 'Planta alta', 'color' => '#0ea5e9']);
        $this->baja = SeatClass::factory()->create(['name' => 'Planta baja', 'color' => '#f97316']);
    }

    protected function tearDown(): void
    {
        Setting::flushCache();

        parent::tearDown();
    }

    public function test_pintar_un_asiento_y_guardar(): void
    {
        $this->editor()
            ->set('paintClass', (string) $this->baja->id)
            ->call('paintSeatClassAt', 0, 0)
            ->call('save')
            ->assertNotified('Layout guardado');

        $this->assertSame($this->baja->id, $this->seat(1)->seat_class_id);
        $this->assertNull($this->seat(2)->seat_class_id);
    }

    public function test_volver_a_normal(): void
    {
        $this->seat(1)->update(['seat_class_id' => $this->baja->id]);

        $this->editor()
            ->set('paintClass', 'normal')
            ->call('paintSeatClassAt', 0, 0)
            ->call('save');

        $this->assertNull($this->seat(1)->seat_class_id);
    }

    public function test_aplicar_a_todo_el_piso_no_toca_el_otro_piso(): void
    {
        $this->editor()
            ->call('setFloor', 2)
            ->set('paintClass', (string) $this->alta->id)
            ->call('paintFloorClass')
            ->call('save');

        $this->assertSame($this->alta->id, $this->seat(3)->seat_class_id);
        $this->assertSame($this->alta->id, $this->seat(4)->seat_class_id);
        $this->assertNull($this->seat(1)->seat_class_id);
        $this->assertNull($this->seat(2)->seat_class_id);
    }

    public function test_salir_sin_guardar_no_cambia_las_clases(): void
    {
        $this->editor()
            ->set('paintClass', (string) $this->alta->id)
            ->call('paintFloorClass')
            ->call('discard');

        $this->assertSame(0, Seat::query()->whereNotNull('seat_class_id')->count());
    }

    public function test_una_clase_inexistente_pinta_normal(): void
    {
        $this->seat(1)->update(['seat_class_id' => $this->baja->id]);

        $this->editor()
            ->set('paintClass', '999')
            ->call('paintSeatClassAt', 0, 0)
            ->call('save');

        $this->assertNull($this->seat(1)->seat_class_id);
    }

    public function test_cambiar_la_clase_de_un_asiento_vendido_no_cambia_el_boleto(): void
    {
        $ticket = $this->createSaleFor(User::factory()->create(), '2026-11-20 10:00:00', [16000])->tickets()->first();
        $ticket->update(['seat_id' => $this->seat(1)->id, 'seat_class_name' => 'Normal']);

        $this->editor()
            ->set('paintClass', (string) $this->baja->id)
            ->call('paintSeatClassAt', 0, 0)
            ->call('save')
            ->assertNotified('Layout guardado');

        $this->assertSame($this->baja->id, $this->seat(1)->seat_class_id);
        $ticket->refresh();
        $this->assertSame(16000.0, (float) $ticket->price);
        $this->assertSame('Normal', $ticket->seat_class_name);
        $this->assertNull($ticket->seat_class_id);
    }

    public function test_el_plano_muestra_el_color_y_la_clase_en_todos_los_modos(): void
    {
        $this->seat(1)->update(['seat_class_id' => $this->baja->id]);

        $this->editor()
            ->assertSeeHtml('box-shadow: inset 0 -5px 0 #f97316')
            ->assertSee('Asiento 1 · Planta baja')
            ->assertSee('Asiento 2 · Normal')
            ->assertSee('Aplicar a todo el piso');
    }

    public function test_con_el_catalogo_vacio_avisa_y_enlaza_al_listado(): void
    {
        SeatClass::query()->delete();

        $this->editor()
            ->assertSee('Todavía no hay clases de asiento.')
            ->assertSeeHtml(SeatClassResource::getUrl('index'))
            ->assertDontSee('Aplicar a todo el piso');
    }

    public function test_las_plantillas_no_guardan_ni_aplican_la_clase(): void
    {
        $this->seat(1)->update(['seat_class_id' => $this->baja->id]);
        $template = app(BusLayoutService::class)->saveAsTemplate($this->bus, 'Con clases');

        $this->assertArrayNotHasKey('seat_class_id', $template->layout['seats'][0]);

        $other = Bus::create(['name' => 'Otro', 'plate' => 'CLS101', 'seat_count' => 0, 'floors' => 1]);
        app(BusLayoutService::class)->applyTemplate($other, BusLayoutTemplate::query()->firstOrFail());

        $this->assertSame(0, $other->seats()->whereNotNull('seat_class_id')->count());
        $this->assertSame(4, $other->seats()->count());
    }

    // ====================== Clase sin precio al guardar ======================

    public function test_con_precio_fijo_no_guarda_una_clase_sin_precio(): void
    {
        $cama = SeatClass::factory()->create(['name' => 'Cama']);
        $this->configureFixedPrice(true, 16000, 6000);

        $component = $this->editor()
            ->set('paintClass', (string) $cama->id)
            ->call('paintSeatClassAt', 0, 0)
            ->call('save')
            ->assertNotified(
                Notification::make()
                    ->title('No se pudo guardar el layout')
                    ->body('Cama no tiene precio cargado. Cargalo en Parámetros antes de asignarla a asientos.')
                    ->danger()
                    ->persistent()
            );

        $this->assertNull($this->seat(1)->seat_class_id);
        $this->assertSame($cama->id, collect($component->get('seats'))->firstWhere('seat_number', '1')['seat_class_id']);
    }

    public function test_con_el_precio_cargado_antes_de_pintar_se_guarda(): void
    {
        Setting::set(Setting::PRECIO_FIJO_ACTIVO, '1');
        $this->setFixedPricePeriods([
            ['desde' => today()->format('Y-m-d'), 'boleto' => 16000, 'seguro' => 6000, 'clases' => [$this->baja->id => 18000]],
            ['desde' => today()->addMonth()->format('Y-m-d'), 'boleto' => 17000, 'seguro' => 6000, 'clases' => [$this->baja->id => 19000]],
        ]);

        $this->editor()
            ->set('paintClass', (string) $this->baja->id)
            ->call('paintSeatClassAt', 0, 0)
            ->call('save')
            ->assertNotified('Layout guardado');

        $this->assertSame($this->baja->id, $this->seat(1)->seat_class_id);
    }

    public function test_falta_el_precio_en_un_periodo_futuro(): void
    {
        Setting::set(Setting::PRECIO_FIJO_ACTIVO, '1');
        $this->setFixedPricePeriods([
            ['desde' => today()->format('Y-m-d'), 'boleto' => 16000, 'seguro' => 6000, 'clases' => [$this->baja->id => 18000]],
            ['desde' => today()->addMonth()->format('Y-m-d'), 'boleto' => 17000, 'seguro' => 6000],
        ]);

        $this->editor()
            ->set('paintClass', (string) $this->baja->id)
            ->call('paintSeatClassAt', 0, 0)
            ->call('save')
            ->assertNotified('No se pudo guardar el layout');

        $this->assertNull($this->seat(1)->seat_class_id);
    }

    public function test_con_precio_fijo_apagado_se_guarda_sin_precio(): void
    {
        $cama = SeatClass::factory()->create(['name' => 'Cama']);
        $this->configureFixedPrice(false, 16000, 6000);

        $this->editor()
            ->set('paintClass', (string) $cama->id)
            ->call('paintSeatClassAt', 0, 0)
            ->call('save')
            ->assertNotified('Layout guardado');

        $this->assertSame($cama->id, $this->seat(1)->seat_class_id);
    }

    public function test_volver_a_normal_asientos_sin_precio_se_guarda(): void
    {
        $cama = SeatClass::factory()->create(['name' => 'Cama']);
        $this->seat(1)->update(['seat_class_id' => $cama->id]);
        $this->configureFixedPrice(true, 16000, 6000);

        $this->editor()
            ->set('paintClass', 'normal')
            ->call('paintSeatClassAt', 0, 0)
            ->call('save')
            ->assertNotified('Layout guardado');

        $this->assertNull($this->seat(1)->seat_class_id);
    }

    private function editor(): Testable
    {
        return Livewire::test(DesignBusLayout::class, ['record' => $this->bus->id]);
    }

    private function seat(int $number): Seat
    {
        return Seat::query()->where('bus_id', $this->bus->id)->where('seat_number', $number)->firstOrFail();
    }
}
