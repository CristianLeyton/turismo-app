<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\Ticket;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Precio fijo de los boletos: única fuente del cálculo para la vista previa
 * de la venta, la emisión, el cambio de clase y la edición de boletos.
 *
 * Precio de un boleto (un tramo) = precio de la clase de su asiento ("Normal"
 * = el precio del boleto del período) + seguro si viaja con menor. El pasaje
 * es la suma de sus tramos, así que con clases distintas la ida y la vuelta
 * valen distinto. split() queda para los pasajes con un único total (precio
 * a mano, edición por pasaje y pasajes anteriores).
 *
 * Los montos salen del período de precio vigente en la fecha de venta: el
 * más reciente cuyo "desde" es ese día o anterior.
 */
final class FixedTicketPrice
{
    /** ¿El precio se calcula por parámetro? */
    public static function isActive(): bool
    {
        return Setting::precioFijoActivo();
    }

    /**
     * Período de precio vigente en una fecha, o null si todos empiezan después.
     *
     * @return array{desde: string, boleto: int, seguro: int, clases: array<int, int>}|null
     */
    public static function periodFor(CarbonInterface $date): ?array
    {
        $day = $date->copy()->timezone(config('app.timezone'))->format('Y-m-d');
        $current = null;

        foreach (Setting::precioFijoPeriodos() as $period) {
            if ($period['desde'] > $day) {
                break;
            }

            $current = $period;
        }

        return $current;
    }

    /** ¿Hay un período de precio que rige hoy? */
    public static function hasCurrentPeriod(): bool
    {
        return self::periodFor(today()) !== null;
    }

    /** Precio del boleto por tramo, del período de hoy (0 si no hay). */
    public static function basePrice(): int
    {
        return self::periodFor(today())['boleto'] ?? 0;
    }

    /** Seguro para menores por tramo, del período de hoy (0 si no hay). */
    public static function childInsurance(): int
    {
        return self::periodFor(today())['seguro'] ?? 0;
    }

    /**
     * Precio de una clase en un período: el precio del boleto para "Normal"
     * (id null), el de la clase si el período lo tiene, o null si falta.
     *
     * @param  array{boleto: int, clases?: array<int, int>}|null  $period
     */
    public static function classPrice(?int $seatClassId, ?array $period): ?int
    {
        if ($period === null) {
            return null;
        }

        if ($seatClassId === null) {
            return $period['boleto'];
        }

        return $period['clases'][$seatClassId] ?? null;
    }

    /**
     * Precio de un boleto (un tramo) en una clase con el período de hoy: el
     * de la clase más el seguro si viaja con menor. Null si la clase no tiene
     * precio.
     */
    public static function forLeg(?int $seatClassId, bool $withChild): ?int
    {
        $period = self::periodFor(today());
        $price = self::classPrice($seatClassId, $period);

        return $price === null ? null : $price + ($withChild ? $period['seguro'] : 0);
    }

    /**
     * Precio del pasaje de un pasajero con sus tramos en "Normal": la suma de
     * sus tramos. Con los dos tramos en la misma clase da lo mismo que antes
     * de las clases.
     */
    public static function forPassage(bool $withChild, bool $isRoundTrip): int
    {
        return (int) self::forLeg(null, $withChild) * ($isRoundTrip ? 2 : 1);
    }

    /**
     * Regla única para repartir el precio de un pasaje entre sus boletos:
     * con dos tramos, la vuelta lleva la mitad en pesos enteros (redondeada
     * hacia abajo) y la ida el resto, así la suma es siempre el pasaje. Un
     * pasaje en pesos enteros nunca deja centavos (15.001 → 7.501 y 7.500):
     * las pantallas de ventas muestran pesos enteros y cada boleto tiene que
     * sumar exacto lo que se ve. Si el pasaje ya traía centavos, quedan en
     * la ida. La usan la venta, la edición y el reparto de los pasajes
     * anteriores.
     *
     * @return list<float> Un monto por tramo, en orden ida y vuelta.
     */
    public static function split(float|int|string $passagePrice, int $legs): array
    {
        $cents = (int) round(((float) $passagePrice) * 100);

        if ($legs < 2) {
            return [(float) ($cents / 100)];
        }

        $return = intdiv(intdiv($cents, 2), 100) * 100;

        return [(float) (($cents - $return) / 100), (float) ($return / 100)];
    }

    /**
     * Precio del pasaje calculado con la fotografía que guardó la venta al
     * abrirse, con sus tramos en "Normal", o null si en esa fotografía el
     * precio fijo estaba apagado (precio a mano). La venta muestra este
     * valor: así lo que ve el vendedor es siempre lo que la emisión va a
     * validar contra la configuración vigente.
     */
    public static function fromSnapshot(?string $snapshot, bool $withChild, bool $isRoundTrip): ?int
    {
        return self::passageFromSnapshot($snapshot, $withChild, $isRoundTrip ? [null, null] : [null]);
    }

    /**
     * Precio de un tramo con la fotografía de la venta: el de su clase más el
     * seguro si viaja con menor. Null si el precio fijo estaba apagado o si
     * la clase no tenía precio.
     */
    public static function legFromSnapshot(?string $snapshot, ?int $seatClassId, bool $withChild): ?int
    {
        $parsed = self::parseSnapshot($snapshot);

        if ($parsed === null || ! $parsed['activo']) {
            return null;
        }

        $price = self::classPrice($seatClassId, $parsed);

        return $price === null ? null : $price + ($withChild ? $parsed['seguro'] : 0);
    }

    /**
     * Precio del pasaje con la fotografía de la venta: la suma de sus tramos,
     * uno por clase (null = "Normal"). Null si algún tramo no tiene precio.
     *
     * @param  list<int|null>  $legClassIds
     */
    public static function passageFromSnapshot(?string $snapshot, bool $withChild, array $legClassIds): ?int
    {
        $total = 0;

        foreach ($legClassIds as $seatClassId) {
            $leg = self::legFromSnapshot($snapshot, $seatClassId, $withChild);

            if ($leg === null) {
                return null;
            }

            $total += $leg;
        }

        return $total;
    }

    /** ¿La fotografía corresponde a una venta con el precio fijo prendido? */
    public static function snapshotIsActive(?string $snapshot): bool
    {
        return str_starts_with((string) $snapshot, '1|');
    }

    /**
     * Lee una fotografía `activo|boleto|seguro` (anterior a las clases) o
     * `activo|boleto|seguro|id:precio,id:precio`. Null si no se puede leer.
     *
     * @return array{activo: bool, boleto: int, seguro: int, clases: array<int, int>}|null
     */
    public static function parseSnapshot(?string $snapshot): ?array
    {
        $parts = explode('|', (string) $snapshot);

        if (! in_array(count($parts), [3, 4], true)
            || ! in_array($parts[0], ['0', '1'], true)
            || ! ctype_digit($parts[1])
            || ! ctype_digit($parts[2])) {
            return null;
        }

        $classes = [];

        foreach (array_filter(explode(',', $parts[3] ?? '')) as $pair) {
            [$id, $price] = array_pad(explode(':', $pair, 2), 2, '');

            if (! ctype_digit($id) || ! ctype_digit($price)) {
                return null;
            }

            $classes[(int) $id] = (int) $price;
        }

        return ['activo' => $parts[0] === '1', 'boleto' => (int) $parts[1], 'seguro' => (int) $parts[2], 'clases' => $classes];
    }

    /**
     * ¿La configuración de precios sigue siendo la que vio el vendedor? Como
     * antes de las clases, el precio fijo prendido o apagado, el precio del
     * boleto y el seguro tienen que coincidir exactos (aunque ningún pasajero
     * los use). Además tiene que coincidir el precio de cada clase que usa la
     * venta; las que no usa no se comparan. Con el precio fijo apagado antes
     * y ahora, los montos no importan.
     *
     * @param  list<int|null>  $usedSeatClassIds  Clases de los tramos de la venta (null = "Normal").
     */
    public static function snapshotMatchesCurrent(?string $snapshot, array $usedSeatClassIds): bool
    {
        $seen = self::parseSnapshot($snapshot);
        $current = self::parseSnapshot(self::snapshot());

        if ($seen === null) {
            return ! $current['activo'];
        }

        if (! $seen['activo'] && ! $current['activo']) {
            return true;
        }

        if ($seen['activo'] !== $current['activo'] || $seen['boleto'] !== $current['boleto'] || $seen['seguro'] !== $current['seguro']) {
            return false;
        }

        foreach (array_unique(array_filter($usedSeatClassIds, fn (?int $id): bool => $id !== null)) as $seatClassId) {
            if (($seen['clases'][$seatClassId] ?? null) !== ($current['clases'][$seatClassId] ?? null)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Cuánto cambia el precio de la ida al agregar (+seguro) o quitar
     * (−seguro) el menor en un tramo, con el seguro del período vigente en
     * la fecha de la venta. Una venta anterior al primer período usa el más
     * antiguo.
     */
    public static function insuranceDelta(bool $hadChild, bool $hasChild, CarbonInterface $saleDate): int
    {
        if ($hadChild === $hasChild) {
            return 0;
        }

        $period = self::periodFor($saleDate) ?? (Setting::precioFijoPeriodos()[0] ?? null);
        $insurance = $period['seguro'] ?? 0;

        return $hasChild ? $insurance : -$insurance;
    }

    /**
     * Cómo se vendió el pasaje, para guardarlo en cada uno de sus boletos:
     * con el precio fijo, el modo "fijo" y el seguro por tramo de hoy (aunque
     * no viaje un menor, por si se agrega después); a mano, el modo "manual"
     * sin seguro. La ida y la vuelta registran siempre lo mismo.
     *
     * @return array{price_mode: string, child_insurance: int|null}
     */
    public static function pricingAttributes(): array
    {
        if (! self::isActive()) {
            return ['price_mode' => Ticket::PRICE_MODE_MANUAL, 'child_insurance' => null];
        }

        return ['price_mode' => Ticket::PRICE_MODE_FIXED, 'child_insurance' => self::childInsurance()];
    }

    /**
     * Cuántos pasajes vendidos antes de registrar el modo de precio dependen
     * del período que va de `$from` (null = sin límite, el período más
     * antiguo también cubre las ventas anteriores) hasta el día anterior a
     * `$until` (null = en adelante). Son los que tomarían el seguro de otro
     * período si se borra este. Solo cuentan las idas vigentes cuya ida o
     * vuelta todavía no viajó o no tiene fecha: editar el menor de un viaje
     * ya hecho es raro, y así el aviso deja de salir solo.
     */
    public static function legacyTicketsDependingOn(?string $from, ?string $until): int
    {
        $timezone = config('app.timezone');
        $start = $from === null ? null : Carbon::parse($from, $timezone)->startOfDay();
        $end = $until === null ? null : Carbon::parse($until, $timezone)->startOfDay();
        $today = today()->format('Y-m-d');

        $inRange = function (Builder $query, string $column) use ($start, $end): void {
            $query
                ->when($start, fn (Builder $q) => $q->where($column, '>=', $start))
                ->when($end, fn (Builder $q) => $q->where($column, '<', $end));
        };

        return Ticket::query()
            ->whereNull('price_mode')
            ->where('is_return_leg', false)
            // Mismo criterio que la edición: la fecha de la venta, o la del
            // boleto si su venta fue eliminada.
            ->where(fn (Builder $query) => $query
                ->whereHas('sale', fn (Builder $sale) => $inRange($sale, 'created_at'))
                ->orWhere(fn (Builder $orphan) => $orphan
                    ->whereDoesntHave('sale')
                    ->where(fn (Builder $q) => $inRange($q, 'tickets.created_at'))))
            ->where(fn (Builder $query) => $query
                ->whereNull('trip_id')
                ->orWhereHas('trip', fn (Builder $trip) => $trip->whereDate('trip_date', '>=', $today))
                ->orWhereExists(fn (QueryBuilder $returnLeg) => $returnLeg
                    ->selectRaw('1')
                    ->from('tickets as return_legs')
                    ->leftJoin('trips as return_trips', 'return_trips.id', '=', 'return_legs.trip_id')
                    ->whereColumn('return_legs.sale_id', 'tickets.sale_id')
                    ->whereColumn('return_legs.passenger_id', 'tickets.passenger_id')
                    ->where('return_legs.is_return_leg', true)
                    ->whereNull('return_legs.deleted_at')
                    ->where(fn (QueryBuilder $q) => $q
                        ->whereNull('return_legs.trip_id')
                        ->orWhereDate('return_trips.trip_date', '>=', $today))))
            ->count();
    }

    /**
     * Fotografía de la configuración vigente (`activo|boleto|seguro|clases`,
     * con las clases como `id:precio` ordenadas por id). La venta la guarda
     * al abrirse y la emisión la compara para detectar que alguien cambió los
     * precios con la venta abierta.
     */
    public static function snapshot(): string
    {
        $classes = collect(self::periodFor(today())['clases'] ?? [])
            ->map(fn (int $price, int $id): string => "{$id}:{$price}")
            ->implode(',');

        return implode('|', [
            self::isActive() ? '1' : '0',
            self::basePrice(),
            self::childInsurance(),
            $classes,
        ]);
    }

    /**
     * Clases sin precio en el período vigente o en alguno futuro (los pasados
     * no cuentan). Es la regla única que usan Parámetros, al guardar los
     * períodos, y el diseñador de asientos, al guardar el plano. Sin período
     * vigente, cuentan todos los futuros.
     *
     * @param  array<int|string, array{desde?: mixed, clases?: mixed}>  $periods
     * @param  list<int>  $seatClassIds
     * @return array<int|string, list<int>> Por cada período (con su clave en `$periods`), los ids de clase sin precio.
     */
    public static function missingClassPrices(array $periods, array $seatClassIds, ?CarbonInterface $today = null): array
    {
        $froms = array_column($periods, 'desde');
        $missing = [];

        foreach ($periods as $key => $period) {
            if (! self::periodRequiresClassPrices($period['desde'] ?? null, $froms, $today)) {
                continue;
            }

            $prices = is_array($period['clases'] ?? null) ? $period['clases'] : [];
            $absent = array_values(array_filter(
                $seatClassIds,
                fn (int $id): bool => ! is_numeric($prices[$id] ?? null) || (int) $prices[$id] < 1,
            ));

            if ($absent !== []) {
                $missing[$key] = $absent;
            }
        }

        return $missing;
    }

    /**
     * ¿Un período tiene que tener precio para las clases en uso? Sí si es el
     * vigente o uno futuro, entre todos los "desde" de la grilla. Los pasados
     * no se exigen: ya no se vende con ellos.
     *
     * @param  list<mixed>  $allFroms  Los "desde" (`Y-m-d`) de todos los períodos.
     */
    public static function periodRequiresClassPrices(mixed $from, array $allFroms, ?CarbonInterface $today = null): bool
    {
        if (! is_string($from) || $from === '') {
            return false;
        }

        $day = ($today ?? today())->copy()->timezone(config('app.timezone'))->format('Y-m-d');
        $currentFrom = collect($allFroms)
            ->filter(fn (mixed $value): bool => is_string($value) && $value !== '' && $value <= $day)
            ->max();

        return $from >= ($currentFrom ?? $day);
    }

    /**
     * Clases de la lista sin precio en los períodos guardados (vigente o
     * futuros). Con el precio fijo apagado, ninguna: la clase es solo
     * informativa.
     *
     * @param  list<int>  $seatClassIds
     * @return list<int>
     */
    public static function classesWithoutPrice(array $seatClassIds): array
    {
        $seatClassIds = array_values(array_unique($seatClassIds));

        if (! self::isActive() || $seatClassIds === []) {
            return [];
        }

        $missing = self::missingClassPrices(Setting::precioFijoPeriodos(), $seatClassIds);

        return array_values(array_unique(array_merge([], ...array_values($missing))));
    }
}
