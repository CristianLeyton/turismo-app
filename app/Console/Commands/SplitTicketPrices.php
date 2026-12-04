<?php

namespace App\Console\Commands;

use App\Filament\Resources\Tickets\Pages\EditTicket\EditTicketForm;
use App\Models\Ticket;
use App\Models\TicketEdit;
use App\Models\User;
use App\Support\FixedTicketPrice;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reparte entre la ida y la vuelta el precio de los pasajes de ida y vuelta
 * vendidos antes de que cada boleto tuviera su propio precio (cuando la ida
 * llevaba todo y la vuelta valía 0). Ver el cambio OpenSpec `precio-por-boleto`.
 *
 * Reglas, pensadas para que no cambie ningún total de ventas:
 * - Solo reparte pares con una ida y una vuelta vigentes, de una venta vigente,
 *   con el mismo método de pago, la vuelta en 0 y la ida con precio.
 * - Deja sin tocar los pares con un tramo eliminado, con métodos de pago
 *   distintos, con la vuelta con precio o con más de una ida o vuelta.
 * - Antes y después, dentro de la misma transacción, suma los precios por
 *   venta y por vendedor, día de venta y método de pago: si algo cambia en un
 *   centavo, deshace todo.
 * - Guarda el precio original en `price_before_split` y deja en el historial
 *   de cada boleto el cambio de precio a nombre del usuario 1.
 * - Es repetible: un par ya repartido no vuelve a tocarse.
 * - Con `--marcar-manuales` (para una empresa que nunca usó el precio fijo)
 *   pasa a "manual" todos los boletos sin modo, también los eliminados, sin
 *   tocar precios ni `updated_at` y sin historial. Va en la misma transacción
 *   y antes de la verificación de totales: si el reparto se deshace, no queda
 *   ningún boleto marcado. Ver el cambio OpenSpec `correcciones-precio-por-boleto`.
 */
class SplitTicketPrices extends Command
{
    protected $signature = 'tickets:repartir-precios
                            {--simular : Informa lo que haría sin modificar ningún boleto}
                            {--marcar-manuales : Marca como "manual" los boletos sin modo de precio (solo para una empresa que nunca usó el precio fijo)}';

    protected $description = 'Reparte entre la ida y la vuelta el precio de los pasajes de ida y vuelta vendidos antes del precio por boleto';

    /** Usuario a cuyo nombre queda el reparto en el historial (el Super Administrador). */
    public const SYSTEM_USER_ID = 1;

    public const REASON = TicketEdit::PRICE_SPLIT_REASON;

    /** Motivos de exclusión, con el texto del informe. */
    private const EXCLUSIONS = [
        'deleted_leg' => 'Con un tramo eliminado',
        'deleted_sale' => 'De ventas eliminadas',
        'different_methods' => 'Con métodos de pago distintos',
        'return_with_price' => 'Con la vuelta con precio propio',
        'irregular' => 'Con más de una ida o vuelta',
        'no_price' => 'Sin precio que repartir (ida en 0)',
    ];

    public function handle(): int
    {
        $simulate = (bool) $this->option('simular');
        $markManual = (bool) $this->option('marcar-manuales');

        if (! User::query()->whereKey(self::SYSTEM_USER_ID)->exists()) {
            $this->error('No existe el usuario '.self::SYSTEM_USER_ID.' (Super Administrador), a cuyo nombre queda el reparto en el historial. No se modificó ningún boleto.');

            return self::FAILURE;
        }

        ['pairs' => $pairs, 'excluded' => $excluded, 'already' => $already] = $this->classify();

        DB::beginTransaction();

        try {
            $before = $this->totalsSnapshot();

            foreach ($pairs as [$outbound, $return]) {
                $this->splitPair($outbound, $return);
            }

            $marked = $markManual ? $this->markTicketsWithoutModeAsManual() : null;

            $after = $this->totalsSnapshot();
            $differences = $this->differences($before, $after);

            $this->report($pairs->count(), $excluded, $already, $marked, $differences, $simulate);

            if ($differences !== []) {
                DB::rollBack();
                $this->error('Algún total cambió: se deshizo el reparto y no se modificó ningún boleto.');

                return self::FAILURE;
            }

            if ($simulate) {
                DB::rollBack();
                $this->info('Simulación: no se modificó ningún boleto.');

                return self::SUCCESS;
            }

            DB::commit();
            $this->info("Listo: se repartieron {$pairs->count()} pasajes.");

            if ($marked !== null) {
                $this->info("Se marcaron {$marked} boletos sin modo como manuales.");
            }

            return self::SUCCESS;
        } catch (\Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }

    /**
     * Agrupa los boletos de ida y vuelta por pasaje (venta y pasajero) y separa
     * los pares que se pueden repartir de los excluidos.
     *
     * @return array{pairs: Collection<int, array{0: Ticket, 1: Ticket}>, excluded: array<string, int>, already: int}
     */
    private function classify(): array
    {
        $returnSales = Ticket::withTrashed()
            ->where('is_return_leg', true)
            ->whereNotNull('sale_id')
            ->distinct()
            ->pluck('sale_id');

        $deletedSales = DB::table('sales')
            ->whereIn('id', $returnSales)
            ->whereNotNull('deleted_at')
            ->pluck('id')
            ->flip();

        $pairs = collect();
        $excluded = array_fill_keys(array_keys(self::EXCLUSIONS), 0);
        $already = 0;

        $returnSales->chunk(500)->each(function (Collection $saleIds) use ($deletedSales, $pairs, &$excluded, &$already): void {
            Ticket::withTrashed()
                ->whereIn('sale_id', $saleIds)
                ->orderBy('id')
                ->get()
                ->groupBy(fn (Ticket $ticket): string => $ticket->sale_id.'-'.$ticket->passenger_id)
                ->each(function (Collection $passage) use ($deletedSales, $pairs, &$excluded, &$already): void {
                    $returns = $passage->filter(fn (Ticket $ticket): bool => $ticket->isReturnLeg());

                    if ($returns->isEmpty()) {
                        return; // Solo ida: no es un pasaje de ida y vuelta.
                    }

                    if ($passage->contains(fn (Ticket $ticket): bool => $ticket->price_before_split !== null)) {
                        $already++;

                        return;
                    }

                    $outbounds = $passage->reject(fn (Ticket $ticket): bool => $ticket->isReturnLeg());

                    $reason = match (true) {
                        $deletedSales->has($passage->first()->sale_id) => 'deleted_sale',
                        $passage->contains(fn (Ticket $ticket): bool => $ticket->trashed()) => 'deleted_leg',
                        $outbounds->count() !== 1 || $returns->count() !== 1 => 'irregular',
                        (string) $outbounds->first()->payment_method !== (string) $returns->first()->payment_method => 'different_methods',
                        self::cents($returns->first()->price) !== 0 => 'return_with_price',
                        self::cents($outbounds->first()->price) <= 0 => 'no_price',
                        default => null,
                    };

                    if ($reason !== null) {
                        $excluded[$reason]++;

                        return;
                    }

                    $pairs->push([$outbounds->first(), $returns->first()]);
                });
        });

        return ['pairs' => $pairs, 'excluded' => $excluded, 'already' => $already];
    }

    /**
     * Reparte el pasaje del par con la regla única, copia a la vuelta el modo
     * de precio y el seguro de la ida, guarda el precio original y deja el
     * cambio en el historial de cada boleto. Protegido para que un test pueda
     * forzar una diferencia de totales y comprobar que se deshace todo.
     */
    protected function splitPair(Ticket $outbound, Ticket $return): void
    {
        [$outboundPrice, $returnPrice] = FixedTicketPrice::split($outbound->price, 2);

        foreach ([[$outbound, $outboundPrice], [$return, $returnPrice]] as [$ticket, $newPrice]) {
            $oldPrice = (float) $ticket->price;

            $ticket->price_before_split = $ticket->price;
            $ticket->price = $newPrice;

            if ($ticket->is($return) && $return->price_mode === null) {
                $ticket->price_mode = $outbound->price_mode;
                $ticket->child_insurance = $outbound->child_insurance;
            }

            $ticket->save();

            TicketEdit::create([
                'ticket_id' => $ticket->id,
                'field' => 'price',
                'field_label' => EditTicketForm::fieldLabel('price'),
                'old_value' => self::plainAmount($oldPrice),
                'new_value' => self::plainAmount($newPrice),
                'reason' => self::REASON,
                'user_id' => self::SYSTEM_USER_ID,
            ]);
        }
    }

    /**
     * Pasa a "manual" todos los boletos sin modo de precio, incluidos los
     * eliminados, en una sola consulta: sin eventos del modelo, sin tocar
     * `updated_at` y sin historial, porque ningún precio cambia.
     *
     * @return int Cantidad de boletos marcados.
     */
    private function markTicketsWithoutModeAsManual(): int
    {
        return Ticket::withTrashed()
            ->whereNull('price_mode')
            ->toBase()
            ->update(['price_mode' => Ticket::PRICE_MODE_MANUAL]);
    }

    /**
     * Suma de precios de los boletos vigentes, en centavos: por venta, y por
     * vendedor, día de venta y método de pago (lo que muestra Ventas).
     *
     * @return array<string, int>
     */
    private function totalsSnapshot(): array
    {
        $bySale = DB::table('tickets')
            ->whereNull('deleted_at')
            ->whereNotNull('sale_id')
            ->groupBy('sale_id')
            ->selectRaw('sale_id, SUM(ROUND(price * 100)) as cents')
            ->pluck('cents', 'sale_id')
            ->mapWithKeys(fn ($cents, $saleId): array => ["venta {$saleId}" => (int) $cents]);

        $bySellerDayMethod = DB::table('tickets')
            ->join('sales', 'sales.id', '=', 'tickets.sale_id')
            ->whereNull('tickets.deleted_at')
            ->whereNull('sales.deleted_at')
            ->groupBy('sales.user_id', DB::raw('DATE(sales.sale_date)'), 'tickets.payment_method')
            ->selectRaw('sales.user_id as seller, DATE(sales.sale_date) as day, tickets.payment_method as method, SUM(ROUND(tickets.price * 100)) as cents')
            ->get()
            ->mapWithKeys(fn ($row): array => ["vendedor {$row->seller}, {$row->day}, ".($row->method ?? 'sin método') => (int) $row->cents]);

        return $bySale->merge($bySellerDayMethod)->all();
    }

    /**
     * Totales que difieren entre las dos fotografías.
     *
     * @param  array<string, int>  $before
     * @param  array<string, int>  $after
     * @return array<string, array{0: int, 1: int}>
     */
    private function differences(array $before, array $after): array
    {
        $differences = [];

        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $key) {
            $old = $before[$key] ?? 0;
            $new = $after[$key] ?? 0;

            if ($old !== $new) {
                $differences[$key] = [$old, $new];
            }
        }

        return $differences;
    }

    /**
     * @param  array<string, int>  $excluded
     * @param  array<string, array{0: int, 1: int}>  $differences
     */
    private function report(int $toSplit, array $excluded, int $already, ?int $marked, array $differences, bool $simulate): void
    {
        $this->line($simulate ? 'Simulación del reparto de precios' : 'Reparto de precios');

        $rows = [['Pasajes a repartir', $toSplit], ['Ya repartidos antes', $already]];

        foreach (self::EXCLUSIONS as $key => $label) {
            $rows[] = ["Excluidos: {$label}", $excluded[$key]];
        }

        if ($marked !== null) {
            $rows[] = ['Boletos sin modo a marcar como manual', $marked];
        }

        $this->table(['Pasajes', 'Cantidad'], $rows);

        if ($differences === []) {
            $this->info('Totales por venta y por vendedor, día y método: idénticos.');

            return;
        }

        $this->error('Totales que cambiarían:');

        foreach ($differences as $key => [$old, $new]) {
            $this->line(sprintf('  %s: $%s → $%s', $key, number_format($old / 100, 2, ',', '.'), number_format($new / 100, 2, ',', '.')));
        }
    }

    private static function cents(mixed $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    /** Monto como lo guarda el historial: "78000" o "7500.5". */
    private static function plainAmount(float $amount): string
    {
        return fmod($amount, 1.0) === 0.0 ? (string) (int) $amount : (string) $amount;
    }
}
