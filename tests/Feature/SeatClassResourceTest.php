<?php

namespace Tests\Feature;

use App\Filament\Resources\SeatClasses\Pages\ManageSeatClasses;
use App\Filament\Resources\SeatClasses\SeatClassResource;
use App\Models\Bus;
use App\Models\Seat;
use App\Models\SeatClass;
use App\Models\User;
use App\Support\Permissions;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SeatClassResourceTest extends TestCase
{
    use CreatesSalesRecords;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Permissions::syncToDatabase();
        $this->actingAs(User::factory()->superAdmin()->create());
    }

    public function test_puede_crear_una_clase(): void
    {
        Livewire::test(ManageSeatClasses::class)
            ->callAction(CreateAction::class, data: ['name' => '  Planta baja ', 'color' => '#0ea5e9'])
            ->assertHasNoActionErrors();

        $this->assertDatabaseHas('seat_classes', ['name' => 'Planta baja', 'color' => '#0ea5e9']);
    }

    public function test_no_permite_un_nombre_repetido_sin_distinguir_mayusculas(): void
    {
        SeatClass::factory()->create(['name' => 'Planta baja']);

        Livewire::test(ManageSeatClasses::class)
            ->callAction(CreateAction::class, data: ['name' => 'planta BAJA', 'color' => '#0ea5e9'])
            ->assertHasActionErrors(['name']);

        $this->assertNameError('planta BAJA', 'Ya existe una clase con ese nombre.');
        $this->assertSame(1, SeatClass::query()->count());
    }

    public function test_normal_es_un_nombre_reservado(): void
    {
        Livewire::test(ManageSeatClasses::class)
            ->callAction(CreateAction::class, data: ['name' => 'normal', 'color' => '#0ea5e9'])
            ->assertHasActionErrors(['name']);

        $this->assertNameError('normal', 'Normal es la clase base y ya existe.');

        $this->assertSame(0, SeatClass::query()->count());
    }

    public function test_el_nombre_tiene_entre_2_y_40_caracteres_y_el_color_es_obligatorio(): void
    {
        Livewire::test(ManageSeatClasses::class)
            ->callAction(CreateAction::class, data: ['name' => 'A', 'color' => '#0ea5e9'])
            ->assertHasActionErrors(['name' => 'min']);

        Livewire::test(ManageSeatClasses::class)
            ->callAction(CreateAction::class, data: ['name' => str_repeat('a', 41), 'color' => '#0ea5e9'])
            ->assertHasActionErrors(['name' => 'max']);

        Livewire::test(ManageSeatClasses::class)
            ->callAction(CreateAction::class, data: ['name' => 'Cama', 'color' => null])
            ->assertHasActionErrors(['color' => 'required']);

        $this->assertSame(0, SeatClass::query()->count());
    }

    public function test_renombrar_una_clase_no_choca_consigo_misma(): void
    {
        $class = SeatClass::factory()->create(['name' => 'Planta baja']);

        Livewire::test(ManageSeatClasses::class)
            ->callTableAction(EditAction::class, $class, data: ['name' => 'PLANTA BAJA', 'color' => '#111111'])
            ->assertHasNoTableActionErrors();

        $this->assertSame('PLANTA BAJA', $class->fresh()->name);
    }

    public function test_no_se_puede_borrar_una_clase_asignada_a_asientos(): void
    {
        $class = SeatClass::factory()->create(['name' => 'Planta baja']);
        $bus = Bus::create(['name' => 'Linea Test', 'plate' => 'CLS010', 'seat_count' => 20, 'floors' => 1]);

        foreach (range(1, 20) as $number) {
            Seat::create(['bus_id' => $bus->id, 'seat_number' => $number, 'floor' => '1', 'row' => $number, 'column' => 0, 'seat_class_id' => $class->id]);
        }

        $this->assertSame(
            'La clase está asignada a 20 asientos. Sacala de los asientos antes de borrarla.',
            SeatClassResource::cannotDeleteMessage(20),
        );

        Livewire::test(ManageSeatClasses::class)
            ->callTableAction(DeleteAction::class, $class)
            ->assertNotified(
                Notification::make()
                    ->title('No se puede eliminar la clase')
                    ->body('La clase está asignada a 20 asientos. Sacala de los asientos antes de borrarla.')
                    ->danger()
            );

        $this->assertModelExists($class);
    }

    private function assertNameError(string $name, string $message): void
    {
        $errors = Livewire::test(ManageSeatClasses::class)
            ->callAction(CreateAction::class, data: ['name' => $name, 'color' => '#0ea5e9'])
            ->errors();

        $this->assertSame([$message], $errors->get('mountedActions.0.data.name'));
    }

    public function test_se_puede_borrar_una_clase_que_solo_figura_en_boletos(): void
    {
        $class = SeatClass::factory()->create(['name' => 'Cama']);
        $ticket = $this->createSaleFor(User::factory()->create(), '2026-11-20 10:00:00', [18000])->tickets()->first();
        $ticket->update(['seat_class_id' => $class->id, 'seat_class_name' => 'Cama', 'seat_class_price' => 18000]);

        Livewire::test(ManageSeatClasses::class)
            ->callTableAction(DeleteAction::class, $class);

        $this->assertModelMissing($class);
        $ticket->refresh();
        $this->assertSame('Cama', $ticket->seat_class_name);
        $this->assertSame(18000, $ticket->seat_class_price);
        $this->assertSame(18000.0, (float) $ticket->price);
    }

    public function test_vendedor_no_puede_acceder_a_las_clases(): void
    {
        $this->actingAs(User::factory()->vendedor()->create());

        $this->assertFalse(SeatClassResource::canViewAny());
        $this->get(SeatClassResource::getUrl('index'))->assertForbidden();
    }

    public function test_alcanza_con_el_permiso_de_editar_colectivos(): void
    {
        $role = Role::create(['name' => 'Diseñador', 'guard_name' => 'web']);
        $role->givePermissionTo(['buses.view_any', 'buses.update']);
        $user = User::factory()->create();
        $user->syncRoles([$role]);
        $this->actingAs($user->fresh());

        $this->get(SeatClassResource::getUrl('index'))->assertOk();
    }

    public function test_sin_editar_colectivos_no_accede_aunque_vea_el_listado_de_colectivos(): void
    {
        $role = Role::create(['name' => 'Solo ver', 'guard_name' => 'web']);
        $role->givePermissionTo(['buses.view_any']);
        $user = User::factory()->create();
        $user->syncRoles([$role]);
        $this->actingAs($user->fresh());

        $this->assertFalse(SeatClassResource::canViewAny());
        $this->get(SeatClassResource::getUrl('index'))->assertForbidden();
    }

    public function test_las_acciones_de_fila_tienen_menu_para_celular(): void
    {
        $class = SeatClass::factory()->create();

        $table = Livewire::test(ManageSeatClasses::class)->instance()->getTable();
        $groups = collect($table->getRecordActions())->filter(fn ($action): bool => $action instanceof ActionGroup);

        $this->assertCount(1, $groups);
        $this->assertStringContainsString('md:hidden', $groups->first()->getExtraAttributes()['class'] ?? '');
        $this->assertModelExists($class);
    }
}
