<?php

namespace App\Support;

use App\Models\Route;
use App\Models\Setting;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Días de servicio (configuración en Configuración > Parametros).
 *
 * Una fecha tiene servicio en una ruta si su día de la semana tiene servicio
 * en esa ruta (sus días configurados o, si nunca se configuraron, los días
 * por defecto), salvo que exista una excepción para esa fecha que aplique a
 * la ruta, que manda. Sin ruta rigen los días por defecto. Una excepción sin rutas aplica a todas;
 * con rutas, solo a esas. Un tramo (origen a destino) tiene servicio si al
 * menos una de las rutas que lo recorren lo tiene.
 *
 * Quien tenga el permiso `tickets.vender_dia_sin_servicio` puede elegir
 * fechas sin servicio en la venta, la reprogramación y la creación de
 * viajes; el panel de clientes nunca lo aplica.
 *
 * Es la única fuente de verdad para los calendarios (disabledDates), los
 * selectores de horario y los controles del servidor, igual que SaleCutoff
 * para la venta fuera de término.
 */
class ServiceDays
{
    public const PERMISSION = 'tickets.vender_dia_sin_servicio';

    /**
     * ¿La fecha tiene servicio? Con ruta, aplican las excepciones para todas
     * las rutas y las de esa ruta; sin ruta, solo las de todas las rutas.
     */
    public static function hasService(CarbonInterface|string $date, ?int $routeId = null): bool
    {
        $date = self::toDate($date);

        return self::evaluate($date, self::exceptionFor($date), Setting::serviceWeekdays(), Setting::routeWeekdays(), $routeId);
    }

    /**
     * ¿Alguna de las rutas tiene servicio en la fecha? Sin rutas (tramo que
     * ninguna ruta recorre, o sin rutas cargadas) rige la regla sin ruta.
     *
     * @param  list<int>|null  $routeIds
     */
    public static function hasServiceForAnyRoute(CarbonInterface|string $date, ?array $routeIds): bool
    {
        $date = self::toDate($date);

        return self::evaluateAny($date, self::exceptionFor($date), Setting::serviceWeekdays(), Setting::routeWeekdays(), $routeIds);
    }

    /**
     * Excepción configurada para la fecha (si hay varias, la última), o null.
     *
     * @return array{date: string, has_service: bool, reason: ?string, route_ids: list<int>}|null
     */
    public static function exceptionFor(CarbonInterface|string $date): ?array
    {
        $key = self::toDate($date)->format('Y-m-d');

        return self::exceptionsByDate()[$key] ?? null;
    }

    /**
     * Rutas activas que recorren el tramo de origen a destino, de los
     * colectivos indicados (sin colectivos, de todos). Sin origen o destino,
     * todas las rutas activas de esos colectivos.
     *
     * @param  list<int>|null  $busIds
     * @return list<int>
     */
    public static function routeIdsForSegment(mixed $originId, mixed $destinationId, ?array $busIds = null): array
    {
        $routes = Route::query()
            ->active()
            ->when(filled($busIds), fn ($query) => $query->whereIn('bus_id', $busIds))
            ->when(filled($originId) && filled($destinationId), fn ($query) => $query
                ->whereHas('stops', fn ($stops) => $stops->where('location_id', $originId))
                ->whereHas('stops', fn ($stops) => $stops->where('location_id', $destinationId))
                ->with('stops'))
            ->orderBy('id')
            ->get();

        if (blank($originId) || blank($destinationId)) {
            return $routes->modelKeys();
        }

        return $routes
            ->filter(function (Route $route) use ($originId, $destinationId): bool {
                $originOrder = $route->stops->firstWhere('location_id', (int) $originId)?->stop_order;
                $destinationOrder = $route->stops->firstWhere('location_id', (int) $destinationId)?->stop_order;

                return $originOrder !== null && $destinationOrder !== null && $originOrder < $destinationOrder;
            })
            ->values()
            ->modelKeys();
    }

    /**
     * Fechas sin servicio entre dos fechas (inclusive), en formato Y-m-d.
     * Con rutas, una fecha queda deshabilitada si ninguna tiene servicio.
     *
     * @param  list<int>|null  $routeIds
     * @return list<string>
     */
    public static function disabledDatesBetween(CarbonInterface $from, CarbonInterface $to, ?array $routeIds = null): array
    {
        $weekdays = Setting::serviceWeekdays();
        $routeWeekdays = Setting::routeWeekdays();
        $exceptions = self::exceptionsByDate();
        $disabled = [];

        for ($day = $from->copy()->startOfDay(); $day->lte($to); $day->addDay()) {
            $key = $day->format('Y-m-d');

            if (! self::evaluateAny($day, $exceptions[$key] ?? null, $weekdays, $routeWeekdays, $routeIds)) {
                $disabled[] = $key;
            }
        }

        return $disabled;
    }

    /**
     * Fechas sin servicio para los calendarios de viaje: el mismo rango que
     * se usaba antes (un año atrás, dos adelante).
     *
     * @param  list<int>|null  $routeIds
     * @return list<string>
     */
    public static function disabledTravelDates(?array $routeIds = null): array
    {
        return self::disabledDatesBetween(Carbon::today()->subYear(), Carbon::today()->addYears(2), $routeIds);
    }

    /**
     * Fechas a deshabilitar en un calendario del panel de administración:
     * ninguna si el usuario tiene el permiso.
     *
     * @param  list<int>|null  $routeIds
     * @return list<string>
     */
    public static function disabledTravelDatesForCurrentUser(?array $routeIds = null): array
    {
        return self::userCanBypass() ? [] : self::disabledTravelDates($routeIds);
    }

    /**
     * El usuario actual tiene el permiso (o bypass de superadmin).
     */
    public static function userCanBypass(): bool
    {
        return auth()->user()?->can(self::PERMISSION) ?? false;
    }

    /**
     * Motivo por el que la fecha no se puede usar en esas rutas, o null si
     * está permitida.
     *
     * @param  bool  $allowBypass  false en el panel de clientes: nunca se aplica el permiso.
     * @param  list<int>|null  $routeIds  rutas evaluadas (la del horario, o las del tramo).
     */
    public static function blockReason(CarbonInterface|string|null $date, bool $allowBypass = true, ?array $routeIds = null): ?string
    {
        if (blank($date) || self::hasServiceForAnyRoute($date, $routeIds)) {
            return null;
        }

        if ($allowBypass && self::userCanBypass()) {
            return null;
        }

        return self::message($date, $routeIds).' Elegí otra fecha.';
    }

    /**
     * Aviso para quien tiene el permiso y elige una fecha sin servicio, o null.
     *
     * @param  list<int>|null  $routeIds
     */
    public static function warning(CarbonInterface|string|null $date, ?array $routeIds = null): ?string
    {
        if (blank($date) || self::hasServiceForAnyRoute($date, $routeIds)) {
            return null;
        }

        return self::message($date, $routeIds).' Se permite por el permiso "Vender en días sin servicio".';
    }

    /**
     * "El 25/12/2026 es un día sin servicio (Navidad)." o, si la excepción
     * es de algunas rutas, "El 24/12/2026 es un día sin servicio para
     * Orán - Salta (Mantenimiento).". El motivo y las rutas solo se
     * muestran si la excepción "sin servicio" aplica a las rutas evaluadas:
     * un día de la semana sin servicio no toma el motivo de otra ruta.
     *
     * @param  list<int>|null  $routeIds
     */
    private static function message(CarbonInterface|string $date, ?array $routeIds): string
    {
        $date = self::toDate($date);
        $exception = self::exceptionFor($date);
        $reason = null;
        $routeNames = [];

        if ($exception !== null && ! $exception['has_service']) {
            if ($exception['route_ids'] === []) {
                $reason = $exception['reason'];
            } else {
                $blockedIds = array_values(array_intersect($exception['route_ids'], $routeIds ?? []));

                if ($blockedIds !== []) {
                    $reason = $exception['reason'];
                    $routeNames = Route::query()->whereKey($blockedIds)->orderBy('name')->pluck('name')->all();
                }
            }
        }

        return sprintf(
            'El %s es un día sin servicio%s%s.',
            $date->format('d/m/Y'),
            $routeNames !== [] ? ' para '.implode(', ', $routeNames) : '',
            filled($reason) ? " ({$reason})" : '',
        );
    }

    /**
     * Servicio de una fecha en una ruta (o sin ruta), con la excepción y los
     * días de la semana ya leídos.
     *
     * @param  array{has_service: bool, route_ids: list<int>}|null  $exception
     * @param  list<int>  $defaultWeekdays
     * @param  array<int, list<int>>  $routeWeekdays
     */
    private static function evaluate(CarbonInterface $date, ?array $exception, array $defaultWeekdays, array $routeWeekdays, ?int $routeId): bool
    {
        $applies = $exception !== null && (
            $exception['route_ids'] === []
            || ($routeId !== null && in_array($routeId, $exception['route_ids'], true))
        );

        return $applies
            ? $exception['has_service']
            : in_array($date->dayOfWeekIso, self::weekdaysFor($routeId, $defaultWeekdays, $routeWeekdays), true);
    }

    /**
     * Días de la semana con servicio de la ruta: los configurados (aunque no
     * tenga ninguno) o, si nunca se configuraron, los días por defecto.
     *
     * @param  list<int>  $defaultWeekdays
     * @param  array<int, list<int>>  $routeWeekdays
     * @return list<int>
     */
    private static function weekdaysFor(?int $routeId, array $defaultWeekdays, array $routeWeekdays): array
    {
        return $routeId !== null && array_key_exists($routeId, $routeWeekdays)
            ? $routeWeekdays[$routeId]
            : $defaultWeekdays;
    }

    /**
     * Servicio de una fecha en al menos una de las rutas.
     *
     * @param  array{has_service: bool, route_ids: list<int>}|null  $exception
     * @param  list<int>  $defaultWeekdays
     * @param  array<int, list<int>>  $routeWeekdays
     * @param  list<int>|null  $routeIds
     */
    private static function evaluateAny(CarbonInterface $date, ?array $exception, array $defaultWeekdays, array $routeWeekdays, ?array $routeIds): bool
    {
        if (blank($routeIds)) {
            return self::evaluate($date, $exception, $defaultWeekdays, $routeWeekdays, null);
        }

        foreach ($routeIds as $routeId) {
            if (self::evaluate($date, $exception, $defaultWeekdays, $routeWeekdays, (int) $routeId)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Excepciones indexadas por fecha; ante fechas repetidas gana la última.
     *
     * @return array<string, array{date: string, has_service: bool, reason: ?string, route_ids: list<int>}>
     */
    private static function exceptionsByDate(): array
    {
        $byDate = [];

        foreach (Setting::serviceExceptions() as $exception) {
            $byDate[self::toDate($exception['date'])->format('Y-m-d')] = $exception;
        }

        return $byDate;
    }

    private static function toDate(CarbonInterface|string $date): CarbonInterface
    {
        return $date instanceof CarbonInterface
            ? $date->copy()->startOfDay()
            : Carbon::parse($date)->startOfDay();
    }
}
