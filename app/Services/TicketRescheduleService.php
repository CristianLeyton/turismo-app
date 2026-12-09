<?php

namespace App\Services;

use App\Exceptions\DuplicatePassengerOnTripException;
use App\Filament\Resources\Tickets\Pages\EditTicket\EditTicketForm;
use App\Models\Bus;
use App\Models\Clients;
use App\Models\PaymentMethod;
use App\Models\Schedule;
use App\Models\Seat;
use App\Models\SeatClass;
use App\Models\SeatReservation;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\TicketDateChange;
use App\Models\TicketEdit;
use App\Models\Trip;
use App\Support\FixedTicketPrice;
use App\Support\SeatConflict;
use App\Support\ServiceDays;
use App\Support\TripPassengerConflicts;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Reprogramación de boletos: mueve un ticket (ida y/o vuelta) a otro Trip
 * del mismo origen→destino, con otra fecha/horario y otro asiento.
 *
 * Reglas clave:
 * - Nunca borrar/recrear el ticket: solo UPDATE de trip_id / seat_id (conserva N° de boleto).
 * - En el viaje destino el asiento se valida como cualquier venta nueva.
 * - Todo dentro de una transacción con lockForUpdate de los viajes destino.
 * - Auditoría: una fila por tramo realmente movido.
 *
 * Estructura de un ida y vuelta: DOS tickets del mismo sale+passenger.
 *  - Boleto de ida: is_round_trip=true, return_trip_id=viaje de vuelta, price>0.
 *    Si la vuelta todavía no tiene viaje, el `return_trip_id` queda NULL.
 *  - Boleto de vuelta: is_return_leg=true, is_round_trip=true,
 *    return_trip_id=NULL, price=0, con origin/destination ya en dirección regreso.
 *
 * El tramo de vuelta se identifica por `is_return_leg` (y la convención
 * histórica como fallback), no por `return_trip_id` NULL: en una venta mixta
 * con la ida pendiente la ida tampoco lo tiene hasta que se liga.
 */
class TicketRescheduleService
{
    public const SCOPES = ['outbound', 'both'];

    /** Motivo del historial cuando el personal cambia un boleto de clase al reprogramar. */
    public const CLASS_CHANGE_REASON = 'Cambio de clase al reprogramar.';

    /**
     * Si el parámetro de configuración lo exige, verifica la contraseña del
     * admin logueado antes de permitir la reprogramación.
     *
     * @throws ValidationException
     */
    protected function assertPasswordConfirmed(?string $password): void
    {
        if (! Setting::getBool(Setting::REQUIRE_PASSWORD_TICKET_RESCHEDULE)) {
            return;
        }

        if (! Hash::check((string) $password, Auth::user()?->password ?? '')) {
            throw ValidationException::withMessages([
                'confirm_password' => 'La contraseña no es correcta.',
            ]);
        }
    }

    /**
     * Reprogramar un boleto.
     *
     * @param  Ticket  $ticket  Boleto a mover (ida, o el tramo de vuelta del pasajero)
     * @param  array{scope: string, date: string, schedule_id: int, seat_id: int, return_date?: ?string, return_schedule_id?: ?int, return_seat_id?: ?int}  $data
     * @return array{ticket: Ticket, changes: array<int, array<string, mixed>>, moved_return: bool}
     *
     * @throws ValidationException
     */
    public function reschedule(Ticket $ticket, array $data): array
    {
        $this->validatePermissions();

        // Confirmación de contraseña (si el parámetro está activo) antes de
        // cualquier mutación o reserva: defensa server-side además del form.
        $this->assertPasswordConfirmed($data['confirm_password'] ?? null);

        return $this->rescheduleForActor($ticket, $data, Auth::id());
    }

    /**
     * Dejar un boleto con fecha abierta: el tramo (o los dos, con scope "both"
     * desde la ida de un ida y vuelta) queda sin viaje ni asiento, como un
     * boleto vendido sin fecha. Conserva número, venta, precio y colectivo, y
     * el asiento queda libre en el viaje original. Solo lo usa el personal.
     *
     * @param  array{scope?: string, reason?: ?string, confirm_password?: ?string}  $data
     * @return array{ticket: Ticket, changes: array<int, array<string, mixed>>}
     *
     * @throws ValidationException
     */
    public function openDate(Ticket $ticket, array $data): array
    {
        $ticket = Ticket::withTrashed()->findOrFail($ticket->id);

        $this->assertTicketIsReschedulable($ticket);

        if (! Auth::check() || ! Auth::user()->can('tickets.reschedule') || ! Auth::user()->can('tickets.vender_sin_fecha')) {
            throw ValidationException::withMessages([
                'user' => 'No tenés permiso para dejar boletos con fecha abierta.',
            ]);
        }

        $this->assertPasswordConfirmed($data['confirm_password'] ?? null);

        if (! Clients::query()->where('dni', $ticket->passenger?->dni)->exists()) {
            throw ValidationException::withMessages([
                'ticket' => 'El pasajero no está registrado en el padrón de clientes. Agregalo desde Clientes y volvé a intentar.',
            ]);
        }

        $scope = $data['scope'] ?? 'outbound';
        if (! in_array($scope, self::SCOPES, true)) {
            throw ValidationException::withMessages(['scope' => 'Alcance de reprogramación inválido.']);
        }

        $isReturnLegTicket = $ticket->isReturnLeg();
        if ($isReturnLegTicket) {
            $scope = 'outbound';
        }

        if ($scope === 'both' && ! $ticket->is_round_trip) {
            throw ValidationException::withMessages(['scope' => 'Este boleto no es de ida y vuelta.']);
        }

        $reason = filled($data['reason'] ?? null) ? trim((string) $data['reason']) : null;
        $actorId = Auth::id();
        $changes = [];

        DB::transaction(function () use ($ticket, $scope, $isReturnLegTicket, $reason, $actorId, &$changes) {
            $mainTicket = Ticket::query()->lockForUpdate()->find($ticket->id);

            if (! $mainTicket) {
                throw ValidationException::withMessages(['ticket' => 'El boleto fue eliminado mientras se procesaba el cambio.']);
            }

            // [boleto, tramo auditado]; los tramos ya sin fecha se omiten.
            $legs = [[$mainTicket, $isReturnLegTicket ? TicketDateChange::LEG_RETURN : TicketDateChange::LEG_OUTBOUND]];

            if ($scope === 'both') {
                $returnTicket = $this->findReturnLegTicket($mainTicket, lockForUpdate: true);

                if ($returnTicket) {
                    $legs[] = [$returnTicket, TicketDateChange::LEG_RETURN];
                }
            }

            $legs = array_values(array_filter($legs, fn (array $leg): bool => ! $leg[0]->isPendingDate()));

            if ($legs === []) {
                throw ValidationException::withMessages(['ticket' => 'El boleto ya está sin fecha.']);
            }

            foreach ($legs as [$legTicket, $leg]) {
                $changes[] = $this->clearLeg($legTicket, $leg);

                // Vuelta abierta: la ida deja de estar ligada a un viaje de vuelta
                // (misma convención que una venta con la vuelta pendiente).
                if ($leg === TicketDateChange::LEG_RETURN) {
                    $outbound = $legTicket->is($mainTicket) ? $this->findOutboundTicket($legTicket) : $mainTicket;
                    $outbound?->forceFill(['return_trip_id' => null])->save();
                }
            }

            foreach ($changes as $change) {
                TicketDateChange::create($change + [
                    'kind' => TicketDateChange::KIND_OPEN_DATE,
                    'reason' => $reason,
                ] + $this->actorAttributes($actorId, null));
            }

            // Asientos que la página de reprogramación haya reservado en esta sesión.
            SeatReservation::releaseBySession(session()->getId());
        });

        return [
            'ticket' => $ticket->fresh(),
            'changes' => $changes,
        ];
    }

    /**
     * Quitar viaje y asiento a un tramo dentro de la transacción activa. El
     * UPDATE se condiciona al viaje original por si otro proceso lo movió.
     *
     * @return array<string, mixed> Fila de auditoría (sin tipo, motivo ni autor).
     */
    private function clearLeg(Ticket $ticket, string $leg): array
    {
        $change = [
            'ticket_id' => $ticket->id,
            'leg' => $leg,
            'from_trip_id' => (int) $ticket->trip_id,
            'to_trip_id' => null,
            'from_schedule_id' => $ticket->trip?->schedule_id,
            'to_schedule_id' => null,
            'from_seat_id' => $ticket->seat_id,
            'to_seat_id' => null,
        ];

        $updated = Ticket::query()
            ->where('id', $ticket->id)
            ->whereNull('deleted_at')
            ->where('trip_id', $ticket->trip_id)
            ->update([
                'trip_id' => null,
                'seat_id' => null,
                // Un boleto con fecha toma el colectivo de su viaje; sin viaje,
                // lo acarrea él (como la venta sin fecha) para que la nueva
                // fecha se elija entre los horarios de la misma línea.
                'bus_id' => $ticket->bus_id ?? $ticket->trip?->bus_id,
                'updated_at' => now(),
            ]);

        if ($updated === 0) {
            throw ValidationException::withMessages(['ticket' => 'El boleto cambió mientras se procesaba. Reintentá.']);
        }

        return $change;
    }

    /**
     * Núcleo de la reprogramación, sin dependencias de Auth.
     *
     * Llamado por reschedule() (admin, con actor = usuario logueado) y por el
     * panel de clientes para la asignación primera de boletos sin fecha, con
     * actor null. Las validaciones de autorización de ese caso (propiedad del
     * boleto por DNI de sesión, sólo boletos pendientes) viven en
     * ClientTicketAssignmentService.
     *
     * @param  Ticket  $ticket  Boleto a mover (ida, o el tramo de vuelta del pasajero)
     * @param  array{scope: string, date: string, schedule_id: int, seat_id: int, return_date?: ?string, return_schedule_id?: ?int, return_seat_id?: ?int}  $data
     * @param  bool  $allowServiceDayBypass  false en el panel de clientes: el permiso
     *                                       `tickets.vender_dia_sin_servicio` nunca aplica.
     * @param  int|null  $clientId  Cliente que reprograma desde su panel: el cambio queda
     *                              como hecho por un cliente (sin usuario). Sin él, queda
     *                              como hecho por el usuario `$actorId`.
     * @return array{ticket: Ticket, changes: array<int, array<string, mixed>>, moved_return: bool}
     *
     * @throws ValidationException
     */
    public function rescheduleForActor(Ticket $ticket, array $data, ?int $actorId, bool $allowServiceDayBypass = true, ?int $clientId = null): array
    {
        $this->assertTicketIsReschedulable($ticket);

        $scope = $data['scope'] ?? 'outbound';
        if (! in_array($scope, self::SCOPES, true)) {
            throw ValidationException::withMessages(['scope' => 'Alcance de reprogramación inválido.']);
        }

        $isRoundTrip = (bool) $ticket->is_round_trip;
        // Boleto vendido sin fecha: aún no tiene viaje. Su primera
        // asignación exige asiento (no hay asiento previo que conservar).
        $isPending = $ticket->isPendingDate();

        if ($scope === 'both' && ! $isRoundTrip) {
            throw ValidationException::withMessages(['scope' => 'Este boleto no es de ida y vuelta.']);
        }

        // Boleto de vuelta (marca explícita is_return_leg, o convención
        // is_round_trip=true + return_trip_id=null + price=0): sólo se puede
        // mover el propio tramo, no "ambos".
        $isReturnLegTicket = $ticket->isReturnLeg();
        if ($isReturnLegTicket) {
            $scope = 'outbound'; // mueve únicamente este registro
        }

        // Días de servicio: la fecha confirmada (aunque sea la misma que ya
        // tenía el boleto) tiene que tener servicio, salvo con el permiso.
        $this->assertServiceDay($data['date'] ?? null, 'date', $allowServiceDayBypass, $data['schedule_id'] ?? null);

        if ($scope === 'both') {
            $this->assertServiceDay($data['return_date'] ?? null, 'return_date', $allowServiceDayBypass, $data['return_schedule_id'] ?? null);
        }

        // ---- Resolución de viajes destino ----
        $newOutboundTrip = null;
        $newOutboundSeat = null;

        if (! $isReturnLegTicket) {
            $this->validateScheduleForSegment(
                $data['schedule_id'] ?? null,
                (int) $ticket->origin_location_id,
                (int) $ticket->destination_location_id,
                'schedule_id',
                $data['date'] ?? null,
                $ticket,
            );

            $newOutboundTrip = Trip::findOrCreateForBooking(
                (int) $data['schedule_id'],
                $data['date'],
                (int) $ticket->origin_location_id,
                (int) $ticket->destination_location_id,
            )['trip'] ?? null;

            if (! $newOutboundTrip) {
                throw ValidationException::withMessages(['schedule_id' => 'No se pudo resolver el viaje de ida para la fecha y horario elegidos.']);
            }

            // El boleto ocupa asiento: el nuevo tramo también debe tenerlo.
            // En un boleto sin fecha el asiento es nuevo: es obligatorio.
            if (
                ($ticket->occupiesSeat() || $isPending)
                && blank($data['seat_id'] ?? null)
            ) {
                throw ValidationException::withMessages(['seat_id' => 'Elegí el nuevo asiento de ida antes de confirmar.']);
            }

            $newOutboundSeat = $this->resolveSeat($data['seat_id'] ?? null, $newOutboundTrip, 'seat_id');
        }

        // Vuelta: si el boleto a mover ES el tramo de vuelta, sus origin/destination
        // ya están en dirección regreso; si es scope "both" desde el boleto de ida, se invierten.
        $newReturnTrip = null;
        $newReturnSeat = null;
        $hasReturnMove = $scope === 'both' || $isReturnLegTicket;

        $returnOriginId = $isReturnLegTicket
            ? (int) $ticket->origin_location_id
            : (int) $ticket->destination_location_id;
        $returnDestinationId = $isReturnLegTicket
            ? (int) $ticket->destination_location_id
            : (int) $ticket->origin_location_id;

        if ($hasReturnMove) {
            // Cuando el boleto a mover ES el tramo de vuelta, fecha/horario/asiento llegan en los campos principales.
            $returnScheduleId = $isReturnLegTicket ? ($data['schedule_id'] ?? null) : ($data['return_schedule_id'] ?? null);
            $returnDate = $isReturnLegTicket ? ($data['date'] ?? null) : ($data['return_date'] ?? null);
            $returnSeatId = $isReturnLegTicket ? ($data['seat_id'] ?? null) : ($data['return_seat_id'] ?? null);

            if (blank($returnScheduleId) || blank($returnDate)) {
                throw ValidationException::withMessages(['return_schedule_id' => 'Elegí fecha y horario de vuelta.']);
            }

            // El tramo de vuelta ocupa asiento: exigir asiento nuevo.
            $returnLeg = $isReturnLegTicket
                ? $ticket
                : $this->findReturnLegTicket($ticket);

            if (($returnLeg?->occupiesSeat() || $isPending) && blank($returnSeatId)) {
                throw ValidationException::withMessages([
                    $isReturnLegTicket ? 'seat_id' : 'return_seat_id' => 'Elegí el nuevo asiento de vuelta antes de confirmar.',
                ]);
            }

            $this->validateScheduleForSegment($returnScheduleId, $returnOriginId, $returnDestinationId, 'return_schedule_id', $returnDate, $ticket);

            $newReturnTrip = Trip::findOrCreateForBooking(
                (int) $returnScheduleId,
                $returnDate,
                $returnOriginId,
                $returnDestinationId,
            )['trip'] ?? null;

            if (! $newReturnTrip) {
                throw ValidationException::withMessages(['return_schedule_id' => 'No se pudo resolver el viaje de vuelta para la fecha y horario elegidos.']);
            }

            $newReturnSeat = $this->resolveSeat($returnSeatId, $newReturnTrip, $isReturnLegTicket ? 'seat_id' : 'return_seat_id');
        }

        // ---- Orden ida→vuelta ----
        // La subida de vuelta debe ser posterior a la BAJADA de ida (llegada a la
        // parada de transbordo). Si solo se mueve la ida, se compara contra la
        // vuelta existente; si solo se mueve la vuelta, contra la ida existente.
        $transferLocationId = $isReturnLegTicket
            ? (int) $ticket->origin_location_id          // el boleto de vuelta sube donde terminó la ida
            : (int) $ticket->destination_location_id;    // la ida termina donde se sube a la vuelta

        $outboundTripForOrder = $isReturnLegTicket
            ? $this->findOutboundTicket($ticket)?->trip
            : $newOutboundTrip;

        // Si sólo se mueve la ida, la vuelta de referencia es la del boleto
        // hermano (fuente de verdad): el `return_trip_id` de la ida puede
        // estar vacío en ventas mixtas emitidas con la ida pendiente.
        $returnTripForOrder = $hasReturnMove
            ? $newReturnTrip
            : ($this->findReturnLegTicket($ticket)?->trip ?? $ticket->returnTrip);

        $outboundArrival = $outboundTripForOrder
            ? $this->getStopDatetime($outboundTripForOrder, $transferLocationId, useArrival: true)
            : null;

        $returnDeparture = $returnTripForOrder
            ? $this->getStopDatetime($returnTripForOrder, $transferLocationId, useArrival: false)
            : null;

        if ($outboundArrival && $returnDeparture && $returnDeparture->lte($outboundArrival)) {
            throw ValidationException::withMessages([
                'return_schedule_id' => 'El viaje de vuelta ('.$returnDeparture->format('d/m/Y H:i').') debe ser posterior al viaje de ida ('.$outboundArrival->format('d/m/Y H:i').'). Por favor seleccione una fecha congruente.',
            ]);
        }

        // ---- Clase de los asientos nuevos ----
        $classChanges = $this->resolveClassChanges(
            $ticket,
            $data,
            $isReturnLegTicket ? [] : [[$ticket, $newOutboundSeat, 'seat_id']],
            $hasReturnMove
                ? [[$isReturnLegTicket ? $ticket : $this->findReturnLegTicket($ticket), $newReturnSeat, $isReturnLegTicket ? 'seat_id' : 'return_seat_id']]
                : [],
            $actorId,
            $clientId,
        );

        // ---- Transacción ----
        $changes = [];

        try {
            $result = DB::transaction(function () use ($ticket, $actorId, $clientId, $newOutboundTrip, $newOutboundSeat, $newReturnTrip, $newReturnSeat, $hasReturnMove, $isReturnLegTicket, $classChanges, &$changes) {
                $mainTicket = $ticket->fresh();
                if (! $mainTicket || $mainTicket->trashed()) {
                    throw ValidationException::withMessages(['ticket' => 'El boleto fue eliminado mientras se procesaba el cambio.']);
                }

                // Una persona por viaje: antes de mover ningún tramo.
                $returnTicketToMove = $hasReturnMove && ! $isReturnLegTicket
                    ? $this->findReturnLegTicket($mainTicket)
                    : null;

                $this->assertPassengerNotOnTargetTrips($mainTicket, [
                    [$isReturnLegTicket ? null : $mainTicket, $isReturnLegTicket ? null : $newOutboundTrip],
                    [$isReturnLegTicket ? $mainTicket : $returnTicketToMove, $hasReturnMove ? $newReturnTrip : null],
                ]);

                $movedReturn = false;

                if ($isReturnLegTicket) {
                    // El boleto principal ES el tramo de vuelta: se mueve como LEG_RETURN
                    // y se sincroniza el return_trip_id del boleto de ida.
                    $outboundTicketForSync = $this->findOutboundTicket($mainTicket);

                    // Boleto sin fecha: no hay viaje de origen (NULL, no 0, para
                    // respetar la FK de ticket_date_changes).
                    $originalTripId = $mainTicket->trip_id !== null ? (int) $mainTicket->trip_id : null;
                    $originalSeatId = $mainTicket->seat_id;
                    $originalScheduleId = $mainTicket->trip?->schedule_id;

                    $movedReturn = $this->moveLeg(
                        ticket: $mainTicket,
                        toTrip: $newReturnTrip,
                        toSeat: $newReturnSeat,
                        excludeTicketId: $mainTicket->id,
                    );

                    if ($movedReturn) {
                        if ($outboundTicketForSync) {
                            $outboundTicketForSync->forceFill(['return_trip_id' => $newReturnTrip->id])->save();
                        }

                        $changes[] = [
                            'ticket_id' => $mainTicket->id,
                            'leg' => TicketDateChange::LEG_RETURN,
                            'from_trip_id' => $originalTripId,
                            'to_trip_id' => $newReturnTrip->id,
                            'from_schedule_id' => $originalScheduleId,
                            'to_schedule_id' => $newReturnTrip->schedule_id,
                            'from_seat_id' => $originalSeatId,
                            'to_seat_id' => $newReturnSeat?->id,
                        ];
                    }
                } else {
                    $originalOutboundTripId = $mainTicket->trip_id !== null ? (int) $mainTicket->trip_id : null;
                    $originalOutboundSeatId = $mainTicket->seat_id;
                    $originalOutboundScheduleId = $mainTicket->trip?->schedule_id;

                    // 1) Ida
                    $movedOutbound = $this->moveLeg(
                        ticket: $mainTicket,
                        toTrip: $newOutboundTrip,
                        toSeat: $newOutboundSeat,
                        excludeTicketId: $mainTicket->id,
                    );

                    if ($movedOutbound) {
                        $changes[] = [
                            'ticket_id' => $mainTicket->id,
                            'leg' => TicketDateChange::LEG_OUTBOUND,
                            'from_trip_id' => $originalOutboundTripId,
                            'to_trip_id' => $newOutboundTrip->id,
                            'from_schedule_id' => $originalOutboundScheduleId,
                            'to_schedule_id' => $newOutboundTrip->schedule_id,
                            'from_seat_id' => $originalOutboundSeatId,
                            'to_seat_id' => $newOutboundSeat?->id,
                        ];
                    }

                    // Re-sincronizar el vínculo con el tramo de vuelta. Repara
                    // los boletos emitidos con la ida pendiente y la vuelta ya
                    // asignada (donde `return_trip_id` quedaba en NULL) y deja
                    // el link coherente cuando la vuelta se movió por separado.
                    if ((bool) $mainTicket->is_round_trip) {
                        $returnLegForSync = $this->findReturnLegTicket($mainTicket);

                        if ($returnLegForSync) {
                            $expectedReturnTripId = $returnLegForSync->trip_id !== null
                                ? (int) $returnLegForSync->trip_id
                                : null;

                            if ((int) ($mainTicket->return_trip_id ?? 0) !== (int) ($expectedReturnTripId ?? 0)) {
                                $mainTicket->forceFill(['return_trip_id' => $expectedReturnTripId])->save();
                            }
                        }
                    }
                }

                // 2) Vuelta (scope "both" desde el boleto de ida: el tramo de vuelta
                // vive en OTRO registro del mismo sale+passenger).
                if ($hasReturnMove && ! $isReturnLegTicket) {
                    $returnTicket = $this->findReturnLegTicket($mainTicket, lockForUpdate: true);

                    if (! $returnTicket) {
                        throw ValidationException::withMessages(['return_schedule_id' => 'No se encontró el boleto de vuelta del pasajero.']);
                    }

                    // El hermano de vuelta puede estar pendiente (trip_id NULL).
                    $originalReturnTripId = $returnTicket->trip_id !== null ? (int) $returnTicket->trip_id : null;
                    $originalReturnSeatId = $returnTicket->seat_id;
                    $originalReturnScheduleId = $returnTicket->trip?->schedule_id;

                    $movedReturn = $this->moveLeg(
                        ticket: $returnTicket,
                        toTrip: $newReturnTrip,
                        toSeat: $newReturnSeat,
                        excludeTicketId: $returnTicket->id,
                    );

                    if ($movedReturn) {
                        // 3) Sincronizar return_trip_id en el boleto de ida
                        $mainTicket->forceFill(['return_trip_id' => $newReturnTrip->id])->save();

                        $changes[] = [
                            'ticket_id' => $returnTicket->id,
                            'leg' => TicketDateChange::LEG_RETURN,
                            'from_trip_id' => $originalReturnTripId,
                            'to_trip_id' => $newReturnTrip->id,
                            'from_schedule_id' => $originalReturnScheduleId,
                            'to_schedule_id' => $newReturnTrip->schedule_id,
                            'from_seat_id' => $originalReturnSeatId,
                            'to_seat_id' => $newReturnSeat?->id,
                        ];
                    }
                }

                // 4) Auditoría (una fila por tramo realmente movido)
                foreach ($changes as $change) {
                    TicketDateChange::create($change + ['kind' => TicketDateChange::KIND_RESCHEDULE] + $this->actorAttributes($actorId, $clientId));
                }

                // 4.b) Clase del asiento nuevo: la registra el boleto y, si el
                // personal cambió de clase, el precio nuevo queda en el
                // historial y en el total de la venta.
                $this->applyClassChanges($classChanges);

                // 5) Liberar reservas temporales de esta sesión (asientos elegidos en el selector)
                SeatReservation::releaseBySession(session()->getId());

                return ['moved_return' => $movedReturn];
            });

            return [
                'ticket' => $ticket->fresh(),
                'changes' => $changes,
                'moved_return' => $result['moved_return'],
            ];
        } catch (QueryException $e) {
            if ($this->isUniqueSeatViolation($e)) {
                throw ValidationException::withMessages([
                    'seat_id' => 'El asiento acaba de ser vendido por otro usuario. Elegí otro asiento.',
                ]);
            }

            throw $e;
        }
    }

    /**
     * Una persona por viaje: el pasajero del boleto (o su menor) no puede
     * tener otro boleto activo en un viaje destino. Solo se controlan los
     * tramos que cambian de viaje; los boletos que se mueven no cuentan.
     * Bloquea los viajes destino (por id) para que el control sea definitivo.
     *
     * @param  array<int, array{0: ?Ticket, 1: ?Trip}>  $moves  Pares [boleto que se mueve, viaje destino].
     *
     * @throws DuplicatePassengerOnTripException
     */
    private function assertPassengerNotOnTargetTrips(Ticket $ticket, array $moves): void
    {
        $movingTicketIds = [];
        $targetTripIds = [];

        foreach ($moves as [$movingTicket, $targetTrip]) {
            if (! $movingTicket || ! $targetTrip) {
                continue;
            }

            $movingTicketIds[] = (int) $movingTicket->id;

            if ((int) ($movingTicket->trip_id ?? 0) !== (int) $targetTrip->id) {
                $targetTripIds[] = (int) $targetTrip->id;
            }
        }

        if ($targetTripIds === []) {
            return;
        }

        sort($targetTripIds);
        Trip::query()->whereIn('id', $targetTripIds)->orderBy('id')->lockForUpdate()->get();

        $passenger = $ticket->passenger()->with('children')->first();
        $dnis = collect([$passenger?->dni])->merge($passenger?->children->pluck('dni') ?? [])->all();

        $conflicts = TripPassengerConflicts::find($dnis, $targetTripIds, $movingTicketIds);

        if ($conflicts->isNotEmpty()) {
            throw new DuplicatePassengerOnTripException($conflicts, 'schedule_id');
        }
    }

    /**
     * Mover un ticket a otro viaje dentro de la transacción activa.
     */
    private function moveLeg(Ticket $ticket, Trip $toTrip, ?Seat $toSeat, ?int $excludeTicketId): bool
    {
        // Un boleto vendido sin fecha (trip_id NULL) parte "desde ningún viaje":
        // el UPDATE no puede condicionarse por el viaje de origen.
        $fromTripId = $ticket->trip_id !== null ? (int) $ticket->trip_id : null;
        $toTripId = (int) $toTrip->id;

        $tripChanged = $fromTripId !== $toTripId;
        $seatChanged = (int) ($ticket->seat_id ?? 0) !== (int) ($toSeat?->id ?? 0);

        if (! $tripChanged && ! $seatChanged) {
            return false; // Nada que mover en este tramo
        }

        if ($toSeat && (int) $toSeat->bus_id !== (int) $toTrip->bus_id) {
            throw ValidationException::withMessages(['seat_id' => 'El asiento elegido no pertenece al colectivo del viaje destino.']);
        }

        // Bloquear el viaje destino (o el mismo viaje si solo cambia el asiento) y re-chequear.
        $lockedTrip = Trip::query()
            ->where('id', $toTripId)
            ->lockForUpdate()
            ->first();

        if (! $lockedTrip) {
            throw ValidationException::withMessages(['trip_id' => 'El viaje de destino no existe.']);
        }

        // En el viaje destino el asiento se valida como cualquier venta nueva.
        // El excludeTicketId evita que el propio ticket cuente como ocupación
        // cuando el pasajero se queda en el mismo asiento (mismo viaje u otro bus
        // con la misma numeración y el ticket aún apunta al viaje viejo).
        $this->assertSeatAvailableOnTrip($lockedTrip, $toSeat?->id, $excludeTicketId);

        // UPDATE condicionado: el ticket debe seguir en su viaje de origen al momento del UPDATE.
        // (Si no tiene viaje de origen —boleto sin fecha— no hay condición previa.)
        $updated = Ticket::query()
            ->where('id', $ticket->id)
            ->whereNull('deleted_at')
            ->when($tripChanged && $fromTripId !== null, fn ($q) => $q->where('trip_id', $fromTripId))
            ->update([
                'trip_id' => $toTripId,
                'seat_id' => $toSeat?->id,
                'updated_at' => now(),
            ]);

        if ($updated === 0) {
            throw ValidationException::withMessages(['trip_id' => 'El boleto cambió de viaje mientras se procesaba. Reintentá.']);
        }

        $ticket->setRawAttributes($ticket->fresh()->getAttributes());

        return true;
    }

    /**
     * Validar que un asiento esté libre en un viaje (bloqueado previamente).
     * Ocupación = tickets activos del viaje + reservas vigentes de OTRAS sesiones.
     * $excludeTicketId permite ignorar el propio ticket (mismo pasajero moviéndose de asiento).
     */
    private function assertSeatAvailableOnTrip(Trip $trip, ?int $seatId, ?int $excludeTicketId = null): void
    {
        if (is_null($seatId)) {
            return; // Sin asiento no hay nada que validar (menores/mascotas no ocupan asiento extra)
        }

        $occupied = Ticket::query()
            ->where('trip_id', $trip->id)
            ->whereNotNull('seat_id')
            ->when($excludeTicketId, fn ($q) => $q->where('id', '!=', $excludeTicketId))
            ->whereNull('deleted_at')
            ->pluck('seat_id');

        $reservedByOthers = SeatReservation::query()
            ->where('trip_id', $trip->id)
            ->where('expires_at', '>', now())
            ->where('user_session_id', '!=', session()->getId())
            ->pluck('seat_id');

        if ($occupied->contains($seatId) || $reservedByOthers->contains($seatId)) {
            $seat = Seat::find($seatId);

            throw ValidationException::withMessages([
                'seat_id' => 'El asiento '.($seat?->seat_number ?? $seatId).' no está disponible en el viaje destino. Elegí otro.',
            ]);
        }
    }

    /**
     * Validar que el horario exista y cubra el segmento origen→destino.
     * La restricción de horario/ruta inactivos la aplica findOrCreateForBooking
     * (bloquea CREAR viajes nuevos con horario inactivo, pero permite usar uno existente).
     * Si se pasa el boleto, además valida que la ruta del horario pertenezca
     * al colectivo del boleto (respetando el bus_id guardado en la venta).
     */
    private function validateScheduleForSegment(mixed $scheduleId, int $originId, int $destinationId, string $field, ?string $tripDate = null, ?Ticket $ticket = null): void
    {
        if (blank($scheduleId)) {
            throw ValidationException::withMessages([$field => 'Elegí un horario.']);
        }

        if (blank($tripDate)) {
            throw ValidationException::withMessages([$field => 'Elegí una fecha.']);
        }

        $schedule = Schedule::query()->find((int) $scheduleId);

        if (! $schedule) {
            throw ValidationException::withMessages([$field => 'El horario seleccionado no existe.']);
        }

        $route = $schedule->route;

        if (! $route || ! $route->isValidSegment($originId, $destinationId)) {
            throw ValidationException::withMessages([$field => 'El segmento origen→destino no es válido para este horario.']);
        }

        // Los boletos vendidos con colectivo obligatorio llevan bus_id desde
        // la venta: el horario elegido debe ser de una ruta de un colectivo de
        // la misma línea (o del mismo colectivo, si no tiene línea). Los boletos
        // viejos (sólo trip_id) no se restringen: la reprogramación histórica
        // permite cambiar de colectivo.
        if (filled($ticket?->bus_id) && ! in_array((int) $route->bus_id, Bus::idsInSameLineAs($ticket->bus_id), true)) {
            throw ValidationException::withMessages([
                $field => 'El horario elegido no corresponde al colectivo del boleto.',
            ]);
        }
    }

    /**
     * Qué pasa con la clase de cada tramo que cambia de asiento:
     * - sin clase registrada (vendido antes de las clases o en un colectivo
     *   sin clases): se mueve libre y sigue sin clase;
     * - libre de restricción (a mano o con su clase borrada): registra la
     *   clase del asiento nuevo, sin cambiar de precio;
     * - "fijo" con clase registrada: solo a un asiento de su clase, salvo que
     *   el personal pida "Cambiar de clase" (nunca el cliente). Ahí toma el
     *   precio de la clase nueva y, si se eligió otro método de pago, el
     *   pasaje entero pasa a ese método (ver `withPassagePaymentMethod`).
     *
     * @param  array<string, mixed>  $data
     * @param  list<array{0: ?Ticket, 1: ?Seat, 2: string}>  $outboundLegs  Boleto del tramo, asiento nuevo y campo del error.
     * @param  list<array{0: ?Ticket, 1: ?Seat, 2: string}>  $returnLegs
     * @return list<array{ticket: Ticket, attributes: array<string, mixed>, edits: list<array{0: string, 1: ?string, 2: ?string}>, user_id: ?int}>
     */
    private function resolveClassChanges(Ticket $ticket, array $data, array $outboundLegs, array $returnLegs, ?int $actorId, ?int $clientId): array
    {
        $classChanges = [];
        $changeClass = $clientId === null && (bool) ($data['change_class'] ?? false);

        foreach ([...$outboundLegs, ...$returnLegs] as [$legTicket, $seat, $field]) {
            if (! $legTicket instanceof Ticket || ! $seat instanceof Seat || ! $legTicket->hasRegisteredSeatClass()) {
                continue;
            }

            $seat->loadMissing('seatClass');
            $newClassName = $seat->seatClass?->name ?? SeatClass::BASE_NAME;
            $restriction = $legTicket->seatClassRestriction();
            $seatKey = $seat->seat_class_id !== null ? (string) $seat->seat_class_id : 'normal';

            if ($restriction === null) {
                if ($legTicket->seat_class_name !== $newClassName || (int) $legTicket->seat_class_id !== (int) $seat->seat_class_id) {
                    $classChanges[] = [
                        'ticket' => $legTicket,
                        'attributes' => ['seat_class_id' => $seat->seat_class_id, 'seat_class_name' => $newClassName],
                        'edits' => [],
                        'user_id' => $actorId,
                    ];
                }

                continue;
            }

            if ($restriction === $seatKey) {
                continue;
            }

            if (! $changeClass) {
                throw ValidationException::withMessages([
                    $field => $clientId !== null
                        ? "El asiento {$seat->seat_number} no es de la clase de tu boleto ({$legTicket->seat_class_name}). Elegí un asiento de {$legTicket->seat_class_name}."
                        : "El asiento {$seat->seat_number} es de {$newClassName} y el boleto es de {$legTicket->seat_class_name}. Elegí un asiento de {$legTicket->seat_class_name} o usá \"Cambiar de clase\".",
                ]);
            }

            $quote = self::classChangeQuote($legTicket, $seat);

            if ($quote['to_price'] === null) {
                throw ValidationException::withMessages([
                    $field => "Falta el precio de {$newClassName}. Pedile a un administrador que lo cargue.",
                ]);
            }

            $attributes = [
                'seat_class_id' => $seat->seat_class_id,
                'seat_class_name' => $newClassName,
                'seat_class_price' => $quote['to_class_price'],
                'price' => $quote['to_price'],
            ];
            $edits = [
                [TicketEdit::FIELD_PRICE, self::plainAmount((float) $legTicket->price), self::plainAmount((float) $quote['to_price'])],
                [TicketEdit::FIELD_SEAT_CLASS, $legTicket->seat_class_name, $newClassName],
            ];

            $classChanges[] = ['ticket' => $legTicket, 'attributes' => $attributes, 'edits' => $edits, 'user_id' => $actorId];
        }

        return $this->withPassagePaymentMethod($ticket, $data, $classChanges, $actorId);
    }

    /**
     * Método de pago elegido en "Cambiar de clase": se aplica a todo el
     * pasaje (la ida y la vuelta vigentes), como en la edición del boleto,
     * aunque un tramo no cambie de clase. Solo si algún tramo pasa a otra
     * clase con precio nuevo y el método difiere del boleto que se reprograma
     * (el valor por defecto del campo): sin tocarlo, un pasaje con métodos
     * distintos los conserva.
     *
     * @param  array<string, mixed>  $data
     * @param  list<array{ticket: Ticket, attributes: array<string, mixed>, edits: list<array{0: string, 1: ?string, 2: ?string}>, user_id: ?int}>  $classChanges
     * @return list<array{ticket: Ticket, attributes: array<string, mixed>, edits: list<array{0: string, 1: ?string, 2: ?string}>, user_id: ?int}>
     */
    private function withPassagePaymentMethod(Ticket $ticket, array $data, array $classChanges, ?int $actorId): array
    {
        $paymentMethod = filled($data['payment_method'] ?? null) ? (string) $data['payment_method'] : null;
        $quotedLegIds = collect($classChanges)
            ->filter(fn (array $change): bool => array_key_exists('price', $change['attributes']))
            ->map(fn (array $change): int => $change['ticket']->id);

        if ($paymentMethod === null || $quotedLegIds->isEmpty() || $paymentMethod === (string) $ticket->payment_method) {
            return $classChanges;
        }

        if (! PaymentMethod::query()->where('code', $paymentMethod)->exists()) {
            throw ValidationException::withMessages(['payment_method' => 'Elegí un método de pago válido.']);
        }

        $legs = $ticket->passageTickets()->keyBy('id');

        foreach ($classChanges as $change) {
            if ($quotedLegIds->contains($change['ticket']->id)) {
                $legs->put($change['ticket']->id, $change['ticket']);
            }
        }

        foreach ($legs as $leg) {
            if ((string) $leg->payment_method === $paymentMethod) {
                continue;
            }

            $edit = [TicketEdit::FIELD_PAYMENT_METHOD, $leg->payment_method, $paymentMethod];
            $index = collect($classChanges)->search(fn (array $change): bool => $change['ticket']->id === $leg->id);

            if ($index === false) {
                $classChanges[] = ['ticket' => $leg, 'attributes' => ['payment_method' => $paymentMethod], 'edits' => [$edit], 'user_id' => $actorId];

                continue;
            }

            $classChanges[$index]['attributes']['payment_method'] = $paymentMethod;
            $classChanges[$index]['edits'][] = $edit;
        }

        return $classChanges;
    }

    /**
     * Cuánto pasaría a valer un boleto en el asiento de otra clase: el precio
     * de esa clase en el período vigente el día de la venta (si ya no está,
     * en el de hoy) más el seguro registrado si viaja con un menor. Así el
     * pasajero paga solo la diferencia entre clases, no el aumento de la
     * grilla desde su compra. `to_price` null: la clase no tiene precio.
     *
     * @return array{from_name: string, from_price: float, to_name: string, to_class_price: ?int, to_price: ?int}
     */
    public static function classChangeQuote(Ticket $ticket, Seat $seat): array
    {
        $seat->loadMissing('seatClass');
        $classId = $seat->seat_class_id;
        $soldAt = $ticket->sale?->sale_date ?? $ticket->sale?->created_at ?? $ticket->created_at ?? now();

        $classPrice = FixedTicketPrice::classPrice($classId, FixedTicketPrice::periodFor(Carbon::parse($soldAt)))
            ?? FixedTicketPrice::classPrice($classId, FixedTicketPrice::periodFor(today()));

        return [
            'from_name' => (string) ($ticket->seat_class_name ?? SeatClass::BASE_NAME),
            'from_price' => (float) $ticket->price,
            'to_name' => $seat->seatClass?->name ?? SeatClass::BASE_NAME,
            'to_class_price' => $classPrice,
            'to_price' => $classPrice === null ? null : $classPrice + ($ticket->travels_with_child ? (int) $ticket->child_insurance : 0),
        ];
    }

    /**
     * Guarda la clase nueva de cada tramo y, en un cambio de clase, el
     * precio en el historial y el total de las ventas tocadas.
     *
     * @param  list<array{ticket: Ticket, attributes: array<string, mixed>, edits: list<array{0: string, 1: ?string, 2: ?string}>, user_id: ?int}>  $classChanges
     */
    private function applyClassChanges(array $classChanges): void
    {
        $sales = [];

        foreach ($classChanges as $change) {
            $legTicket = Ticket::query()->lockForUpdate()->findOrFail($change['ticket']->id);
            $legTicket->forceFill($change['attributes'])->save();

            foreach ($change['edits'] as [$field, $old, $new]) {
                TicketEdit::create([
                    'ticket_id' => $legTicket->id,
                    'field' => $field,
                    'field_label' => EditTicketForm::fieldLabel($field),
                    'old_value' => $old,
                    'new_value' => $new,
                    'reason' => self::CLASS_CHANGE_REASON,
                    'user_id' => $change['user_id'],
                ]);
            }

            if (array_key_exists('price', $change['attributes']) && $legTicket->sale) {
                $sales[$legTicket->sale->id] = $legTicket->sale;
            }
        }

        foreach ($sales as $sale) {
            $sale->recalculateTotal();
        }
    }

    /** Monto como lo guarda el historial: sin ".0" si es entero, con centavos si los tiene. */
    private static function plainAmount(float $amount): string
    {
        return fmod($amount, 1.0) === 0.0 ? (string) (int) $amount : (string) $amount;
    }

    /**
     * Validar que el asiento exista y pertenezca al bus del viaje destino.
     */
    private function resolveSeat(mixed $seatId, Trip $trip, string $field): ?Seat
    {
        if (blank($seatId)) {
            return null;
        }

        $seat = Seat::query()->find((int) $seatId);

        if (! $seat) {
            throw ValidationException::withMessages([$field => 'El asiento seleccionado no existe.']);
        }

        if ((int) $seat->bus_id !== (int) $trip->bus_id) {
            throw ValidationException::withMessages([$field => 'El asiento seleccionado no pertenece al colectivo del viaje destino.']);
        }

        return $seat;
    }

    /**
     * Datetime en una parada de un viaje: llegada (useArrival) o salida.
     */
    private function getStopDatetime(Trip $trip, int $locationId, bool $useArrival = false)
    {
        if (! $trip->route || ! $trip->schedule) {
            return null;
        }

        $time = $useArrival
            ? $trip->route->getArrivalTimeForStop($locationId, $trip->schedule)
            : $trip->route->getDepartureTimeForStop($locationId, $trip->schedule);

        if (! $time) {
            return null;
        }

        return $trip->trip_date->copy()->setTimeFromTimeString($time->format('H:i:s'));
    }

    /**
     * Buscar el boleto hermano que representa el tramo de vuelta del mismo
     * pasajero en la misma venta.
     *
     * Es la fuente de verdad del viaje de vuelta: en una venta mixta con la ida
     * pendiente, el viaje de vuelta ya existe en este registro aunque el
     * `return_trip_id` de la ida nunca se haya escrito.
     */
    private function findReturnLegTicket(Ticket $ticket, bool $lockForUpdate = false): ?Ticket
    {
        return Ticket::query()
            ->where('sale_id', $ticket->sale_id)
            ->where('passenger_id', $ticket->passenger_id)
            ->where('is_return_leg', true)
            ->whereNull('deleted_at')
            ->when($lockForUpdate, fn ($query) => $query->lockForUpdate())
            ->first();
    }

    /**
     * Buscar el boleto de ida del mismo pasajero en la misma venta.
     */
    private function findOutboundTicket(Ticket $returnLegTicket): ?Ticket
    {
        return Ticket::query()
            ->where('sale_id', $returnLegTicket->sale_id)
            ->where('passenger_id', $returnLegTicket->passenger_id)
            ->where('is_round_trip', true)
            ->where('is_return_leg', false)
            ->whereNull('deleted_at')
            ->first();
    }

    private function assertTicketIsReschedulable(Ticket $ticket): void
    {
        if ($ticket->trashed()) {
            throw ValidationException::withMessages(['ticket' => 'No se puede reprogramar un boleto eliminado.']);
        }

        // Los boletos vendidos sin fecha (trip_id NULL, permiso
        // `tickets.vender_sin_fecha`) también son reprogramables: esta
        // operación les asigna su primera fecha/horario y asiento.
    }

    /**
     * Rechaza una fecha sin servicio en la ruta del horario elegido
     * (App\Support\ServiceDays). Sin horario rige la regla sin ruta; el
     * horario se valida después.
     *
     * @throws ValidationException
     */
    private function assertServiceDay(mixed $date, string $field, bool $allowBypass, mixed $scheduleId): void
    {
        $routeId = filled($scheduleId) ? Schedule::query()->whereKey($scheduleId)->value('route_id') : null;
        $reason = ServiceDays::blockReason($date, $allowBypass, $routeId !== null ? [(int) $routeId] : null);

        if ($reason !== null) {
            throw ValidationException::withMessages([$field => $reason]);
        }
    }

    private function validatePermissions(): void
    {
        // En realidad quiero validar si tiene permiso de reprogramar boletos
        if (! Auth::check() || ! Auth::user()->can('tickets.reschedule')) {
            throw ValidationException::withMessages(['user' => 'No tienes permisos para reprogramar boletos.']);
        }
    }

    private function isUniqueSeatViolation(QueryException $e): bool
    {
        return SeatConflict::isActiveSeatViolation($e);
    }

    /**
     * Autor de la reprogramación para la auditoría: un cliente (sin usuario) o
     * un usuario del panel.
     *
     * @return array{user_id: ?int, actor_type: string, client_id: ?int}
     */
    private function actorAttributes(?int $actorId, ?int $clientId): array
    {
        if ($clientId !== null) {
            return ['user_id' => null, 'actor_type' => TicketDateChange::ACTOR_CLIENT, 'client_id' => $clientId];
        }

        return ['user_id' => $actorId, 'actor_type' => TicketDateChange::ACTOR_USER, 'client_id' => null];
    }
}
