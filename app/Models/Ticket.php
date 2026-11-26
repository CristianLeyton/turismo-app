<?php

namespace App\Models;

use App\Models\Concerns\HasShareToken;
use Carbon\Carbon;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class Ticket extends Model
{
    use HasShareToken;
    use SoftDeletes;

    /** @var Collection<int, TicketEdit>|null */
    private ?Collection $visibleEditsCache = null;

    protected $fillable = [
        'sale_id',
        'trip_id',
        'return_trip_id',
        'passenger_id',
        'seat_id',
        'bus_id',
        'is_round_trip',
        'is_return_leg',
        'travels_with_child',
        'travels_with_pets',
        'pet_names',
        'pet_count',
        'observation',
        'price',
        'price_mode',
        'child_insurance',
        'seat_class_id',
        'seat_class_name',
        'seat_class_price',
        'payment_method',
        'origin_location_id',
        'destination_location_id',
        'deleted_by',
        'deletion_reason',
        'share_token',
    ];

    protected $casts = [
        'is_round_trip' => 'boolean',
        'is_return_leg' => 'boolean',
        'travels_with_child' => 'boolean',
        'travels_with_pets' => 'boolean',
        'child_insurance' => 'integer',
        'seat_class_price' => 'integer',
    ];

    /** Boleto de ida vendido con el precio fijo: guarda el seguro de ese día. */
    public const PRICE_MODE_FIXED = 'fixed';

    /** Boleto de ida vendido con el precio cargado a mano. */
    public const PRICE_MODE_MANUAL = 'manual';

    /** Largo máximo de la observación interna del boleto (como un tweet). */
    public const MAX_OBSERVATION_LENGTH = 280;

    /**
     * Normaliza una observación: recorta espacios y convierte el vacío en null,
     * para que la venta, la edición y el historial comparen igual.
     */
    public static function normalizeObservation(mixed $value): ?string
    {
        $text = trim((string) ($value ?? ''));

        return $text === '' ? null : $text;
    }

    /**
     * Observación interna: nunca se muestra al pasajero (PDF, link público ni
     * panel de clientes).
     */
    protected function observation(): Attribute
    {
        return Attribute::make(
            set: fn (mixed $value): ?string => self::normalizeObservation($value),
        );
    }

    public function getCompanionTypeAttribute()
    {
        if ($this->travels_with_child) {
            return 'Menor';
        } elseif ($this->travels_with_pets) {
            return 'Mascota';
        }

        return 'No';
    }

    protected static function boot()
    {
        parent::boot();

        static::deleting(function ($ticket) {
            if (Auth::check()) {
                $ticket->deleted_by = Auth::id();
                $ticket->save();
            }
        });
    }

    protected static function booted(): void
    {
        // `is_return_leg` es la única fuente de verdad del tramo de vuelta.
        // Si quien crea el boleto no la indicó, se completa con la convención
        // histórica (diferido + sin viaje de vuelta + precio 0). Una marca
        // explícita (también `false`) nunca se pisa: una ida a precio 0 sigue
        // siendo ida.
        static::creating(function (Ticket $ticket): void {
            if (
                ! array_key_exists('is_return_leg', $ticket->getAttributes())
                && (bool) $ticket->is_round_trip
                && is_null($ticket->return_trip_id)
                && (float) ($ticket->price ?? 0) === 0.0
            ) {
                $ticket->is_return_leg = true;
            }
        });
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function returnTrip(): BelongsTo
    {
        return $this->belongsTo(Trip::class, 'return_trip_id');
    }

    public function passenger(): BelongsTo
    {
        return $this->belongsTo(Passenger::class);
    }

    public function seat(): BelongsTo
    {
        return $this->belongsTo(Seat::class);
    }

    /**
     * Clase del catálogo con la que se emitió. Puede quedar null aunque el
     * boleto tenga clase registrada: "Normal" no es una fila y una clase
     * borrada deja el id en null. Lo que vale es `seat_class_name`.
     */
    public function seatClass(): BelongsTo
    {
        return $this->belongsTo(SeatClass::class);
    }

    /** ¿Se emitió con una clase registrada (incluida "Normal")? */
    public function hasRegisteredSeatClass(): bool
    {
        return $this->seat_class_name !== null;
    }

    /**
     * Clase para mostrar al lado del asiento en las vistas internas: la
     * registrada, salvo "Normal" (es la de siempre y no se nombra). Null en
     * los boletos sin clase registrada. El PDF del boleto no la muestra.
     */
    public function seatClassLabel(): ?string
    {
        return $this->hasRegisteredSeatClass() && $this->seat_class_name !== SeatClass::BASE_NAME
            ? $this->seat_class_name
            : null;
    }

    /**
     * Asiento con su clase para las vistas internas, por ejemplo
     * "14 · Planta baja", o solo "14" sin clase para mostrar.
     */
    public static function seatWithClass(mixed $seatNumber, ?string $classLabel): string
    {
        return $classLabel === null ? (string) $seatNumber : "{$seatNumber} · {$classLabel}";
    }

    /**
     * Clase a la que queda atado el boleto al cambiar de asiento: "normal",
     * el id de su clase, o null si se mueve a cualquier asiento. Solo se ata
     * un boleto "fijo" con clase registrada: los vendidos antes de las
     * clases, en un colectivo sin clases o a mano se mueven libres, igual que
     * uno cuya clase se borró del catálogo (ya no tiene asientos).
     */
    public function seatClassRestriction(): ?string
    {
        if ($this->price_mode !== self::PRICE_MODE_FIXED || ! $this->hasRegisteredSeatClass()) {
            return null;
        }

        if ($this->seat_class_id !== null) {
            return (string) $this->seat_class_id;
        }

        return $this->seat_class_name === SeatClass::BASE_NAME ? 'normal' : null;
    }

    public function returnSeat(): BelongsTo
    {
        return $this->belongsTo(Seat::class, 'return_seat_id');
    }

    /**
     * ¿El boleto fue vendido sin fecha/horario (viaje pendiente)?
     * El permiso `tickets.vender_sin_fecha` permite crearlos; la fecha y el
     * asiento se asignan después vía reprogramación (tickets.reschedule).
     */
    public function isPendingDate(): bool
    {
        return $this->trip_id === null;
    }

    /**
     * ¿Este boleto representa el tramo de vuelta de un diferido?
     * Solo la marca explícita lo decide: el precio no interviene (una ida a
     * precio 0 sigue siendo ida).
     */
    public function isReturnLeg(): bool
    {
        return (bool) $this->is_return_leg;
    }

    /**
     * ¿Este boleto pertenece a una venta diferida (ida y vuelta)?
     * La venta solo de ida guarda `is_round_trip = false`.
     */
    public function isPartOfRoundTrip(): bool
    {
        return (bool) $this->is_round_trip || (bool) $this->is_return_leg;
    }

    /**
     * ¿Ocupa asiento?
     */
    public function occupiesSeat(): bool
    {
        return ! is_null($this->seat_id);
    }

    public function origin(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'origin_location_id');
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'destination_location_id');
    }

    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /**
     * Historial de reprogramaciones de este boleto (una fila por tramo movido).
     */
    public function dateChanges(): HasMany
    {
        return $this->hasMany(TicketDateChange::class);
    }

    /**
     * Historial de ediciones de datos de este boleto (correcciones de venta
     * vía permiso tickets.edit, una fila por campo cambiado).
     */
    public function edits(): HasMany
    {
        return $this->hasMany(TicketEdit::class)->orderBy('created_at');
    }

    /**
     * Ediciones del historial de este boleto: las propias y las de datos del
     * pasajero hechas desde su boleto hermano (ver TicketEdit::visibleFor()).
     * Memorizadas: el detalle las pide varias veces por render.
     *
     * @return Collection<int, TicketEdit>
     */
    public function visibleEdits(): Collection
    {
        return $this->visibleEditsCache ??= TicketEdit::visibleFor($this);
    }

    /**
     * Solo boletos con al menos una edición visible; `$constraint` filtra
     * sobre la misma edición (tabla `visible_edits`).
     *
     * Una edición es visible si es propia o es un dato del pasajero editado
     * desde su ida o su vuelta. La conversión de precio cuenta solo si el
     * boleto tiene además otra edición visible.
     *
     * @param  Builder<Ticket>  $query
     * @param  (Closure(QueryBuilder): mixed)|null  $constraint
     * @return Builder<Ticket>
     */
    public function scopeWithVisibleEdits(Builder $query, ?Closure $constraint = null): Builder
    {
        $constrained = function (QueryBuilder $edits) use ($constraint): QueryBuilder {
            if ($constraint) {
                $constraint($edits);
            }

            return $edits;
        };

        return $query->where(function (Builder $visible) use ($constraint, $constrained): void {
            $visible
                ->whereExists($constrained(TicketEdit::ownRealForOuterTicket()))
                ->orWhereExists($constrained(TicketEdit::sharedForOuterTicket()));

            // Sin condiciones, la conversión no agrega boletos: solo es
            // visible donde ya hay otra edición.
            if ($constraint) {
                $visible->orWhere(fn (Builder $split): Builder => $split
                    ->whereExists($constrained(TicketEdit::ownPriceSplitForOuterTicket()))
                    ->where(fn (Builder $real): Builder => $real
                        ->whereExists(TicketEdit::ownRealForOuterTicket())
                        ->orWhereExists(TicketEdit::sharedForOuterTicket())));
            }
        });
    }

    /**
     * Agrega, calculadas en la misma consulta de la lista, las fechas que
     * forman la "Última actividad": `last_own_edit_at` (última edición propia
     * sin la conversión), `last_shared_edit_at` (último dato del pasajero
     * editado desde su ida o su vuelta) y `last_date_change_at` (última
     * reprogramación). Cada una es null si no hay.
     *
     * @param  Builder<Ticket>  $query
     * @return Builder<Ticket>
     */
    public function scopeWithLastActivity(Builder $query): Builder
    {
        if ($query->getQuery()->columns === null) {
            $query->select('tickets.*');
        }

        return $query
            ->selectSub(TicketEdit::ownRealForOuterTicket()->selectRaw('MAX(visible_edits.created_at)'), 'last_own_edit_at')
            ->selectSub(TicketEdit::sharedForOuterTicket()->selectRaw('MAX(visible_edits.created_at)'), 'last_shared_edit_at')
            ->selectSub(
                TicketDateChange::query()
                    ->selectRaw('MAX(ticket_date_changes.created_at)')
                    ->whereColumn('ticket_date_changes.ticket_id', 'tickets.id')
                    ->toBase(),
                'last_date_change_at',
            );
    }

    /**
     * Ordena por la "Última actividad" que calcula withLastActivity(): la
     * mayor entre la eliminación, la última reprogramación y la última
     * edición visible. Compara los alias ya calculados, así cada subconsulta
     * corre una sola vez por boleto.
     *
     * "Mayor de varias fechas" con CASE: GREATEST no existe en SQLite y MAX
     * con varios argumentos no existe en MySQL.
     *
     * @param  Builder<Ticket>  $query
     * @return Builder<Ticket>
     */
    public function scopeOrderByLastActivity(Builder $query, string $direction = 'desc'): Builder
    {
        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';

        $dates = array_map(
            fn (string $column): string => "COALESCE({$column}, '1970-01-01 00:00:00')",
            ['tickets.deleted_at', 'last_date_change_at', 'last_own_edit_at', 'last_shared_edit_at'],
        );

        $cases = [];
        foreach (array_slice($dates, 0, -1) as $index => $date) {
            $rest = array_slice($dates, $index + 1);
            $conditions = implode(' AND ', array_map(fn (string $other): string => "{$date} >= {$other}", $rest));
            $cases[] = "WHEN {$conditions} THEN {$date}";
        }

        return $query->orderByRaw('CASE '.implode(' ', $cases).' ELSE '.end($dates)." END {$direction}");
    }

    /**
     * Fecha de la última edición visible del boleto, sin contar la conversión
     * de precio. Si la consulta trajo las fechas de withLastActivity() las
     * usa; si no, las calcula. null si no tiene ediciones visibles.
     */
    public function lastVisibleEditAt(): ?\Illuminate\Support\Carbon
    {
        $attributes = $this->getAttributes();

        if (array_key_exists('last_own_edit_at', $attributes) || array_key_exists('last_shared_edit_at', $attributes)) {
            return collect([$attributes['last_own_edit_at'] ?? null, $attributes['last_shared_edit_at'] ?? null])
                ->filter()
                ->map(fn (mixed $value): \Illuminate\Support\Carbon => \Illuminate\Support\Carbon::parse($value))
                ->max();
        }

        return $this->visibleEdits()
            ->reject(fn (TicketEdit $edit): bool => $edit->isPriceSplit())
            ->max('created_at');
    }

    /**
     * Fecha de la última actividad registrada del boleto: eliminación,
     * reprogramación o edición visible (sin la conversión de precio).
     */
    public function getUltimaActividadAttribute(): ?\Illuminate\Support\Carbon
    {
        $dates = collect([
            $this->deleted_at,
            $this->dateChanges->max('created_at'),
            $this->lastVisibleEditAt(),
        ])->filter()->map(fn (mixed $value): \Illuminate\Support\Carbon => \Illuminate\Support\Carbon::parse($value));

        return $dates->isEmpty() ? null : $dates->max();
    }

    /**
     * ¿El boleto fue reprogramado alguna vez?
     */
    public function wasRescheduled(): bool
    {
        return $this->dateChanges()->exists();
    }

    /**
     * ¿El tramo de vuelta de este boleto fue reprogramado alguna vez?
     * Las filas leg=return viven bajo el ticket de vuelta (registro hermano de la
     * misma venta y pasajero), así que se buscan allí.
     */
    public function wasReturnLegRescheduled(): bool
    {
        return TicketDateChange::query()
            ->where('leg', TicketDateChange::LEG_RETURN)
            ->whereHas('ticket', fn ($q) => $q
                ->where('sale_id', $this->sale_id)
                ->where('passenger_id', $this->passenger_id))
            ->exists();
    }

    /**
     * Boletos vigentes del pasaje de este boleto: él mismo y, si existe, su
     * otro tramo (misma venta y pasajero), ordenados ida primero. Solo ida,
     * con el otro tramo eliminado o con datos irregulares (más de dos boletos
     * del pasajero en la venta, o dos que no son una ida y una vuelta), es
     * solo este boleto: así nunca se reparte precio ni método de pago entre
     * boletos que no forman un pasaje. Es la unidad con la que se editan el
     * precio y el método de pago.
     *
     * @return Collection<int, self>
     */
    public function passageTickets(): Collection
    {
        $alone = new Collection([$this]);

        if ($this->sale_id === null || ! $this->isPartOfRoundTrip()) {
            return $alone;
        }

        $tickets = self::query()
            ->where('sale_id', $this->sale_id)
            ->where('passenger_id', $this->passenger_id)
            ->orderBy('is_return_leg')
            ->orderBy('id')
            ->get();

        $isPair = $tickets->count() === 2
            && $tickets->filter(fn (self $ticket): bool => $ticket->isReturnLeg())->count() === 1
            && $tickets->contains(fn (self $ticket): bool => $ticket->is($this));

        return $isPair ? $tickets : $alone;
    }

    /**
     * Boleto de ida hermano de este tramo de vuelta (misma venta y pasajero),
     * para identificar la vuelta ("Vuelta de N°X"). Null si no hay hermano
     * (dato reparado o borrado).
     */
    public function roundTripOutboundTicket(): ?self
    {
        return self::query()
            ->where('sale_id', $this->sale_id)
            ->where('passenger_id', $this->passenger_id)
            ->where('is_round_trip', true)
            ->where('is_return_leg', false)
            ->whereNull('deleted_at')
            ->first();
    }

    /**
     * Boleto de vuelta hermano de este boleto de ida (misma venta y pasajero).
     * Es la fuente de verdad de la vuelta: refleja su viaje y asiento actuales
     * aunque se haya reprogramado después de la venta. Null si este boleto ya
     * es la vuelta, no es diferido o la vuelta fue borrada.
     */
    public function roundTripReturnTicket(): ?self
    {
        if ($this->isReturnLeg()) {
            return null;
        }

        return self::query()
            ->where('sale_id', $this->sale_id)
            ->where('passenger_id', $this->passenger_id)
            ->where('is_return_leg', true)
            ->whereKeyNot($this->getKey())
            ->first();
    }

    /**
     * ¿El precio del pasaje lo maneja una persona? Sí si algún boleto vigente
     * del pasaje está registrado como "manual": los dos tramos comparten el
     * modo, salvo pasajes viejos sin repartir, donde solo la ida lo tiene.
     * Los boletos vendidos antes de registrar el modo responden false.
     */
    public function isPricedManually(): bool
    {
        return $this->price_mode === self::PRICE_MODE_MANUAL
            || $this->passageTickets()->contains(fn (self $ticket): bool => $ticket->price_mode === self::PRICE_MODE_MANUAL);
    }

    /**
     * Boleto del pasaje del que se leen el modo de precio y el seguro: este
     * mismo si los tiene registrados o, en un pasaje viejo sin repartir, el
     * otro tramo que sí los tiene. Null si ninguno los tiene.
     */
    public function pricingSource(): ?self
    {
        if ($this->price_mode !== null) {
            return $this;
        }

        return $this->passageTickets()->first(fn (self $ticket): bool => $ticket->price_mode !== null);
    }

    /**
     * Obtener la hora de salida de la parada donde sube el pasajero.
     * Para viaje de ida: usa origin_location_id y trip.
     * Para viaje de vuelta: usa destination_location_id y returnTrip.
     *
     * @param  Trip|null  $tripOverride  Viaje a usar (por defecto: trip del ticket)
     * @param  bool  $forReturnTrip  Si true, usa destination como parada de subida y returnTrip como viaje
     */
    public function getBoardingDepartureTime(?Trip $tripOverride = null, bool $forReturnTrip = false): ?Carbon
    {
        $trip = $tripOverride ?? ($forReturnTrip ? $this->returnTrip : $this->trip);
        if (! $trip?->route || ! $trip->schedule) {
            return null;
        }

        $boardingLocationId = $forReturnTrip ? $this->destination_location_id : $this->origin_location_id;
        if (! $boardingLocationId) {
            return $trip->schedule->departure_time;
        }

        return $trip->route->getDepartureTimeForStop($boardingLocationId, $trip->schedule);
    }

    /**
     * Obtener la hora de llegada a la parada donde baja el pasajero.
     * Para viaje de ida: usa destination_location_id y trip.
     * Para viaje de vuelta: usa origin_location_id y returnTrip.
     *
     * @param  Trip|null  $tripOverride  Viaje a usar
     * @param  bool  $forReturnTrip  Si true, usa origin como parada de bajada (destino del vuelta)
     */
    public function getBoardingArrivalTime(?Trip $tripOverride = null, bool $forReturnTrip = false): ?Carbon
    {
        $trip = $tripOverride ?? ($forReturnTrip ? $this->returnTrip : $this->trip);
        if (! $trip?->route || ! $trip->schedule) {
            return null;
        }

        $alightingLocationId = $forReturnTrip ? $this->origin_location_id : $this->destination_location_id;
        if (! $alightingLocationId) {
            return $trip->schedule->arrival_time;
        }

        return $trip->route->getArrivalTimeForStop($alightingLocationId, $trip->schedule);
    }

    public static function validateTicketCreation(array $data): void
    {
        $trip = Trip::findOrFail($data['trip_id']);

        // Validar que origen y destino sean válidos para la ruta
        if (! $trip->route->isValidSegment($data['origin_location_id'], $data['destination_location_id'])) {
            throw ValidationException::withMessages([
                'origin_location_id' => 'El origen y destino no son válidos para esta ruta.',
            ]);
        }

        // Validar que el viaje no esté completo
        if ($trip->isFull()) {
            throw ValidationException::withMessages([
                'trip_id' => 'El viaje está completo.',
            ]);
        }

        // Validar asiento si se asigna
        if (isset($data['seat_id'])) {
            // Obtener asientos realmente disponibles (excluyendo ocupados y reservas de otros)
            $sessionId = session()->getId();

            $occupiedSeatIds = \App\Models\Ticket::where('trip_id', $data['trip_id'])
                ->whereNotNull('seat_id')
                ->whereNull('deleted_at')
                ->pluck('seat_id')
                ->toArray();

            $reservedByOthersSeatIds = \App\Models\SeatReservation::where('trip_id', $data['trip_id'])
                ->where('expires_at', '>', now())
                ->where('user_session_id', '!=', $sessionId)
                ->pluck('seat_id')
                ->toArray();

            $unavailableSeatIds = array_merge($occupiedSeatIds, $reservedByOthersSeatIds);
            $isSeatAvailable = ! in_array($data['seat_id'], $unavailableSeatIds);

            if (! $isSeatAvailable) {
                throw ValidationException::withMessages([
                    'seat_id' => 'El asiento no está disponible.',
                ]);
            }
        }
    }
}
