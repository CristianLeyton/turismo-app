<?php

namespace App\Models;

use App\Exceptions\SeatUnavailableException;
use App\Support\SeatConflict;
use App\Support\WhatsAppShare;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Trip extends Model
{
    use SoftDeletes;

    /**
     * Paradas de la lista de pasajeros, memorizadas: la lista, el resumen y
     * la vista las piden varias veces por render.
     *
     * @var Collection<int, array{order: int, location_id: int, name: string}>|null
     */
    private ?Collection $passengerListStopsCache = null;

    protected $fillable = [
        'route_id',        // Agregar esto
        'schedule_id',     // Nuevo
        'bus_id',
        'trip_date',
    ];

    protected $casts = [
        'trip_date' => 'date',
    ];

    public function bus(): BelongsTo
    {
        return $this->belongsTo(Bus::class);
    }

    /**
     * Fecha y hora en que el colectivo SALE de una parada determinada
     * (la parada donde sube el pasajero del tramo que se está vendiendo).
     *
     * Cae a la hora de salida del horario si la parada no tiene hora propia.
     * Devuelve null si falta la fecha del viaje, la ruta o el horario.
     */
    public function departureDateTimeForStop(int $locationId): ?Carbon
    {
        if (! $this->trip_date || ! $this->route || ! $this->schedule) {
            return null;
        }

        $time = $this->route->getDepartureTimeForStop($locationId, $this->schedule)
            ?? $this->schedule->departure_time;

        if (! $time) {
            return null;
        }

        return $this->trip_date->copy()->setTimeFromTimeString($time->format('H:i:s'));
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(Route::class);
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    /**
     * Horario del viaje con las horas especiales de su fecha, si las tiene.
     * Así todo lo que muestra o usa la hora de un viaje toma la correcta. No es
     * un accessor porque Filament dejaría de ver `schedule` como relación.
     *
     * @param  string  $key
     */
    public function getRelationValue($key): mixed
    {
        $value = parent::getRelationValue($key);

        return $key === 'schedule' && $value instanceof Schedule
            ? $value->forDate($this->trip_date)
            : $value;
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    /**
     * Tickets que ocupan asiento
     */
    public function seatedTickets()
    {
        return $this->tickets()->whereNotNull('seat_id');
    }

    /**
     * Tickets activos que ocupan asiento (excluyendo eliminados)
     */
    public function activeSeatedTickets()
    {
        return $this->tickets()->whereNotNull('seat_id')->whereNull('deleted_at');
    }

    /**
     * Saber si el viaje está completo
     */
    public function isFull(): bool
    {
        return $this->activeSeatedTickets()->count() >= $this->bus->seat_count;
    }

    public function availableSeats()
    {
        return Seat::query()
            ->where('bus_id', $this->bus_id)
            ->where('is_active', true)
            ->whereNotIn('id', function ($query) {
                $query->select('seat_id')
                    ->from('tickets')
                    ->where('trip_id', $this->id)
                    ->whereNotNull('seat_id')
                    ->whereNull('deleted_at');
            })
            ->whereNotIn('id', function ($query) {
                $query->select('seat_id')
                    ->from('seat_reservations')
                    ->where('trip_id', $this->id)
                    ->where('expires_at', '>', now());
            });
    }

    public function canAssignSeat(?int $seatId): bool
    {
        if (is_null($seatId)) {
            return true;
        }

        return $this->availableSeats()
            ->where('id', $seatId)
            ->exists();
    }

    /**
     * Verificar y reservar asientos usando bloqueo pesimista para evitar condiciones de carrera
     *
     * @param  array  $seatIds  Array de IDs de asientos a reservar
     * @return array ['success' => bool, 'message' => string, 'failed_seats' => array]
     */
    public function reserveSeatsWithLock(array $seatIds): array
    {
        if (empty($seatIds)) {
            return ['success' => true, 'message' => 'No hay asientos que reservar', 'failed_seats' => []];
        }

        return DB::transaction(function () use ($seatIds) {
            // Bloquear el viaje actual para evitar modificaciones concurrentes
            $lockedTrip = self::where('id', $this->id)->lockForUpdate()->first();

            if (! $lockedTrip) {
                return ['success' => false, 'message' => 'Viaje no encontrado', 'failed_seats' => $seatIds];
            }

            $failedSeats = [];

            // Obtener asientos realmente disponibles (excluyendo ocupados y reservas de otros)
            $sessionId = session()->getId();

            $occupiedSeatIds = \App\Models\Ticket::where('trip_id', $this->id)
                ->whereNotNull('seat_id')
                ->whereNull('deleted_at')
                ->pluck('seat_id')
                ->toArray();

            $reservedByOthersSeatIds = \App\Models\SeatReservation::where('trip_id', $this->id)
                ->where('expires_at', '>', now())
                ->where('user_session_id', '!=', $sessionId)
                ->pluck('seat_id')
                ->toArray();

            $unavailableSeatIds = array_merge($occupiedSeatIds, $reservedByOthersSeatIds);
            $availableSeats = \App\Models\Seat::where('bus_id', $lockedTrip->bus_id)
                ->where('is_active', true)
                ->whereNotIn('id', $unavailableSeatIds)
                ->pluck('id')
                ->toArray();

            foreach ($seatIds as $seatId) {
                if (! in_array($seatId, $availableSeats)) {
                    $failedSeats[] = $seatId;
                }
            }

            if (! empty($failedSeats)) {
                return [
                    'success' => false,
                    'message' => 'Algunos asientos ya no están disponibles',
                    'failed_seats' => $failedSeats,
                ];
            }

            return ['success' => true, 'message' => 'Asientos disponibles', 'failed_seats' => []];
        });
    }

    /**
     * Crear tickets con bloqueo para evitar duplicados. Todo o nada: si algún
     * asiento no está disponible no se crea ningún boleto.
     *
     * @param  array  $ticketsData  Array de datos para crear tickets
     * @return array ['success' => true, 'message' => string, 'tickets' => Collection]
     *
     * @throws SeatUnavailableException
     */
    public function createTicketsWithLock(array $ticketsData): array
    {
        return DB::transaction(function () use ($ticketsData) {
            $createdTickets = collect();
            $failedTickets = [];

            foreach ($ticketsData as $index => $ticketData) {
                try {
                    // Verificar que el asiento esté disponible antes de crear
                    if (isset($ticketData['seat_id'])) {
                        $sessionId = session()->getId();

                        $occupiedSeatIds = \App\Models\Ticket::where('trip_id', $this->id)
                            ->whereNotNull('seat_id')
                            ->whereNull('deleted_at')
                            ->pluck('seat_id')
                            ->toArray();

                        $reservedByOthersSeatIds = \App\Models\SeatReservation::where('trip_id', $this->id)
                            ->where('expires_at', '>', now())
                            ->where('user_session_id', '!=', $sessionId)
                            ->pluck('seat_id')
                            ->toArray();

                        $unavailableSeatIds = array_merge($occupiedSeatIds, $reservedByOthersSeatIds);

                        if (in_array($ticketData['seat_id'], $unavailableSeatIds)) {
                            $failedTickets[] = [
                                'index' => $index,
                                'seat_id' => $ticketData['seat_id'],
                                'error' => 'Asiento ya no disponible',
                            ];

                            continue;
                        }
                    }

                    $ticket = $this->tickets()->create($ticketData);
                    $createdTickets->push($ticket);
                } catch (\Illuminate\Database\QueryException $e) {
                    // Otro boleto vigente ya ocupa el asiento (índice único).
                    if (SeatConflict::isActiveSeatViolation($e)) {
                        $failedTickets[] = [
                            'index' => $index,
                            'seat_id' => $ticketData['seat_id'] ?? null,
                            'error' => 'Asiento acaba de ser vendido por otro usuario',
                        ];
                    } else {
                        // Re-lanzar otros errores de base de datos
                        throw $e;
                    }
                }
            }

            // Todo o nada: si algún asiento falló, se revierte la transacción
            // (y la de la emisión que la contiene) sin dejar boletos parciales.
            if (! empty($failedTickets)) {
                throw SeatUnavailableException::forSeatIds(array_column($failedTickets, 'seat_id'));
            }

            return [
                'success' => true,
                'message' => 'Todos los tickets fueron creados exitosamente',
                'tickets' => $createdTickets,
                'failed_tickets' => [],
            ];
        });
    }

    /**
     * Asientos libres para una sesión, con la misma regla que la reserva:
     * activos del colectivo, sin boleto vigente y sin reserva vigente de otra
     * sesión. Las reservas propias y las vencidas cuentan como libres.
     */
    public function availableSeatsCountForSession(string $sessionId): int
    {
        return Seat::query()
            ->where('bus_id', $this->bus_id)
            ->where('is_active', true)
            ->whereNotIn('id', function ($query) {
                $query->select('seat_id')
                    ->from('tickets')
                    ->where('trip_id', $this->id)
                    ->whereNotNull('seat_id')
                    ->whereNull('deleted_at');
            })
            ->whereNotIn('id', function ($query) use ($sessionId) {
                $query->select('seat_id')
                    ->from('seat_reservations')
                    ->where('trip_id', $this->id)
                    ->where('expires_at', '>', now())
                    ->where('user_session_id', '!=', $sessionId);
            })
            ->count();
    }

    public function remainingSeats(): int
    {
        return max(
            0,
            $this->bus->seat_count - $this->occupiedSeatsCount()
        );
    }

    public function occupiedSeatsCount(): int
    {
        return $this->tickets()
            ->whereNotNull('seat_id')
            ->whereNull('deleted_at')
            ->count();
    }

    public function getDepartureTimeAttribute($value)
    {
        if ($this->schedule && $this->schedule->departure_time) {
            return $this->schedule->departure_time;
        }

        return $value;
    }

    /**
     * Obtener hora de llegada (del schedule si existe, sino del campo)
     */
    public function getArrivalTimeAttribute($value)
    {
        if ($this->schedule && $this->schedule->arrival_time) {
            return $this->schedule->arrival_time;
        }

        return $value;
    }

    /**
     * Buscar o crear un viaje para el schedule y fecha dados
     * También valida que el viaje sea válido para el segmento origen-destino
     *
     * @param  string  $tripDate  Fecha en formato Y-m-d
     * @return array ['trip' => Trip|null, 'available_seats' => int, 'has_enough_seats' => bool, 'message' => string]
     */
    public static function findOrCreateForBooking(
        int $scheduleId,
        string $tripDate,
        int $originLocationId,
        int $destinationLocationId
    ): array {
        $schedule = Schedule::findOrFail($scheduleId);
        $route = $schedule->route;

        // Validar que el segmento origen-destino sea válido para esta ruta
        if (! $route->isValidSegment($originLocationId, $destinationLocationId)) {
            return [
                'trip' => null,
                'available_seats' => 0,
                'has_enough_seats' => false,
                'message' => 'El segmento origen-destino no es válido para esta ruta.',
            ];
        }

        // Buscar viaje existente
        $trip = self::query()
            ->whereDate('trip_date', $tripDate)
            ->where('schedule_id', $scheduleId)
            ->first();

        // Solo bloquear nuevas ventas; viajes ya creados siguen operativos
        if (! $trip && (! $route->is_active || ! $schedule->is_active)) {
            return [
                'trip' => null,
                'available_seats' => 0,
                'has_enough_seats' => false,
                'message' => 'Esta ruta u horario no está disponible para nuevas ventas.',
            ];
        }

        // Si no existe, crearlo
        if (! $trip) {
            // Preferir el colectivo asignado a la ruta; si no, usar uno de un viaje previo de la ruta; si no, el primer bus disponible
            $busId = $route->bus_id;

            if (! $busId) {
                $busId = $route->trips()
                    ->whereNotNull('bus_id')
                    ->value('bus_id');
            }

            if (! $busId) {
                $bus = \App\Models\Bus::query()
                    ->where('seat_count', '>', 0)
                    ->first();

                if (! $bus) {
                    return [
                        'trip' => null,
                        'available_seats' => 0,
                        'has_enough_seats' => false,
                        'message' => 'No hay colectivos disponibles en el sistema.',
                    ];
                }

                $busId = $bus->id;
            }

            $trip = self::create([
                'route_id' => $route->id,
                'schedule_id' => $scheduleId,
                'bus_id' => $busId,
                'trip_date' => $tripDate,
            ]);
        }

        $availableSeats = $trip->remainingSeats();

        return [
            'trip' => $trip,
            'available_seats' => $availableSeats,
            'has_enough_seats' => true, // Se validará después según pasajeros requeridos
            'message' => $availableSeats > 0
                ? "Viaje encontrado. Asientos disponibles: {$availableSeats}"
                : 'Viaje encontrado pero no hay asientos disponibles.',
        ];
    }

    /**
     * Obtener todos los asientos del bus organizados por piso para el layout visual
     * Si no tienen row/column configurados, los infiere automáticamente
     *
     * @return array ['floor_1' => [...], 'floor_2' => [...], ...]
     */
    public function getSeatsLayout(): array
    {
        if (! $this->bus) {
            return [];
        }

        // Obtener IDs de asientos ocupados en este viaje
        $occupiedSeatIds = $this->tickets()
            ->whereNotNull('seat_id')
            ->whereNull('deleted_at')
            ->pluck('seat_id')
            ->toArray();

        // Obtener todos los asientos del bus activos, ordenados por piso y número
        $allSeats = Seat::query()
            ->where('bus_id', $this->bus_id)
            ->where('is_active', true)
            ->with('seatClass')
            ->orderBy('floor')
            ->orderBy('seat_number')
            ->get();

        // Agrupar por piso
        $layout = [];

        foreach ($allSeats as $seat) {
            $floor = $seat->floor ?? '1';
            $floorKey = 'floor_'.$floor;

            if (! isset($layout[$floorKey])) {
                $layout[$floorKey] = [];
            }

            // Si no tiene row/column configurados, inferirlos basándose en el número de asiento
            // Asumimos 4 columnas por fila (2 a cada lado del pasillo) como layout estándar
            $row = $seat->row;
            $column = $seat->column;

            if ($row === null || $column === null) {
                // Inferir posición: asumimos layout estándar de 4 columnas (2-2)
                // Primero piso: asientos 1-48, segundo piso: asientos 49-60
                $seatNum = $seat->seat_number;
                $seatsPerRow = 4; // 2 izquierda, pasillo, 2 derecha

                // Calcular fila y columna inferidas
                $inferredRow = (int) ceil(($seatNum - 1) / $seatsPerRow);
                $positionInRow = (($seatNum - 1) % $seatsPerRow) + 1;

                // Mapear posición a columna: 1,2 -> left (0,1), 3,4 -> right (2,3)
                if ($positionInRow <= 2) {
                    $inferredColumn = $positionInRow - 1; // 0, 1
                    $inferredPosition = 'left';
                } else {
                    $inferredColumn = $positionInRow - 1; // 2, 3
                    $inferredPosition = 'right';
                }

                $row = $row ?? $inferredRow;
                $column = $column ?? $inferredColumn;
                $position = $seat->position ?? $inferredPosition;
            } else {
                $position = $seat->position ?? 'normal';
            }

            $layout[$floorKey][] = [
                'id' => $seat->id,
                'seat_number' => $seat->seat_number,
                'row' => $row ?? 0,
                'column' => $column ?? 0,
                'position' => $position ?? 'normal',
                'is_occupied' => in_array($seat->id, $occupiedSeatIds),
                'is_available' => ! in_array($seat->id, $occupiedSeatIds),
                // Clase del asiento (null = "Normal"), para marcarla en el selector.
                'seat_class_id' => $seat->seat_class_id,
                'seat_class_name' => $seat->seatClass?->name,
                'seat_class_color' => $seat->seatClass?->color,
            ];
        }

        return $layout;
    }

    /**
     * Obtener áreas especiales del layout del bus organizadas por piso
     *
     * @return array ['floor_1' => [...], 'floor_2' => [...], ...]
     */
    public function getLayoutAreas(): array
    {
        if (! $this->bus) {
            return [];
        }

        $areas = $this->bus->layoutAreas()->get();
        $layoutAreas = [];

        foreach ($areas as $area) {
            $floor = $area->floor ?? '1';
            $floorKey = 'floor_'.$floor;

            if (! isset($layoutAreas[$floorKey])) {
                $layoutAreas[$floorKey] = [];
            }

            $layoutAreas[$floorKey][] = [
                'id' => $area->id,
                'area_type' => $area->area_type,
                'label' => $area->label ?? strtoupper($area->area_type),
                'row_start' => $area->row_start,
                'row_end' => $area->row_end,
                'column_start' => $area->column_start,
                'column_end' => $area->column_end,
                'span_rows' => $area->span_rows ?? 1,
                'span_columns' => $area->span_columns ?? 1,
            ];
        }

        return $layoutAreas;
    }

    /**
     * Obtener información completa del layout para el selector de asientos
     */
    public function getFullLayoutData(): array
    {
        return [
            'bus_id' => $this->bus_id,
            'bus_name' => $this->bus?->name ?? 'N/A',
            'floors' => $this->bus?->floors ?? 1,
            'seats' => $this->getSeatsLayout(),
            'areas' => $this->getLayoutAreas(),
            'total_seats' => $this->bus?->seat_count ?? 0,
            'available_seats' => $this->remainingSeats(),
            'occupied_seats' => $this->occupiedSeatsCount(),
        ];
    }

    /**
     * Obtener total de pasajeros (incluyendo menores)
     */
    public function getTotalPassengersAttribute(): int
    {
        $total = $this->tickets()->count();

        // Sumar menores adicionales
        $childrenCount = $this->tickets()->where('travels_with_child', true)->count();

        // Sumar mascotas adicionales
        $petsCount = $this->tickets()->where('travels_with_pets', true)->sum('pet_count');

        return $total + $childrenCount + $petsCount;
    }

    /**
     * Obtener tickets con toda la información para la vista de detalles
     */
    public function getTicketsWithDetails()
    {
        return $this->tickets()
            ->with(['passenger', 'seat', 'origin', 'destination', 'sale'])
            ->get()
            ->map(function ($ticket) {
                return [
                    'id' => $ticket->id,
                    'passenger_name' => $ticket->passenger?->full_name ?? 'N/A',
                    'passenger_dni' => $ticket->passenger?->dni ?? 'N/A',
                    'seat_number' => $ticket->seat?->seat_number ?? 'N/A',
                    'travels_with_child' => $ticket->travels_with_child,
                    'travels_with_pets' => $ticket->travels_with_pets,
                    'pet_names' => $ticket->pet_names,
                    'pet_count' => $ticket->pet_count,
                    'origin' => $ticket->origin?->name ?? 'N/A',
                    'destination' => $ticket->destination?->name ?? 'N/A',
                    'route' => $this->route?->name ?? 'N/A',
                    'is_round_trip' => $ticket->is_round_trip,
                    'trip_date' => $this->trip_date?->format('d/m/Y') ?? 'N/A',
                    'departure_time' => ($ticket->getBoardingDepartureTime($this) ?? $this->departure_time)?->format('H:i') ?? 'N/A',
                    'arrival_time' => ($ticket->getBoardingArrivalTime($this) ?? $this->arrival_time)?->format('H:i') ?? 'N/A',
                    'bus_name' => $this->bus?->name ?? 'N/A',
                    'price' => $ticket->price,
                    'created_at' => $ticket->created_at?->format('d/m/Y H:i') ?? 'N/A',
                ];
            });
    }

    /**
     * Paradas vigentes del recorrido, numeradas por su posición (1..n) y no
     * por el stop_order crudo, que puede tener huecos tras eliminar paradas.
     * Las paradas eliminadas no cuentan: sus pasajeros van "fuera del recorrido".
     *
     * @return Collection<int, array{order: int, location_id: int, name: string}>
     */
    public function passengerListStops(): Collection
    {
        if ($this->passengerListStopsCache !== null) {
            return $this->passengerListStopsCache;
        }

        $stops = $this->route
            ? $this->route->stops()->with('location')->get()
            : collect();

        return $this->passengerListStopsCache = $stops
            ->unique('location_id')
            ->values()
            ->map(fn (RouteStop $stop, int $index): array => [
                'order' => $index + 1,
                'location_id' => (int) $stop->location_id,
                'name' => $stop->location?->name ?? 'Parada',
            ]);
    }

    /**
     * Todos los pasajeros del viaje (adultos, menores y mascotas) en filas
     * planas, para el modal, el PDF y el Excel. Orden: parada de subida según
     * el recorrido (los de origen fuera del recorrido al final), asiento como
     * número y N° de boleto; los acompañantes van debajo de su titular.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function getPassengersWithDetails(): Collection
    {
        $stopOrders = $this->passengerListStops()->pluck('order', 'location_id');

        $sortKey = fn (Ticket $ticket): array => [
            $stopOrders->has($ticket->origin_location_id) ? 0 : 1,
            $stopOrders->get($ticket->origin_location_id, 0),
            is_numeric($ticket->seat?->seat_number) ? (int) $ticket->seat->seat_number : PHP_INT_MAX,
            (string) $ticket->seat?->seat_number,
            $ticket->id,
        ];

        $passengers = collect();

        // Se ordena en PHP: evita SQL que cambia según el motor y un viaje
        // tiene como mucho tantos boletos como asientos el colectivo.
        $this->tickets()
            ->with(['passenger.children', 'seat', 'origin', 'destination'])
            ->get()
            ->sort(fn (Ticket $a, Ticket $b): int => $sortKey($a) <=> $sortKey($b))
            ->each(function (Ticket $ticket) use ($passengers, $stopOrders): void {
                $common = [
                    'origin' => $ticket->origin?->name ?? 'N/A',
                    'destination' => $ticket->destination?->name ?? 'N/A',
                    'origin_location_id' => $ticket->origin_location_id,
                    'destination_location_id' => $ticket->destination_location_id,
                    'origin_order' => $stopOrders->get($ticket->origin_location_id),
                    'destination_order' => $stopOrders->get($ticket->destination_location_id),
                    'ticket_id' => $ticket->id,
                    'is_round_trip' => $ticket->is_round_trip,
                ];

                $children = $ticket->travels_with_child && $ticket->passenger
                    ? $ticket->passenger->children
                    : collect();
                $hasPets = $ticket->travels_with_pets && $ticket->pet_count > 0;

                $companions = $children
                    ->map(fn (Passenger $child): array => ['type' => 'child', 'name' => $child->full_name])
                    ->values()
                    ->all();

                if ($hasPets) {
                    $companions[] = ['type' => 'pet', 'name' => $ticket->pet_names ?? 'Mascota', 'count' => (int) $ticket->pet_count];
                }

                if ($ticket->passenger) {
                    $passengers->push([
                        'type' => 'adult',
                        'name' => $ticket->passenger->full_name,
                        'dni' => $ticket->passenger->dni ?? 'N/A',
                        'phone' => $ticket->passenger->phone_number ?? 'N/A',
                        'phone_e164' => WhatsAppShare::normalizePhone($ticket->passenger->phone_number),
                        'seat_number' => $ticket->seat?->seat_number ?? 'N/A',
                        // Clase registrada para mostrar al lado del asiento ("14 · Planta baja").
                        'seat_class' => $ticket->seatClassLabel(),
                        'price' => $ticket->price,
                        // Solo en la fila del adulto: el menor y la mascota
                        // son del mismo boleto y no la repiten.
                        'observation' => $ticket->observation,
                        'companions' => $companions,
                        'travels_with' => self::travelsWithLabel($companions),
                        'search' => self::searchText([$ticket->passenger->full_name, $ticket->passenger->dni, $ticket->seat?->seat_number, $ticket->id]),
                        ...$common,
                    ]);
                }

                $children->each(function (Passenger $child) use ($passengers, $ticket, $common): void {
                    $passengers->push([
                        'type' => 'child',
                        'name' => $child->full_name,
                        'dni' => $child->dni ?? 'N/A',
                        'phone' => $child->phone_number ?? 'N/A',
                        'phone_e164' => WhatsAppShare::normalizePhone($child->phone_number),
                        'seat_number' => 'Acompañante',
                        'price' => 0, // Los menores no pagan
                        'parent_name' => $ticket->passenger->full_name,
                        'search' => self::searchText([$child->full_name, $child->dni, $ticket->id]),
                        ...$common,
                    ]);
                });

                if ($hasPets) {
                    $passengers->push([
                        'type' => 'pet',
                        'name' => $ticket->pet_names ?? 'Mascota',
                        'dni' => 'N/A',
                        'phone' => 'N/A',
                        'phone_e164' => '',
                        'seat_number' => 'Acompañante',
                        'price' => 0, // Las mascotas no pagan
                        'parent_name' => $ticket->passenger?->full_name,
                        'pet_count' => $ticket->pet_count,
                        'pet_names' => $ticket->pet_names,
                        'search' => self::searchText([$ticket->pet_names, $ticket->id]),
                        ...$common,
                    ]);
                }
            });

        return $passengers->values();
    }

    /**
     * Texto "Viaja con" del titular: "Gómez Tomás (menor), Firulais (mascota)".
     *
     * @param  list<array{type: string, name: string, count?: int}>  $companions
     */
    private static function travelsWithLabel(array $companions): ?string
    {
        if ($companions === []) {
            return null;
        }

        return collect($companions)
            ->map(function (array $companion): string {
                if ($companion['type'] === 'child') {
                    return "{$companion['name']} (menor)";
                }

                $count = $companion['count'] ?? 1;

                return $count > 1
                    ? "{$companion['name']} ({$count} mascotas)"
                    : "{$companion['name']} (mascota)";
            })
            ->implode(', ');
    }

    /**
     * Texto en minúsculas, sin tildes y con espacios simples para el buscador
     * del modal (hay nombres cargados con espacios dobles).
     *
     * @param  list<string|int|null>  $values
     */
    private static function searchText(array $values): string
    {
        return Str::squish(Str::lower(Str::ascii(collect($values)->filter(fn ($value): bool => filled($value))->implode(' '))));
    }
}
