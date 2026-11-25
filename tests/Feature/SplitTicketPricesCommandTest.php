<?php

namespace Tests\Feature;

use App\Console\Commands\SplitTicketPrices;
use App\Models\Bus;
use App\Models\Location;
use App\Models\Passenger;
use App\Models\Sale;
use App\Models\Ticket;
use App\Models\TicketEdit;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Comando `tickets:repartir-precios`: reparte entre la ida y la vuelta el
 * precio de los pasajes vendidos cuando la ida llevaba todo, sin cambiar
 * ningún total de ventas.
 */
class SplitTicketPricesCommandTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private Bus $bus;

    private Location $oran;

    private Location $salta;

    protected function setUp(): void
    {
        parent::setUp();

        // El reparto queda a nombre del usuario 1 (Super Administrador).
        User::factory()->create(['id' => SplitTicketPrices::SYSTEM_USER_ID]);
        $this->seller = User::factory()->create();
        $this->bus = Bus::create(['name' => 'Linea 1', 'plate' => 'AAA111', 'seat_count' => 4, 'floors' => 1]);
        $this->oran = Location::create(['name' => 'Orán', 'is_active' => true]);
        $this->salta = Location::create(['name' => 'Salta', 'is_active' => true]);
    }

    /**
     * Pasaje viejo: la ida con todo el precio y la vuelta en 0.
     *
     * @param  array<string, mixed>  $outbound
     * @param  array<string, mixed>  $return
     * @return array{0: Ticket, 1: Ticket}
     */
    private function oldRoundTrip(float $price = 156000, array $outbound = [], array $return = [], ?Sale $sale = null): array
    {
        $sale ??= Sale::create(['user_id' => $this->seller->id, 'sale_date' => '2026-10-10 09:00:00', 'total_amount' => $price]);
        $passenger = Passenger::create([
            'first_name' => 'Pasajero',
            'last_name' => (string) fake()->unique()->numberBetween(1, 999999),
            'dni' => (string) fake()->unique()->numberBetween(10000000, 99999999),
            'passenger_type' => 'adult',
        ]);

        $base = [
            'sale_id' => $sale->id,
            'passenger_id' => $passenger->id,
            'bus_id' => $this->bus->id,
            'is_round_trip' => true,
            'payment_method' => 'cash',
        ];

        $ida = Ticket::create(array_merge($base, [
            'is_return_leg' => false,
            'price' => $price,
            'origin_location_id' => $this->oran->id,
            'destination_location_id' => $this->salta->id,
        ], $outbound));
        $vuelta = Ticket::create(array_merge($base, [
            'is_return_leg' => true,
            'price' => 0,
            'origin_location_id' => $this->salta->id,
            'destination_location_id' => $this->oran->id,
        ], $return));

        return [$ida, $vuelta];
    }

    public function test_reparte_un_pasaje_y_copia_el_modo_a_la_vuelta(): void
    {
        [$ida, $vuelta] = $this->oldRoundTrip(156000, outbound: ['price_mode' => Ticket::PRICE_MODE_FIXED, 'child_insurance' => 8000]);

        $this->artisan('tickets:repartir-precios')->assertSuccessful();

        $ida->refresh();
        $vuelta->refresh();

        $this->assertEquals(78000, $ida->price);
        $this->assertEquals(78000, $vuelta->price);
        $this->assertEquals(156000, $ida->price_before_split);
        $this->assertEquals(0, $vuelta->price_before_split);
        $this->assertSame(Ticket::PRICE_MODE_FIXED, $vuelta->price_mode);
        $this->assertSame(8000, $vuelta->child_insurance);
    }

    public function test_un_monto_impar_no_deja_centavos(): void
    {
        [$ida, $vuelta] = $this->oldRoundTrip(15001);

        $this->artisan('tickets:repartir-precios')->assertSuccessful();

        $this->assertEquals(7501, $ida->fresh()->price);
        $this->assertEquals(7500, $vuelta->fresh()->price);
    }

    public function test_los_centavos_del_pasaje_quedan_en_la_ida(): void
    {
        [$ida, $vuelta] = $this->oldRoundTrip(100.01);

        $this->artisan('tickets:repartir-precios')->assertSuccessful();

        $this->assertEquals(50.01, $ida->fresh()->price);
        $this->assertEquals(50.00, $vuelta->fresh()->price);
    }

    public function test_deja_el_reparto_en_el_historial_a_nombre_del_usuario_1(): void
    {
        [$ida, $vuelta] = $this->oldRoundTrip(156000);

        $this->artisan('tickets:repartir-precios')->assertSuccessful();

        $idaEdit = TicketEdit::where('ticket_id', $ida->id)->sole();
        $this->assertSame('price', $idaEdit->field);
        $this->assertSame('156000', $idaEdit->old_value);
        $this->assertSame('78000', $idaEdit->new_value);
        $this->assertSame(SplitTicketPrices::SYSTEM_USER_ID, $idaEdit->user_id);
        $this->assertSame(SplitTicketPrices::REASON, $idaEdit->reason);

        $vueltaEdit = TicketEdit::where('ticket_id', $vuelta->id)->sole();
        $this->assertSame('0', $vueltaEdit->old_value);
        $this->assertSame('78000', $vueltaEdit->new_value);
    }

    public function test_la_conversion_se_reconoce_solo_por_su_motivo(): void
    {
        [$ida, $vuelta] = $this->oldRoundTrip(156000);

        $this->artisan('tickets:repartir-precios')->assertSuccessful();

        $this->assertTrue(TicketEdit::where('ticket_id', $ida->id)->sole()->isPriceSplit());
        $this->assertTrue(TicketEdit::where('ticket_id', $vuelta->id)->sole()->isPriceSplit());

        $otroMotivo = new TicketEdit([
            'field' => TicketEdit::FIELD_PRICE,
            'reason' => 'Prueba seguro guardado',
            'user_id' => SplitTicketPrices::SYSTEM_USER_ID,
        ]);
        $sinMotivo = new TicketEdit([
            'field' => TicketEdit::FIELD_PRICE,
            'reason' => null,
            'user_id' => SplitTicketPrices::SYSTEM_USER_ID,
        ]);
        $otroCampo = new TicketEdit([
            'field' => TicketEdit::FIELD_DNI,
            'reason' => TicketEdit::PRICE_SPLIT_REASON,
        ]);

        $this->assertFalse($otroMotivo->isPriceSplit());
        $this->assertFalse($sinMotivo->isPriceSplit());
        $this->assertFalse($otroCampo->isPriceSplit());
    }

    public function test_no_toca_un_pasaje_con_un_tramo_eliminado(): void
    {
        [$ida, $vuelta] = $this->oldRoundTrip(156000);
        $ida->delete();

        $this->artisan('tickets:repartir-precios')->assertSuccessful();

        $this->assertEquals(156000, Ticket::withTrashed()->find($ida->id)->price);
        $this->assertEquals(0, $vuelta->fresh()->price);
        $this->assertSame(0, TicketEdit::count());
    }

    public function test_no_toca_un_pasaje_con_metodos_de_pago_distintos(): void
    {
        [$ida, $vuelta] = $this->oldRoundTrip(156000, outbound: ['payment_method' => 'transfer']);

        $this->artisan('tickets:repartir-precios')->assertSuccessful();

        $this->assertEquals(156000, $ida->fresh()->price);
        $this->assertEquals(0, $vuelta->fresh()->price);
    }

    public function test_no_toca_un_pasaje_con_la_vuelta_con_precio(): void
    {
        [$ida, $vuelta] = $this->oldRoundTrip(100000, return: ['price' => 50000]);

        $this->artisan('tickets:repartir-precios')->assertSuccessful();

        $this->assertEquals(100000, $ida->fresh()->price);
        $this->assertEquals(50000, $vuelta->fresh()->price);
    }

    public function test_no_toca_un_pasaje_de_una_venta_eliminada(): void
    {
        [$ida, $vuelta] = $this->oldRoundTrip(156000);
        $ida->sale->delete();

        $this->artisan('tickets:repartir-precios')->assertSuccessful();

        $this->assertEquals(156000, $ida->fresh()->price);
        $this->assertEquals(0, $vuelta->fresh()->price);
    }

    public function test_no_toca_un_pasaje_con_mas_de_una_vuelta(): void
    {
        [$ida, $vuelta] = $this->oldRoundTrip(156000);
        $extra = $vuelta->replicate(['share_token', 'active_seat_guard']);
        $extra->save();

        $this->artisan('tickets:repartir-precios')->assertSuccessful();

        $this->assertEquals(156000, $ida->fresh()->price);
    }

    public function test_la_simulacion_informa_sin_modificar_nada(): void
    {
        [$ida, $vuelta] = $this->oldRoundTrip(156000);
        $this->oldRoundTrip(90000, outbound: ['payment_method' => 'transfer']);
        [$borrada] = $this->oldRoundTrip(50000);
        $borrada->delete();

        $this->artisan('tickets:repartir-precios', ['--simular' => true])
            ->expectsTable(['Pasajes', 'Cantidad'], [
                ['Pasajes a repartir', 1],
                ['Ya repartidos antes', 0],
                ['Excluidos: Con un tramo eliminado', 1],
                ['Excluidos: De ventas eliminadas', 0],
                ['Excluidos: Con métodos de pago distintos', 1],
                ['Excluidos: Con la vuelta con precio propio', 0],
                ['Excluidos: Con más de una ida o vuelta', 0],
                ['Excluidos: Sin precio que repartir (ida en 0)', 0],
            ])
            ->expectsOutput('Totales por venta y por vendedor, día y método: idénticos.')
            ->expectsOutput('Simulación: no se modificó ningún boleto.')
            ->assertSuccessful();

        $this->assertEquals(156000, $ida->fresh()->price);
        $this->assertEquals(0, $vuelta->fresh()->price);
        $this->assertNull($ida->fresh()->price_before_split);
        $this->assertSame(0, TicketEdit::count());
    }

    public function test_sin_el_usuario_1_se_corta_sin_modificar_nada(): void
    {
        [$ida] = $this->oldRoundTrip(156000);
        User::query()->whereKey(SplitTicketPrices::SYSTEM_USER_ID)->delete();

        $this->artisan('tickets:repartir-precios')->assertFailed();

        $this->assertEquals(156000, $ida->fresh()->price);
        $this->assertSame(0, TicketEdit::count());
    }

    public function test_una_segunda_ejecucion_no_cambia_nada(): void
    {
        [$ida, $vuelta] = $this->oldRoundTrip(156000);

        $this->artisan('tickets:repartir-precios')->assertSuccessful();
        $this->artisan('tickets:repartir-precios')
            ->expectsOutput('Listo: se repartieron 0 pasajes.')
            ->assertSuccessful();

        $this->assertEquals(78000, $ida->fresh()->price);
        $this->assertEquals(78000, $vuelta->fresh()->price);
        $this->assertSame(2, TicketEdit::count());
    }

    public function test_si_cambia_un_total_se_deshace_todo(): void
    {
        [$ida, $vuelta] = $this->oldRoundTrip(156000);
        [$otraIda] = $this->oldRoundTrip(90000);

        // Un reparto roto que pierde un peso: la verificación lo tiene que frenar.
        $this->app->make(Kernel::class)->registerCommand(new class extends SplitTicketPrices
        {
            protected function splitPair(Ticket $outbound, Ticket $return): void
            {
                parent::splitPair($outbound, $return);
                $return->forceFill(['price' => (float) $return->price - 1])->save();
            }
        });

        $this->artisan('tickets:repartir-precios')
            ->expectsOutput('Algún total cambió: se deshizo el reparto y no se modificó ningún boleto.')
            ->assertFailed();

        $this->assertEquals(156000, $ida->fresh()->price);
        $this->assertEquals(0, $vuelta->fresh()->price);
        $this->assertEquals(90000, $otraIda->fresh()->price);
        $this->assertNull($ida->fresh()->price_before_split);
        $this->assertSame(0, TicketEdit::count());
    }

    public function test_los_totales_del_vendedor_no_cambian(): void
    {
        $this->oldRoundTrip(156000);
        $this->oldRoundTrip(15001);

        $totals = fn (): float => (float) Ticket::query()->sum('price');
        $before = $totals();

        $this->artisan('tickets:repartir-precios')->assertSuccessful();

        $this->assertEquals($before, $totals());
    }
}
