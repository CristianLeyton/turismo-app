<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Una fila por cada campo editado de un boleto (auditoría de correcciones
 * de venta). Semanticamente distinto de TicketDateChange (reprogramación).
 */
class TicketEdit extends Model
{
    public const FIELD_FIRST_NAME = 'first_name';

    public const FIELD_LAST_NAME = 'last_name';

    public const FIELD_DNI = 'dni';

    public const FIELD_PHONE = 'phone_number';

    public const FIELD_TRAVELS_WITH_CHILD = 'travels_with_child';

    public const FIELD_CHILD_NAME = 'child_name';

    public const FIELD_CHILD_DNI = 'child_dni';

    public const FIELD_TRAVELS_WITH_PETS = 'travels_with_pets';

    public const FIELD_PET_NAMES = 'pet_names';

    public const FIELD_PET_COUNT = 'pet_count';

    public const FIELD_PAYMENT_METHOD = 'payment_method';

    public const FIELD_PRICE = 'price';

    /** Clase del boleto, cuando el personal lo pasa a otra clase al reprogramar. */
    public const FIELD_SEAT_CLASS = 'seat_class';

    /**
     * Motivo con el que el reparto automático de precios (tickets:repartir-precios)
     * registró cada cambio de precio. Es lo único que distingue la conversión:
     * el usuario a cuyo nombre quedó también hace ediciones reales.
     */
    public const PRICE_SPLIT_REASON = 'Reparto automático: el precio del pasaje de ida y vuelta se repartió entre la ida y la vuelta.';

    /**
     * Campos que viven en el pasajero, no en el boleto: la ida y la vuelta de
     * una venta comparten pasajero, así que editarlos desde un boleto cambia
     * también el otro. `travels_with_child` queda fuera: es una marca de cada
     * tramo.
     *
     * @var list<string>
     */
    public const PASSENGER_FIELDS = [
        self::FIELD_FIRST_NAME,
        self::FIELD_LAST_NAME,
        self::FIELD_DNI,
        self::FIELD_PHONE,
        self::FIELD_CHILD_NAME,
        self::FIELD_CHILD_DNI,
    ];

    protected $fillable = [
        'ticket_id',
        'field',
        'field_label',
        'old_value',
        'new_value',
        'reason',
        'user_id',
    ];

    /**
     * ¿Es el cambio de precio que dejó el reparto automático? Solo se muestra
     * en el historial si el boleto tiene además otra edición visible.
     */
    public function isPriceSplit(): bool
    {
        return $this->field === self::FIELD_PRICE
            && $this->reason === self::PRICE_SPLIT_REASON;
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Ediciones que se muestran en el historial de un boleto: las propias y
     * los cambios de datos del pasajero hechos desde otro boleto del mismo
     * pasajero en la misma venta (su ida o su vuelta), aunque esté eliminado.
     *
     * La conversión del reparto automático de precios solo se incluye si hay
     * además otra edición visible: sola, el boleto no tiene historial.
     *
     * @return Collection<int, TicketEdit>
     */
    public static function visibleFor(Ticket $ticket): Collection
    {
        $edits = static::query()
            ->with('user')
            ->where(fn (Builder $query) => $query
                ->where('ticket_id', $ticket->id)
                ->orWhere(fn (Builder $shared) => $shared
                    ->whereIn('field', self::PASSENGER_FIELDS)
                    ->whereIn('ticket_id', Ticket::withTrashed()
                        ->select('id')
                        ->where('passenger_id', $ticket->passenger_id)
                        ->where('sale_id', $ticket->sale_id))))
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        return $edits->contains(fn (TicketEdit $edit): bool => ! $edit->isPriceSplit())
            ? $edits
            : $edits->take(0);
    }

    /**
     * Ediciones propias del boleto de la consulta exterior (`tickets`), sin la
     * conversión de precio, como subconsulta correlacionada con alias
     * `visible_edits`. Usa el índice (ticket_id, created_at).
     *
     * Junto con sharedForOuterTicket() arma la misma regla que visibleFor()
     * para listas y filtros de la Auditoría, sin cargar ediciones por fila.
     * Van separadas (y no con un OR) para que cada una use sus índices.
     */
    public static function ownRealForOuterTicket(): QueryBuilder
    {
        return static::query()
            ->from('ticket_edits as visible_edits')
            ->whereColumn('visible_edits.ticket_id', 'tickets.id')
            ->whereRaw("NOT (visible_edits.field = ? AND COALESCE(visible_edits.reason, '') = ?)", [
                self::FIELD_PRICE,
                self::PRICE_SPLIT_REASON,
            ])
            ->toBase();
    }

    /**
     * Ediciones de datos del pasajero hechas desde otro boleto del mismo
     * pasajero en la misma venta (su ida o su vuelta), correlacionadas con
     * `tickets`. Nunca incluye la conversión: el precio no es del pasajero.
     */
    public static function sharedForOuterTicket(): QueryBuilder
    {
        return static::query()
            ->from('ticket_edits as visible_edits')
            ->join('tickets as edited_tickets', 'edited_tickets.id', '=', 'visible_edits.ticket_id')
            ->whereColumn('edited_tickets.passenger_id', 'tickets.passenger_id')
            ->whereColumn('edited_tickets.sale_id', 'tickets.sale_id')
            ->whereColumn('edited_tickets.id', '<>', 'tickets.id')
            ->whereIn('visible_edits.field', self::PASSENGER_FIELDS)
            ->toBase();
    }

    /**
     * Conversiones de precio propias del boleto de la consulta exterior.
     * Solo cuentan si el boleto tiene además otra edición visible.
     */
    public static function ownPriceSplitForOuterTicket(): QueryBuilder
    {
        return static::query()
            ->from('ticket_edits as visible_edits')
            ->whereColumn('visible_edits.ticket_id', 'tickets.id')
            ->where('visible_edits.field', self::FIELD_PRICE)
            ->where('visible_edits.reason', self::PRICE_SPLIT_REASON)
            ->toBase();
    }
}
