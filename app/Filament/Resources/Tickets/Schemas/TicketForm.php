<?php

namespace App\Filament\Resources\Tickets\Schemas;

use App\Filament\Resources\Tickets\Pages\CreateTicket;
use App\Filament\Tables\ClientsPickerTable;
use App\Models\Bus;
use App\Models\Clients;
use App\Models\PaymentMethod;
use App\Models\Route;
use App\Models\RouteStop;
use App\Models\Schedule;
use App\Models\Seat;
use App\Models\SeatReservation;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\Trip;
use App\Services\TripTimesService;
use App\Support\FixedTicketPrice;
use App\Support\LiveValidation;
use App\Support\Permissions;
use App\Support\SaleCutoff;
use App\Support\ServiceDays;
use App\Support\TripPassengerConflicts;
use Carbon\Carbon;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TableSelect;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ViewField;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Livewire\Component as LivewireComponent;

class TicketForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->schema([
            Wizard::make([
                Step::make('Buscar viaje')
                    ->afterValidation(function (Get $get, Set $set, LivewireComponent $livewire) {
                        // Venta sin fecha (permiso `tickets.vender_sin_fecha`):
                        // los tramos marcados no resuelven viaje ni asiento acá.
                        $sellWithoutDateIda = (bool) $get('sell_without_date_ida');
                        $sellWithoutDateVuelta = (bool) $get('sell_without_date_vuelta');

                        // Verificar automáticamente el viaje de ida si no se ha verificado
                        $tripId = $get('trip_id');
                        $tripSearchStatus = $get('trip_search_status');

                        if (! $sellWithoutDateIda && (blank($tripId) || $tripSearchStatus !== 'available')) {
                            // Intentar verificar el viaje de ida automáticamente
                            $originId = $get('origin_location_id');
                            $destinationId = $get('destination_location_id');
                            $scheduleId = $get('schedule_id');
                            $departureDate = $get('departure_date');
                            $passengersCount = $get('passengers_count');

                            if (! blank($originId) && ! blank($destinationId) && ! blank($scheduleId) && ! blank($departureDate) && ! blank($passengersCount)) {
                                // Implementar lógica de búsqueda directamente
                                try {
                                    // Formatear la fecha correctamente (Y-m-d)
                                    $tripDate = is_string($departureDate)
                                        ? $departureDate
                                        : (is_object($departureDate)
                                            ? $departureDate->format('Y-m-d')
                                            : \Carbon\Carbon::parse($departureDate)->format('Y-m-d'));

                                    // Buscar o crear el viaje
                                    $result = Trip::findOrCreateForBooking(
                                        $scheduleId,
                                        $tripDate,
                                        $originId,
                                        $destinationId
                                    );

                                    if ($result['trip']) {
                                        $trip = $result['trip'];
                                        $requiredSeats = (int) $passengersCount;
                                        $availableSeats = $trip->availableSeatsCountForSession(session()->getId());

                                        // Validar disponibilidad de asientos
                                        if ($availableSeats >= $requiredSeats) {
                                            // Viaje encontrado con suficientes asientos
                                            $set('trip_id', $trip->id);
                                            $set('trip_search_status', 'available');
                                            $set('trip_available_seats', $availableSeats);

                                            // Notificar éxito
                                            /*                                             Notification::make()
                                                ->title('Viaje de ida disponible')
                                                ->icon('heroicon-m-check-circle')
                                                ->body("Viaje de ida verificado. Asientos disponibles: {$availableSeats}")
                                                ->success()
                                                ->send(); */
                                        } else {
                                            // Asientos insuficientes
                                            Notification::make()
                                                ->title('Asientos insuficientes')
                                                ->icon('heroicon-m-exclamation-triangle')
                                                ->body("El viaje tiene {$availableSeats} asiento(s) disponible(s), pero necesita {$requiredSeats}.")
                                                ->warning()
                                                ->send();

                                            $set('trip_id', $trip->id);
                                            $set('trip_search_status', 'insufficient_seats');
                                            $set('trip_available_seats', $availableSeats);
                                        }
                                    } else {
                                        // Error al buscar viaje
                                        Notification::make()
                                            ->title('Error al buscar viaje')
                                            ->icon('heroicon-m-x-circle')
                                            ->body($result['message'])
                                            ->danger()
                                            ->send();

                                        $set('trip_id', null);
                                    }
                                } catch (\Exception $e) {
                                    Notification::make()
                                        ->title('Error')
                                        ->icon('heroicon-m-x-circle')
                                        ->body('Error al buscar viaje: '.$e->getMessage())
                                        ->danger()
                                        ->send();
                                }

                                // Obtener los valores actualizados
                                $tripId = $get('trip_id');
                                $tripSearchStatus = $get('trip_search_status');
                            }
                        }

                        // Validar que se haya seleccionado un viaje de ida
                        // (no aplica al tramo vendido sin fecha)
                        if (blank($tripId) && ! $sellWithoutDateIda) {
                            Notification::make()
                                ->title('Viaje de ida requerido')
                                ->body('Debe buscar un viaje de ida antes de continuar.')
                                ->warning()
                                ->send();
                            throw new Halt;
                        }

                        // Validar que el viaje tenga estado 'available'
                        if (! $sellWithoutDateIda && $tripSearchStatus !== 'available') {
                            Notification::make()
                                ->icon('heroicon-m-exclamation-triangle')
                                ->title('Viaje de ida no disponible')
                                ->body('Debe buscar un viaje de ida disponible antes de continuar.')
                                ->warning()
                                ->send();
                            throw new Halt;
                        }

                        // Venta fuera de término (SaleCutoff): sin el permiso
                        // `tickets.vender_pasado_limite` no se venden días
                        // anteriores ni salidas fuera de la ventana de horas.
                        // Se corta ya en el paso 1 (y no sólo al crear) para no
                        // llegar al resumen para que falle. La edición de un
                        // boleto existente no está limitada.
                        if ($livewire instanceof CreateTicket) {
                            $violation = SaleCutoff::blockReasonForTrip(
                                blank($tripId) ? null : Trip::find($tripId),
                                $get('origin_location_id'),
                                'ida',
                            );

                            if ($violation !== null) {
                                Notification::make()
                                    ->title('Venta fuera de término')
                                    ->icon('heroicon-m-clock')
                                    ->danger()
                                    ->persistent()
                                    ->body($violation)
                                    ->send();
                                throw new Halt;
                            }
                        }

                        // Si está marcado como viaje de ida y vuelta, verificar automáticamente el viaje de vuelta
                        $isRoundTrip = $get('is_round_trip');
                        if ($isRoundTrip) {
                            $returnTripId = $get('return_trip_id');
                            $returnTripSearchStatus = $get('return_trip_search_status');

                            if (blank($returnTripId) || $returnTripSearchStatus !== 'available') {
                                // Intentar verificar el viaje de vuelta automáticamente
                                $returnDate = $get('return_date');
                                $returnScheduleId = $get('return_schedule_id');
                                $originId = $get('origin_location_id');
                                $destinationId = $get('destination_location_id');
                                $passengersCount = $get('passengers_count');

                                if (! blank($returnDate) && ! blank($returnScheduleId)) {
                                    // Implementar lógica de búsqueda de vuelta directamente
                                    try {
                                        // Formatear la fecha correctamente
                                        $returnDateFormatted = is_string($returnDate)
                                            ? $returnDate
                                            : (is_object($returnDate)
                                                ? $returnDate->format('Y-m-d')
                                                : \Carbon\Carbon::parse($returnDate)->format('Y-m-d'));

                                        // Buscar o crear el viaje de vuelta usando el horario seleccionado
                                        $result = Trip::findOrCreateForBooking(
                                            $returnScheduleId,
                                            $returnDateFormatted,
                                            $destinationId, // Origen de vuelta = destino de ida
                                            $originId // Destino de vuelta = origen de ida
                                        );

                                        if ($result['trip']) {
                                            $trip = $result['trip'];
                                            $requiredSeats = (int) $passengersCount;
                                            $availableSeats = $trip->availableSeatsCountForSession(session()->getId());

                                            // Validar disponibilidad de asientos
                                            if ($availableSeats >= $requiredSeats) {
                                                // Viaje de vuelta encontrado con suficientes asientos
                                                $set('return_trip_id', $trip->id);
                                                $set('return_trip_search_status', 'available');
                                                $set('return_trip_available_seats', $availableSeats);

                                                // Notificar éxito
                                                /*                                                Notification::make()
                                                    ->title('Viaje de vuelta verificado')
                                                    ->icon('heroicon-m-check-circle')
                                                    ->body("Viaje de vuelta disponible. Asientos disponibles: {$availableSeats}")
                                                    ->success()
                                                    ->send(); */
                                            } else {
                                                // Asientos insuficientes para vuelta
                                                $set('return_trip_id', $trip->id);
                                                $set('return_trip_search_status', 'insufficient_seats');
                                                $set('return_trip_available_seats', $availableSeats);

                                                // Notificar asientos insuficientes
                                                Notification::make()
                                                    ->title('Asientos insuficientes para vuelta')
                                                    ->icon('heroicon-m-exclamation-triangle')
                                                    ->body("El viaje de vuelta tiene {$availableSeats} asiento(s) disponible(s), pero necesita {$requiredSeats}.")
                                                    ->warning()
                                                    ->send();
                                            }
                                        } else {
                                            // Error al buscar viaje de vuelta
                                            Notification::make()
                                                ->title('Error al buscar viaje de vuelta')
                                                ->icon('heroicon-m-x-circle')
                                                ->body($result['message'])
                                                ->danger()
                                                ->send();

                                            $set('return_trip_id', null);
                                        }
                                    } catch (\Exception $e) {
                                        Notification::make()
                                            ->title('Error')
                                            ->icon('heroicon-m-x-circle')
                                            ->body('Error al buscar viaje de vuelta: '.$e->getMessage())
                                            ->danger()
                                            ->send();
                                    }

                                    // Obtener los valores actualizados
                                    $returnTripId = $get('return_trip_id');
                                    $returnTripSearchStatus = $get('return_trip_search_status');
                                }
                            }

                            // Validar que se haya seleccionado un viaje de vuelta
                            // (no aplica al tramo de vuelta vendido sin fecha)
                            if (blank($returnTripId) && ! $sellWithoutDateVuelta) {
                                Notification::make()
                                    ->title('Viaje de vuelta requerido')
                                    ->body('Debe buscar un viaje de vuelta antes de continuar.')
                                    ->warning()
                                    ->send();
                                throw new Halt;
                            }

                            // Validar que el viaje de vuelta tenga estado 'available'
                            if (! $sellWithoutDateVuelta && $returnTripSearchStatus !== 'available') {
                                Notification::make()
                                    ->title('Viaje de vuelta no disponible')
                                    ->body('Debe buscar un viaje de vuelta disponible antes de continuar.')
                                    ->warning()
                                    ->send();
                                throw new Halt;
                            }

                            // Venta fuera de término del tramo de vuelta
                            // (misma regla que la ida; sube en el destino de ida).
                            if ($livewire instanceof CreateTicket) {
                                $violation = SaleCutoff::blockReasonForTrip(
                                    blank($returnTripId) ? null : Trip::find($returnTripId),
                                    $get('destination_location_id'),
                                    'vuelta',
                                );

                                if ($violation !== null) {
                                    Notification::make()
                                        ->title('Venta fuera de término')
                                        ->icon('heroicon-m-clock')
                                        ->danger()
                                        ->persistent()
                                        ->body($violation)
                                        ->send();
                                    throw new Halt;
                                }
                            }
                        }

                        self::releaseAbandonedTrips($get, $set);
                    })
                    ->schema([
                        Grid::make(2)
                            ->schema([
                                Select::make('bus_id')
                                    ->label('Colectivo')
                                    ->options(fn (Get $get) => self::saleBusOptions($get('bus_id')))
                                    ->default(fn () => array_key_first(self::saleBusOptions(null)))
                                    ->required()->selectablePlaceholder(false)
                                    ->suffixAction(self::stopsAndTimesModal())
                                    ->live()
                                    ->afterStateUpdated(fn ($set) => [
                                        $set('origin_location_id', null),
                                        $set('destination_location_id', null),
                                        $set('schedule_id', null),
                                        $set('trip_id', null),
                                        $set('trip_search_status', null),
                                        $set('trip_available_seats', null),
                                        $set('return_trip_id', null),
                                        $set('return_trip_search_status', null),
                                        $set('return_trip_available_seats', null),
                                        $set('is_round_trip', false),
                                    ])
                                    ->validationMessages([
                                        'required' => 'Seleccione un colectivo',
                                    ]),

                                Select::make('passengers_count')
                                    ->label('Cantidad de pasajeros')
                                    ->required()
                                    ->default(1)
                                    ->live()
                                    // Límite de Parámetros > Venta: se lee en cada render y en
                                    // cada validación, así la emisión rechaza una cantidad que
                                    // superó un límite bajado con la venta abierta.
                                    ->options(fn (): array => collect(range(1, Setting::limitePasajerosVenta()))
                                        ->mapWithKeys(fn (int $count): array => [(string) $count => (string) $count])
                                        ->all())
                                    ->selectablePlaceholder(false)
                                    ->rule(fn (): string => 'in:'.implode(',', range(1, Setting::limitePasajerosVenta())))
                                    ->validationMessages([
                                        'required' => 'Ingrese la cantidad de pasajeros',
                                        'in' => fn (): string => 'La cantidad de pasajeros debe ser entre 1 y '.Setting::limitePasajerosVenta(),
                                    ])
                                    ->afterStateUpdated(function ($state, callable $set, Get $get) {

                                        // ---- Reset de búsqueda de viaje ----
                                        $set('trip_id', null);
                                        $set('trip_search_status', null);
                                        $set('trip_available_seats', null);
                                        $set('return_trip_id', null);
                                        $set('return_trip_search_status', null);
                                        $set('return_trip_available_seats', null);
                                        $set('is_round_trip', false);

                                        // ---- Ajustar array de pasajeros ----
                                        $required = (int) $state;
                                        $current = $get('passengers') ?? [];

                                        // Recortar si sobran
                                        if (count($current) > $required) {
                                            $current = array_slice($current, 0, $required);
                                        }

                                        // Expandir si faltan
                                        if (count($current) < $required) {
                                            for ($i = count($current); $i < $required; $i++) {
                                                $current[$i] = [
                                                    'passenger_number' => $i + 1,
                                                ];
                                            }
                                        }

                                        $set('passengers', $current);
                                    }),

                                Select::make('origin_location_id')
                                    ->label('Origen')
                                    ->required()
                                    ->disabled(fn (Get $get) => blank($get('bus_id')))
                                    ->placeholder(fn (Get $get) => blank($get('bus_id')) ? 'Seleccione un colectivo primero' : 'Seleccione origen')
                                    // Estilo según Parámetros > Venta: detallado = select con
                                    // buscador (solo con >10 paradas, con pocas estorba) y
                                    // paradas numeradas; simple = select nativo, lista plana.
                                    ->native(fn (): bool => ! self::detailedSelectors())
                                    ->searchable(fn (Get $get): bool => self::detailedSelectors() && self::hasEnoughOptionsToSearch(self::originOptions($get('bus_id'), true)))
                                    ->optionsLimit(100)
                                    ->options(fn (Get $get) => self::originOptions($get('bus_id'), self::detailedSelectors()))
                                    ->live()
                                    ->afterStateUpdated(fn ($set) => [
                                        $set('destination_location_id', null),
                                        $set('schedule_id', null),
                                        $set('trip_id', null),
                                        $set('trip_search_status', null),
                                        $set('trip_available_seats', null),
                                        $set('return_trip_id', null),
                                        $set('return_trip_search_status', null),
                                        $set('return_trip_available_seats', null),
                                        $set('is_round_trip', false),
                                    ])
                                    ->validationMessages([
                                        'required' => 'Seleccione un origen',
                                    ]),

                                Select::make('destination_location_id')
                                    ->label('Destino')
                                    ->required()
                                    ->disabled(fn (Get $get) => blank($get('origin_location_id')))->placeholder('Seleccione un origen primero')
                                    // Mismo criterio de estilo que Origen.
                                    ->native(fn (): bool => ! self::detailedSelectors())
                                    ->searchable(fn (Get $get): bool => self::detailedSelectors() && self::hasEnoughOptionsToSearch(self::destinationOptions($get('bus_id'), $get('origin_location_id'), true)))
                                    ->optionsLimit(100)
                                    ->options(fn (Get $get) => self::destinationOptions($get('bus_id'), $get('origin_location_id'), self::detailedSelectors()))
                                    ->live()
                                    ->afterStateUpdated(function (Set $set, Get $get) {
                                        $set('schedule_id', null);
                                        $set('trip_id', null);
                                        $set('trip_search_status', null);
                                        $set('trip_available_seats', null);
                                        $set('return_trip_id', null);
                                        $set('return_trip_search_status', null);
                                        $set('return_trip_available_seats', null);
                                        $set('is_round_trip', false);

                                        // Con un único horario disponible para el tramo elegido se
                                        // queda preseleccionado (default); con ninguno o más de uno,
                                        // el vendedor elige manualmente.
                                        $set('schedule_id', self::autoSelectedScheduleId($get));
                                    })
                                    ->validationMessages([
                                        'required' => 'Seleccione un destino',
                                    ]),

                                // Venta sin fecha (permiso `tickets.vender_sin_fecha`): el
                                // tramo marcado se emite sin viaje/asiento y la fecha/horario
                                // se le asignan después via `tickets.reschedule`. Por defecto
                                // el boleto se vende CON fecha: al activar el switch
                                // desaparecen los campos de fecha y horario. Feature flag de
                                // rollout: además del permiso, oculto mientras NINGÚN rol
                                // tenga el permiso asignado en la matriz (el superadmin lo
                                // trae implícito por bypass, no cuenta como encendido).
                                Toggle::make('sell_without_date_ida')
                                    ->label('Viaje de ida sin fecha')
                                    ->helperText(fn (): string => self::withoutDateHelperText())
                                    ->default(false)
                                    ->columnSpan(2)
                                    ->visible(fn (): bool => (bool) Auth::user()?->can('tickets.vender_sin_fecha')
                                        && Permissions::permissionGrantedToAnyRole('tickets.vender_sin_fecha'))
                                    ->live()
                                    ->afterStateUpdated(function ($state, Set $set) {
                                        if (! $state) {
                                            return;
                                        }

                                        // Sin fecha de ida: fuera viaje y asientos. El colectivo
                                        // se conserva: es obligatorio en toda venta.
                                        $set('departure_date', null);
                                        $set('schedule_id', null);
                                        $set('trip_id', null);
                                        $set('trip_search_status', null);
                                        $set('trip_available_seats', null);
                                        $set('seat_ids', []);
                                    }),

                                DatePicker::make('departure_date')
                                    ->label('Fecha de ida')
                                    ->visible(fn (Get $get) => ! (bool) $get('sell_without_date_ida'))
                                    ->required(fn (Get $get) => ! (bool) $get('sell_without_date_ida'))
                                    ->native(false)
                                    ->displayFormat('d/m/Y')
                                    ->minDate(fn () => SaleCutoff::minSelectableDate())
                                    ->closeOnDateSelection()
                                    // Días de servicio del tramo: bloquear una ruta (la ida) no
                                    // bloquea la fecha si otra ruta hace el mismo recorrido.
                                    ->disabledDates(fn (Get $get): array => ServiceDays::disabledTravelDatesForCurrentUser(self::segmentRouteIds($get)))
                                    ->helperText(fn (Get $get): ?string => self::serviceDayWarning($get('departure_date'), self::serviceDayRouteIds($get)))
                                    ->rules([fn (Get $get): Closure => self::serviceDayRule(self::serviceDayRouteIds($get))])
                                    ->live()->afterStateUpdated(function (Set $set, Get $get): void {
                                        $set('schedule_id', null); // Limpiar horario al cambiar fecha para revalidar horarios disponibles
                                        $set('trip_id', null);
                                        $set('trip_search_status', null);
                                        $set('trip_available_seats', null);
                                        $set('return_trip_id', null);
                                        $set('return_trip_search_status', null);
                                        $set('return_trip_available_seats', null);
                                        $set('is_round_trip', false);

                                        // Con un único horario disponible para la fecha elegida se
                                        // queda preseleccionado (default); con ninguno o más de uno,
                                        // el vendedor elige manualmente.
                                        $set('schedule_id', self::autoSelectedScheduleId($get));
                                    })
                                    ->validationMessages([
                                        'required' => 'Seleccione una fecha de ida',
                                        'after_or_equal' => 'No se venden pasajes para fechas anteriores a hoy.',
                                    ]),
                                Select::make('schedule_id')
                                    ->label('Horario de ida')
                                    ->key(function (Get $get) {
                                        // Remount forzado: sin esto el widget del select
                                        // no sincroniza el valor fijado programáticamente
                                        // (autoselección del horario único) porque wire:model
                                        // sólo sincroniza en cambios disparados por el usuario.
                                        return 'schedule_id.'.md5(json_encode([
                                            $get('bus_id'),
                                            $get('origin_location_id'),
                                            $get('destination_location_id'),
                                            $get('departure_date'),
                                            $get('schedule_id'),
                                        ]));
                                    })
                                    ->default(fn (Get $get) => self::autoSelectedScheduleId($get))
                                    ->visible(fn (Get $get) => ! (bool) $get('sell_without_date_ida'))
                                    ->required(fn (Get $get) => ! (bool) $get('sell_without_date_ida'))
                                    ->disabled(fn (Get $get) => blank($get('bus_id')) || blank($get('origin_location_id')) || blank($get('destination_location_id')) || blank($get('departure_date')))
                                    ->placeholder(function (Get $get) {
                                        if (blank($get('bus_id'))) {
                                            return 'Seleccione un colectivo primero';
                                        }
                                        if (blank($get('origin_location_id'))) {
                                            return 'Seleccione un origen primero';
                                        }
                                        if (blank($get('destination_location_id'))) {
                                            return 'Seleccione un destino primero';
                                        }
                                        if (blank($get('departure_date'))) {
                                            return 'Seleccione una fecha primero';
                                        }

                                        $schedules = Schedule::query()
                                            ->bookable()
                                            ->whereHas('route', fn ($q) => $q->whereIn('bus_id', self::lineBusIds($get('bus_id'))))
                                            ->whereHas('route.stops', fn ($q) => $q->where('location_id', $get('origin_location_id')))
                                            ->whereHas('route.stops', fn ($q) => $q->where('location_id', $get('destination_location_id')))
                                            ->get()
                                            ->map(fn (Schedule $schedule): Schedule => $schedule->forDate($get('departure_date')))
                                            ->filter(function ($schedule) use ($get) {
                                                if (
                                                    ! $schedule->route->isValidSegment(
                                                        $get('origin_location_id'),
                                                        $get('destination_location_id')
                                                    )
                                                ) {
                                                    return false;
                                                }

                                                return true;
                                            })
                                            // Venta fuera de término (misma condición que en options)
                                            ->filter(fn ($schedule) => SaleCutoff::blockReasonForSchedule(
                                                $get('departure_date'),
                                                $schedule,
                                                $get('origin_location_id'),
                                            ) === null);

                                        $schedules = self::withServiceOn($schedules, $get('departure_date'));

                                        if ($schedules->isEmpty()) {
                                            return 'No hay horarios disponibles para esta ruta';
                                        }

                                        return 'Seleccione un horario';
                                    })

                                    ->options(function (Get $get) {
                                        if (blank($get('bus_id')) || blank($get('origin_location_id')) || blank($get('destination_location_id')) || blank($get('departure_date'))) {
                                            return [];
                                        }

                                        $schedules = Schedule::query()
                                            ->bookable()
                                            ->whereHas('route', fn ($q) => $q->whereIn('bus_id', self::lineBusIds($get('bus_id'))))
                                            ->whereHas('route.stops', fn ($q) => $q->where('location_id', $get('origin_location_id')))
                                            ->whereHas('route.stops', fn ($q) => $q->where('location_id', $get('destination_location_id')))
                                            ->with('route.bus')
                                            ->get()
                                            ->map(fn (Schedule $schedule): Schedule => $schedule->forDate($get('departure_date')))
                                            ->filter(function ($schedule) use ($get) {
                                                // Validar que el segmento origen-destino sea válido para esta ruta
                                                if (
                                                    ! $schedule->route->isValidSegment(
                                                        $get('origin_location_id'),
                                                        $get('destination_location_id')
                                                    )
                                                ) {
                                                    return false;
                                                }

                                                return true;
                                            })
                                            // Venta fuera de término: sin el permiso no se
                                            // listan fechas anteriores ni salidas ya vencidas.
                                            ->filter(fn ($schedule) => SaleCutoff::blockReasonForSchedule(
                                                $get('departure_date'),
                                                $schedule,
                                                $get('origin_location_id'),
                                            ) === null)
                                            ->sortBy(fn ($schedule) => $schedule->display_name, SORT_NATURAL | SORT_FLAG_CASE);

                                        $schedules = self::withServiceOn($schedules, $get('departure_date'));

                                        if ($schedules->isEmpty()) {
                                            return [];
                                        }

                                        return $schedules->mapWithKeys(fn ($schedule) => [
                                            $schedule->id => self::scheduleOptionLabel($schedule),
                                        ]);
                                    })
                                    ->helperText(function (Get $get) {
                                        if (blank($get('bus_id')) || blank($get('origin_location_id')) || blank($get('destination_location_id')) || blank($get('departure_date'))) {
                                            return null;
                                        }

                                        $departureDate = $get('departure_date');
                                        $now = Carbon::now();

                                        $schedules = Schedule::query()
                                            ->bookable()
                                            ->whereHas('route', fn ($q) => $q->whereIn('bus_id', self::lineBusIds($get('bus_id'))))
                                            ->whereHas('route.stops', fn ($q) => $q->where('location_id', $get('origin_location_id')))
                                            ->whereHas('route.stops', fn ($q) => $q->where('location_id', $get('destination_location_id')))
                                            ->get()
                                            ->map(fn (Schedule $schedule): Schedule => $schedule->forDate($get('departure_date')))
                                            ->filter(function ($schedule) use ($get) {
                                                if (
                                                    ! $schedule->route->isValidSegment(
                                                        $get('origin_location_id'),
                                                        $get('destination_location_id')
                                                    )
                                                ) {
                                                    return false;
                                                }

                                                return true;
                                            });

                                        if ($schedules->isEmpty()) {
                                            return 'Por favor, seleccione otra combinación de origen y destino.';
                                        }

                                        // Si se seleccionó un horario cuya salida ya pasó, mostrar advertencia
                                        if ($get('schedule_id') && $departureDate) {
                                            $departure = is_string($departureDate) ? Carbon::parse($departureDate) : $departureDate;
                                            $schedule = Schedule::find($get('schedule_id'))?->forDate($departureDate);
                                            if ($schedule?->departure_time) {
                                                $departureDateTime = $departure->copy()->setTimeFromTimeString($schedule->departure_time->format('H:i:s'));
                                                if ($departureDateTime->lte($now)) {
                                                    return 'Atención: la hora de salida de este viaje ya pasó.';
                                                }
                                            }
                                        }

                                        return null;
                                    })
                                    ->live()
                                    ->afterStateUpdated(fn (Set $set, Get $get) => [
                                        $set('trip_id', null),
                                        $set('trip_search_status', null),
                                        $set('trip_available_seats', null),
                                        // Al cambiar el horario de ida se recalcula el de vuelta:
                                        // con un único horario de vuelta disponible se queda
                                        // preseleccionado; con ninguno o más de uno, manual.
                                        $set('return_schedule_id', self::autoSelectedScheduleId($get, 'vuelta')),
                                        $set('return_trip_id', null),
                                        $set('return_trip_search_status', null),
                                        $set('return_trip_available_seats', null),
                                        $set('is_round_trip', false),
                                    ])
                                    ->validationMessages([
                                        'required' => 'Seleccione un horario',
                                    ]),

                            ]),

                        // Campos Hidden para almacenar el estado de la búsqueda
                        Hidden::make('trip_id')
                            ->afterStateUpdated(function ($state, callable $set) {
                                $set('seat_ids', []);
                            })
                            ->live(),
                        Hidden::make('trip_search_status')
                            ->live(),
                        Hidden::make('trip_available_seats')
                            ->live(),
                        Hidden::make('return_schedule_id')
                            ->live(),
                        Hidden::make('return_trip_id')
                            ->afterStateUpdated(function ($state, callable $set) {
                                $set('return_seat_ids', []);
                            })
                            ->live(),
                        Hidden::make('return_trip_search_status')
                            ->live(),
                        Hidden::make('return_trip_available_seats')
                            ->live(),
                        Hidden::make('reserved_trip_id'),
                        // Configuración del precio fijo al abrir la venta: el precio
                        // mostrado sale de acá y la emisión la compara con la vigente.
                        Hidden::make('fixed_price_snapshot')
                            ->default(fn (): string => FixedTicketPrice::snapshot()),
                        Hidden::make('reserved_return_trip_id'),

                        ViewField::make('search_trip_button')
                            ->label('')
                            ->view('tickets.search-trip-button')
                            ->visible(false),

                        Toggle::make('is_round_trip')
                            ->label('Diferido')
                            ->live()
                            ->afterStateUpdated(function ($state, Get $get, Set $set) {

                                if (! $state) {
                                    $set('return_date', null);
                                    $set('return_schedule_id', null);
                                    $set('return_trip_id', null);
                                    $set('return_trip_search_status', null);
                                    $set('return_trip_available_seats', null);
                                    // La vuelta sin fecha sólo existe con ida y vuelta.
                                    $set('sell_without_date_vuelta', false);

                                    return;
                                }

                                // Cuando se activa el diferido, primero verificar si hay viaje de ida
                                $tripId = $get('trip_id');
                                $tripSearchStatus = $get('trip_search_status');

                                // Si no hay viaje de ida disponible, buscarlo automáticamente
                                // (con ida sin fecha no hay viaje que buscar).
                                if (! (bool) $get('sell_without_date_ida') && (blank($tripId) || $tripSearchStatus !== 'available')) {
                                    $originId = $get('origin_location_id');
                                    $destinationId = $get('destination_location_id');
                                    $scheduleId = $get('schedule_id');
                                    $departureDate = $get('departure_date');
                                    $passengersCount = $get('passengers_count');

                                    if (! blank($originId) && ! blank($destinationId) && ! blank($scheduleId) && ! blank($departureDate) && ! blank($passengersCount)) {
                                        // Buscar viaje de ida
                                        try {
                                            // Formatear la fecha correctamente (Y-m-d)
                                            $tripDate = is_string($departureDate)
                                                ? $departureDate
                                                : (is_object($departureDate)
                                                    ? $departureDate->format('Y-m-d')
                                                    : \Carbon\Carbon::parse($departureDate)->format('Y-m-d'));

                                            // Buscar o crear el viaje
                                            $result = Trip::findOrCreateForBooking(
                                                $scheduleId,
                                                $tripDate,
                                                $originId,
                                                $destinationId
                                            );

                                            if ($result['trip']) {
                                                $trip = $result['trip'];
                                                $requiredSeats = (int) $passengersCount;
                                                $availableSeats = $trip->availableSeatsCountForSession(session()->getId());

                                                // Validar disponibilidad de asientos
                                                if ($availableSeats >= $requiredSeats) {
                                                    // Viaje encontrado con suficientes asientos
                                                    $set('trip_id', $trip->id);
                                                    $set('trip_search_status', 'available');
                                                    $set('trip_available_seats', $availableSeats);
                                                } else {
                                                    // Asientos insuficientes
                                                    Notification::make()
                                                        ->title('Asientos insuficientes')
                                                        ->icon('heroicon-m-exclamation-triangle')
                                                        ->body("El viaje tiene {$availableSeats} asiento(s) disponible(s), pero necesita {$requiredSeats}.")
                                                        ->warning()
                                                        ->send();

                                                    // Apagar el checkbox y limpiar
                                                    $set('is_round_trip', false);

                                                    return;
                                                }
                                            } else {
                                                // Error al buscar viaje
                                                Notification::make()
                                                    ->title('No se encontró viaje de ida')
                                                    ->icon('heroicon-m-x-circle')
                                                    ->body($result['message'])
                                                    ->danger()
                                                    ->send();

                                                // Apagar el checkbox
                                                $set('is_round_trip', false);

                                                return;
                                            }
                                        } catch (\Exception $e) {
                                            Notification::make()
                                                ->title('Error al buscar viaje de ida')
                                                ->icon('heroicon-m-x-circle')
                                                ->body('Error al buscar viaje: '.$e->getMessage())
                                                ->danger()
                                                ->send();

                                            // Apagar el checkbox
                                            $set('is_round_trip', false);

                                            return;
                                        }
                                    } else {
                                        // No hay datos completos para buscar viaje de ida
                                        Notification::make()
                                            ->title('Datos incompletos')
                                            ->icon('heroicon-m-exclamation-triangle')
                                            ->body('Complete todos los campos del viaje de ida antes de activar Diferido.')
                                            ->warning()
                                            ->send();

                                        // Apagar el checkbox
                                        $set('is_round_trip', false);

                                        return;
                                    }
                                }

                                // Ahora que tenemos viaje de ida, verificar la ruta de vuelta
                                $route = Route::query()
                                    ->where('is_active', true)
                                    ->whereHas(
                                        'stops',
                                        fn ($q) => $q->where('location_id', $get('destination_location_id'))
                                    )
                                    ->whereHas(
                                        'stops',
                                        fn ($q) => $q->where('location_id', $get('origin_location_id'))
                                    )
                                    ->first();

                                if (! $route) {
                                    Notification::make()
                                        ->title('Ruta de vuelta inexistente')
                                        ->danger()
                                        ->send();

                                    $set('is_round_trip', false);
                                } else {
                                    // Verificar si hay datos para buscar el viaje de vuelta automáticamente
                                    $returnDate = $get('return_date');
                                    $returnScheduleId = $get('return_schedule_id');
                                    $originId = $get('origin_location_id');
                                    $destinationId = $get('destination_location_id');
                                    $passengersCount = $get('passengers_count');

                                    if (! blank($returnDate) && ! blank($returnScheduleId)) {
                                        // Implementar lógica de búsqueda de vuelta directamente
                                        try {
                                            // Formatear la fecha correctamente
                                            $returnDateFormatted = is_string($returnDate)
                                                ? $returnDate
                                                : (is_object($returnDate)
                                                    ? $returnDate->format('Y-m-d')
                                                    : \Carbon\Carbon::parse($returnDate)->format('Y-m-d'));

                                            // Buscar o crear el viaje de vuelta usando el horario seleccionado
                                            $result = Trip::findOrCreateForBooking(
                                                $returnScheduleId,
                                                $returnDateFormatted,
                                                $destinationId, // Origen de vuelta = destino de ida
                                                $originId // Destino de vuelta = origen de ida
                                            );

                                            if ($result['trip']) {
                                                $trip = $result['trip'];
                                                $requiredSeats = (int) $passengersCount;
                                                $availableSeats = $trip->availableSeatsCountForSession(session()->getId());

                                                // Validar disponibilidad de asientos
                                                if ($availableSeats >= $requiredSeats) {
                                                    // Viaje de vuelta encontrado con suficientes asientos
                                                    $set('return_trip_id', $trip->id);
                                                    $set('return_trip_search_status', 'available');
                                                    $set('return_trip_available_seats', $availableSeats);
                                                } else {
                                                    // Asientos insuficientes para vuelta
                                                    $set('return_trip_id', $trip->id);
                                                    $set('return_trip_search_status', 'insufficient_seats');
                                                    $set('return_trip_available_seats', $availableSeats);
                                                }
                                            } else {
                                                // Error al buscar viaje de vuelta
                                                $set('return_trip_id', null);
                                            }
                                        } catch (\Exception $e) {
                                            Notification::make()
                                                ->title('Error')
                                                ->icon('heroicon-m-x-circle')
                                                ->body('Error al buscar viaje de vuelta: '.$e->getMessage())
                                                ->danger()
                                                ->send();
                                        }
                                    }
                                }
                            }),

                        // Vuelta sin fecha (permiso `tickets.vender_sin_fecha`): el
                        // switch vive justo arriba de la fecha de vuelta; al activarlo
                        // desaparecen los campos de fecha y horario de vuelta.
                        Grid::make(2)
                            ->schema([
                                Toggle::make('sell_without_date_vuelta')
                                    ->label('Viaje de vuelta sin fecha')
                                    ->helperText(fn (): string => self::withoutDateHelperText())
                                    ->default(false)
                                    ->columnSpan(2)
                                    ->visible(fn (Get $get): bool => (bool) $get('is_round_trip')
                                        && (bool) Auth::user()?->can('tickets.vender_sin_fecha')
                                        && Permissions::permissionGrantedToAnyRole('tickets.vender_sin_fecha'))
                                    ->live()
                                    ->afterStateUpdated(function ($state, Set $set) {
                                        if (! $state) {
                                            return;
                                        }

                                        // Sin fecha de vuelta: fuera viaje y asientos de vuelta.
                                        $set('return_date', null);
                                        $set('return_schedule_id', null);
                                        $set('return_trip_id', null);
                                        $set('return_trip_search_status', null);
                                        $set('return_trip_available_seats', null);
                                        $set('return_seat_ids', []);
                                    }),

                                DatePicker::make('return_date')
                                    ->label('Fecha de vuelta')
                                    ->required()
                                    ->native(false)
                                    ->displayFormat('d/m/Y')
                                    ->closeOnDateSelection()
                                    ->minDate(function (Get $get) {
                                        $departureDate = $get('departure_date');
                                        if (! $departureDate) {
                                            return now()->startOfDay();
                                        }

                                        // La fecha mínima es la fecha de salida
                                        $date = is_string($departureDate)
                                            ? Carbon::parse($departureDate)
                                            : $departureDate;

                                        return $date->startOfDay();
                                    })
                                    ->disabledDates(fn (Get $get): array => ServiceDays::disabledTravelDatesForCurrentUser(self::segmentRouteIds($get, 'vuelta')))
                                    ->helperText(fn (Get $get): ?string => self::serviceDayWarning($get('return_date'), self::serviceDayRouteIds($get, 'vuelta')))
                                    ->rules([fn (Get $get): Closure => self::serviceDayRule(self::serviceDayRouteIds($get, 'vuelta'))])
                                    /*                                     ->helperText(function (Get $get) {
                                                                            $departureDate = $get('departure_date');
                                                                            if ($departureDate) {
                                                                                $date = is_string($departureDate) ? Carbon::parse($departureDate) : $departureDate;
                                                                                return 'Debe ser igual o posterior a la fecha de ida (' . $date->format('d/m/Y') . '). Solo días laborables (lunes a viernes).';
                                                                            }
                                                                            return 'Debe ser igual o posterior a la fecha de ida. Solo días laborables (lunes a viernes).';
                                                                        }) */
                                    ->validationMessages([
                                        'after_or_equal' => 'La fecha de vuelta debe ser igual o posterior a la fecha de ida.',
                                        'required' => 'Seleccione una fecha de vuelta',
                                    ])
                                    ->rule('after_or_equal:departure_date')
                                    ->visible(fn (Get $get) => $get('is_round_trip') && ! (bool) $get('sell_without_date_vuelta'))
                                    ->live()->afterStateUpdated(function (Set $set, Get $get): void {
                                        $set('return_schedule_id', null);
                                        $set('return_trip_id', null);
                                        $set('return_trip_search_status', null);
                                        $set('return_trip_available_seats', null);

                                        // Con un único horario de vuelta disponible (respetando la
                                        // regla de mismo día: salir después del horario de ida) se
                                        // queda preseleccionado; con ninguno o más de uno, manual.
                                        $set('return_schedule_id', self::autoSelectedScheduleId($get, 'vuelta'));
                                    }),

                                Select::make('return_schedule_id')
                                    ->label('Horario de vuelta')
                                    ->key(function (Get $get) {
                                        // Remount forzado igual que en el horario de ida.
                                        return 'return_schedule_id.'.md5(json_encode([
                                            $get('bus_id'),
                                            $get('origin_location_id'),
                                            $get('destination_location_id'),
                                            $get('schedule_id'),
                                            $get('return_date'),
                                            $get('return_schedule_id'),
                                        ]));
                                    })
                                    ->default(fn (Get $get) => self::autoSelectedScheduleId($get, 'vuelta'))
                                    ->required(fn (Get $get) => ! (bool) $get('sell_without_date_vuelta'))
                                    ->visible(fn (Get $get) => $get('is_round_trip') && ! (bool) $get('sell_without_date_vuelta'))
                                    ->disabled(fn (Get $get) => blank($get('return_date')))
                                    ->placeholder(function (Get $get) {
                                        if (blank($get('return_date'))) {
                                            return 'Seleccione la fecha de vuelta primero';
                                        }
                                        if (blank($get('destination_location_id')) || blank($get('origin_location_id'))) {
                                            return 'Seleccione origen y destino primero';
                                        }

                                        $departureScheduleId = $get('schedule_id');
                                        $departureDate = $get('departure_date');
                                        $returnDate = $get('return_date');

                                        // Obtener el horario de ida seleccionado para comparar el departure_time
                                        $departureSchedule = null;
                                        $departureTime = null;
                                        if ($departureScheduleId) {
                                            $departureSchedule = Schedule::find($departureScheduleId)?->forDate($departureDate);
                                            if ($departureSchedule && $departureSchedule->departure_time) {
                                                $departureTime = $departureSchedule->departure_time;
                                            }
                                        }

                                        // Verificar si las fechas son el mismo día
                                        $isSameDay = false;
                                        if ($departureDate && $returnDate) {
                                            $departure = is_string($departureDate) ? Carbon::parse($departureDate) : $departureDate;
                                            $return = is_string($returnDate) ? Carbon::parse($returnDate) : $returnDate;
                                            $isSameDay = $departure->format('Y-m-d') === $return->format('Y-m-d');
                                        }

                                        // Buscar rutas que conecten el destino (origen de vuelta) con el origen (destino de vuelta)
                                        $schedules = Schedule::query()
                                            ->bookable()
                                            ->whereHas('route.stops', fn ($q) => $q->where('location_id', $get('destination_location_id')))
                                            ->whereHas('route.stops', fn ($q) => $q->where('location_id', $get('origin_location_id')))
                                            ->get()
                                            ->map(fn (Schedule $schedule): Schedule => $schedule->forDate($get('return_date')))
                                            ->filter(function ($schedule) use ($get) {
                                                return $schedule->route->isValidSegment(
                                                    $get('destination_location_id'),
                                                    $get('origin_location_id')
                                                );
                                            })
                                            ->sortBy(fn ($schedule) => $schedule->display_name, SORT_NATURAL | SORT_FLAG_CASE);

                                        // Si es el mismo día y hay un horario de ida seleccionado, filtrar por departure_time
                                        if ($isSameDay && $departureTime) {
                                            $schedules = $schedules->filter(function ($schedule) use ($departureTime) {
                                                if (! $schedule->departure_time) {
                                                    return false;
                                                }
                                                $scheduleTime = Carbon::parse($schedule->departure_time)->format('H:i:s');
                                                $departureTimeStr = Carbon::parse($departureTime)->format('H:i:s');

                                                return $scheduleTime > $departureTimeStr;
                                            });
                                        }

                                        // Venta fuera de término (misma condición que en options)
                                        $schedules = $schedules->filter(fn ($schedule) => SaleCutoff::blockReasonForSchedule(
                                            $get('return_date'),
                                            $schedule,
                                            $get('destination_location_id'),
                                        ) === null);

                                        $schedules = self::withServiceOn($schedules, $get('return_date'));

                                        if ($schedules->isEmpty()) {
                                            if ($isSameDay && $departureTime) {
                                                return 'No hay horarios disponibles (el horario de vuelta debe ser posterior al de ida)';
                                            }

                                            return 'No hay horarios disponibles para esta ruta de vuelta';
                                        }

                                        return 'Seleccione un horario de vuelta';
                                    })
                                    ->options(function (Get $get) {
                                        if (blank($get('return_date')) || blank($get('destination_location_id')) || blank($get('origin_location_id'))) {
                                            return [];
                                        }

                                        $departureScheduleId = $get('schedule_id');
                                        $departureDate = $get('departure_date');
                                        $returnDate = $get('return_date');

                                        // Obtener el horario de ida seleccionado para comparar el departure_time
                                        $departureSchedule = null;
                                        $departureTime = null;
                                        if ($departureScheduleId) {
                                            $departureSchedule = Schedule::find($departureScheduleId)?->forDate($departureDate);
                                            if ($departureSchedule && $departureSchedule->departure_time) {
                                                $departureTime = $departureSchedule->departure_time;
                                            }
                                        }

                                        // Verificar si las fechas son el mismo día
                                        $isSameDay = false;
                                        if ($departureDate && $returnDate) {
                                            $departure = is_string($departureDate) ? Carbon::parse($departureDate) : $departureDate;
                                            $return = is_string($returnDate) ? Carbon::parse($returnDate) : $returnDate;
                                            $isSameDay = $departure->format('Y-m-d') === $return->format('Y-m-d');
                                        }

                                        // Buscar rutas que conecten el destino (origen de vuelta) con el origen (destino de vuelta)
                                        $schedules = Schedule::query()
                                            ->bookable()
                                            ->whereHas('route.stops', fn ($q) => $q->where('location_id', $get('destination_location_id')))
                                            ->whereHas('route.stops', fn ($q) => $q->where('location_id', $get('origin_location_id')))
                                            ->get()
                                            ->map(fn (Schedule $schedule): Schedule => $schedule->forDate($get('return_date')))
                                            ->filter(function ($schedule) use ($get) {
                                                return $schedule->route->isValidSegment(
                                                    $get('destination_location_id'),
                                                    $get('origin_location_id')
                                                );
                                            })
                                            ->sortBy(fn ($schedule) => $schedule->display_name, SORT_NATURAL | SORT_FLAG_CASE);

                                        // Si es el mismo día y hay un horario de ida seleccionado, filtrar por departure_time
                                        if ($isSameDay && $departureTime) {
                                            $schedules = $schedules->filter(function ($schedule) use ($departureTime) {
                                                if (! $schedule->departure_time) {
                                                    return false;
                                                }
                                                $scheduleTime = Carbon::parse($schedule->departure_time)->format('H:i:s');
                                                $departureTimeStr = Carbon::parse($departureTime)->format('H:i:s');

                                                return $scheduleTime > $departureTimeStr;
                                            });
                                        }

                                        // Venta fuera de término: sin el permiso no se
                                        // listan fechas anteriores ni salidas ya vencidas.
                                        $schedules = $schedules->filter(fn ($schedule) => SaleCutoff::blockReasonForSchedule(
                                            $get('return_date'),
                                            $schedule,
                                            $get('destination_location_id'),
                                        ) === null);

                                        $schedules = self::withServiceOn($schedules, $get('return_date'));

                                        return $schedules->mapWithKeys(fn ($schedule) => [
                                            $schedule->id => self::scheduleOptionLabel($schedule),
                                        ]);
                                    })
                                    ->helperText(function (Get $get) {
                                        if (blank($get('return_date')) || blank($get('destination_location_id')) || blank($get('origin_location_id'))) {
                                            return null;
                                        }

                                        $departureScheduleId = $get('schedule_id');
                                        $departureDate = $get('departure_date');
                                        $returnDate = $get('return_date');

                                        // Obtener el horario de ida seleccionado para comparar el departure_time
                                        $departureSchedule = null;
                                        $departureTime = null;
                                        if ($departureScheduleId) {
                                            $departureSchedule = Schedule::find($departureScheduleId)?->forDate($departureDate);
                                            if ($departureSchedule && $departureSchedule->departure_time) {
                                                $departureTime = $departureSchedule->departure_time;
                                            }
                                        }

                                        // Verificar si las fechas son el mismo día
                                        $isSameDay = false;
                                        if ($departureDate && $returnDate) {
                                            $departure = is_string($departureDate) ? Carbon::parse($departureDate) : $departureDate;
                                            $return = is_string($returnDate) ? Carbon::parse($returnDate) : $returnDate;
                                            $isSameDay = $departure->format('Y-m-d') === $return->format('Y-m-d');
                                        }

                                        // Buscar rutas que conecten el destino (origen de vuelta) con el origen (destino de vuelta)
                                        $schedules = Schedule::query()
                                            ->bookable()
                                            ->whereHas('route.stops', fn ($q) => $q->where('location_id', $get('destination_location_id')))
                                            ->whereHas('route.stops', fn ($q) => $q->where('location_id', $get('origin_location_id')))
                                            ->get()
                                            ->map(fn (Schedule $schedule): Schedule => $schedule->forDate($get('return_date')))
                                            ->filter(function ($schedule) use ($get) {
                                                return $schedule->route->isValidSegment(
                                                    $get('destination_location_id'),
                                                    $get('origin_location_id')
                                                );
                                            })
                                            ->sortBy(fn ($schedule) => $schedule->display_name, SORT_NATURAL | SORT_FLAG_CASE);

                                        // Si es el mismo día y hay un horario de ida seleccionado, filtrar por departure_time
                                        if ($isSameDay && $departureTime) {
                                            $schedules = $schedules->filter(function ($schedule) use ($departureTime) {
                                                if (! $schedule->departure_time) {
                                                    return false;
                                                }
                                                $scheduleTime = Carbon::parse($schedule->departure_time)->format('H:i:s');
                                                $departureTimeStr = Carbon::parse($departureTime)->format('H:i:s');

                                                return $scheduleTime > $departureTimeStr;
                                            });
                                        }

                                        if ($schedules->isEmpty()) {
                                            if ($isSameDay && $departureTime) {
                                                return 'No hay horarios disponibles para vuelta en el mismo día. El horario de vuelta debe ser posterior al horario de ida seleccionado. Por favor, seleccione otra fecha.';
                                            }

                                            return 'No hay horarios disponibles para esta ruta de vuelta. Por favor, seleccione otra fecha o verifique la disponibilidad.';
                                        }

                                        return null;
                                    })
                                    ->live()
                                    ->afterStateUpdated(fn ($set) => [
                                        $set('return_trip_id', null),
                                        $set('return_trip_search_status', null),
                                        $set('return_trip_available_seats', null),
                                    ])
                                    ->validationMessages([
                                        'required' => 'Seleccione un horario de vuelta',
                                    ]),
                            ]),
                        // Información del viaje de vuelta y botón de búsqueda
                        /* ViewField::make('return_trip_search_section')
                            ->label('')
                            ->view('tickets.search-return-trip-section')
                            ->viewData(function (Get $get) {
                                $returnTripId = $get('return_trip_id');
                                $searchStatus = $get('return_trip_search_status');
                                $availableSeats = $get('return_trip_available_seats');
                                $requiredSeats = (int) $get('passengers_count');

                                $trip = null;
                                if ($returnTripId) {
                                    $trip = Trip::find($returnTripId);
                                }

                                return [
                                    'tripId' => $returnTripId,
                                    'trip' => $trip,
                                    'searchStatus' => $searchStatus,
                                    'availableSeats' => $availableSeats,
                                    'requiredSeats' => $requiredSeats,
                                ];
                            })
                            ->visible(
                                fn(Get $get) =>
                                $get('is_round_trip') &&
                                    !blank($get('return_date'))
                            ),
 */
                        ViewField::make('search_return_trip_button')
                            ->label('')
                            ->view('tickets.search-return-trip-button')
                            ->visible(false),

                    ]),

                Step::make('Asientos (Ida)')
                    // Con ida sin fecha no hay asientos que elegir.
                    ->visible(fn (Get $get) => ! (bool) $get('sell_without_date_ida'))
                    ->beforeValidation(function (Get $get, Set $set) {
                        // No limpiar reservas expiradas aquí para evitar eliminar reservas recién creadas
                        // SeatReservation::cleanupExpired();
                    })
                    ->afterValidation(function (Get $get) {
                        $required = (int) $get('passengers_count');
                        $selected = $get('seat_ids') ?? [];

                        if (! is_array($selected)) {
                            if (is_string($selected)) {
                                $selected = json_decode($selected, true) ?? [];
                            } else {
                                $selected = [];
                            }
                        }

                        if (count($selected) !== $required) {
                            Notification::make()
                                ->title('Asientos incompletos')
                                ->body("Debe seleccionar exactamente {$required} asiento(s) de ida.")
                                ->warning()
                                ->send();

                            throw new Halt;
                        }

                        // Verificar disponibilidad final de asientos
                        $tripId = $get('trip_id');
                        if ($tripId) {
                            $trip = Trip::find($tripId);
                            if ($trip) {
                                $sessionId = session()->getId();

                                // Obtener asientos realmente disponibles (excluyendo ocupados y reservas de otros)
                                $occupiedSeatIds = \App\Models\Ticket::where('trip_id', $tripId)
                                    ->whereNotNull('seat_id')
                                    ->pluck('seat_id')
                                    ->toArray();

                                $reservedByOthersSeatIds = \App\Models\SeatReservation::where('trip_id', $tripId)
                                    ->where('expires_at', '>', now())
                                    ->where('user_session_id', '!=', $sessionId)
                                    ->pluck('seat_id')
                                    ->toArray();

                                $unavailableSeatIds = array_merge($occupiedSeatIds, $reservedByOthersSeatIds);
                                $availableSeatIds = \App\Models\Seat::where('bus_id', $trip->bus_id)
                                    ->where('is_active', true)
                                    ->whereNotIn('id', $unavailableSeatIds)
                                    ->pluck('id')
                                    ->toArray();

                                // Filtrar solo los asientos seleccionados que aún están disponibles
                                $validSelectedSeats = array_intersect($selected, $availableSeatIds);

                                // Si se eliminaron algunos asientos de la selección, notificar al usuario
                                $removedSeats = array_diff($selected, $validSelectedSeats);
                                if (! empty($removedSeats)) {
                                    $removedSeatNumbers = [];
                                    foreach ($removedSeats as $seatId) {
                                        $seat = \App\Models\Seat::find($seatId);
                                        if ($seat) {
                                            $removedSeatNumbers[] = $seat->seat_number;
                                        }
                                    }

                                    Notification::make()
                                        ->title('Asientos de ida no disponibles')
                                        ->icon('heroicon-m-exclamation-triangle')
                                        ->body('Los siguientes asientos fueron vendidos: '.implode(', ', $removedSeatNumbers).'. Por favor, seleccione otros asientos.')
                                        ->warning()
                                        ->persistent()
                                        ->send();

                                    throw new Halt;
                                } else {
                                    // Todos los asientos seleccionados siguen disponibles
                                    /*                                     Notification::make()
                                        ->title('Asientos de ida verificados')
                                        ->icon('heroicon-m-check-circle')
                                        ->body("Todos los asientos de ida seleccionados ({$required}) están disponibles. Puede continuar.")
                                        ->success()
                                        ->send(); */
                                }
                            }
                        }

                        // No loguear seat_ids para evitar leaks de información
                        /* logger()->info('Seat IDs', [
                            'seat_ids' => $get('seat_ids'),
                            'count' => count($get('seat_ids') ?? []),
                        ]); */
                    })
                    ->schema([
                        ViewField::make('wizard_header_ida')
                            ->view('tickets.wizard-step-header')
                            ->viewData(function (Get $get) {
                                $trip = $get('trip_id') ? Trip::find($get('trip_id')) : null;
                                $returnTrip = $get('return_trip_id') ? Trip::find($get('return_trip_id')) : null;

                                $times = app(TripTimesService::class);
                                $idaTimes = $times->getLegTimes(
                                    $trip,
                                    $get('schedule_id') ? Schedule::find($get('schedule_id')) : null,
                                    $get('origin_location_id'),
                                    $get('destination_location_id'),
                                );
                                $vueltaTimes = $times->getLegTimes(
                                    $returnTrip,
                                    $get('return_schedule_id') ? Schedule::find($get('return_schedule_id')) : null,
                                    $get('destination_location_id'),
                                    $get('origin_location_id'),
                                );

                                return [
                                    'busName' => self::busNameFor($get('schedule_id'), $get('bus_id')),
                                    'originName' => $get('origin_location_id') ? \App\Models\Location::find($get('origin_location_id'))?->name : '—',
                                    'destinationName' => $get('destination_location_id') ? \App\Models\Location::find($get('destination_location_id'))?->name : '—',
                                    'departureTime' => $idaTimes['departure'],
                                    'arrivalTime' => $idaTimes['arrival'],
                                    'isRoundTrip' => (bool) $get('is_round_trip') && $get('return_trip_id'),
                                    'returnBusName' => $returnTrip?->bus?->name,
                                    'returnOriginName' => $get('destination_location_id') ? \App\Models\Location::find($get('destination_location_id'))?->name : null,
                                    'returnDestinationName' => $get('origin_location_id') ? \App\Models\Location::find($get('origin_location_id'))?->name : null,
                                    'returnDepartureTime' => $vueltaTimes['departure'],
                                    'returnArrivalTime' => $vueltaTimes['arrival'],
                                ];
                            }),
                        ViewField::make('trip_required_info')
                            ->label('')
                            ->view('tickets.trip-required-info')
                            ->viewData(function (Get $get) {
                                $tripId = $get('trip_id');
                                $trip = $tripId ? Trip::find($tripId) : null;
                                $availableSeats = $trip ? $trip->availableSeatsCountForSession(session()->getId()) : 0;
                                $requiredSeats = (int) $get('passengers_count');

                                return [
                                    'tripId' => $tripId,
                                    'trip' => $trip,
                                    'availableSeats' => $availableSeats,
                                    'requiredSeats' => $requiredSeats,
                                ];
                            })
                            ->visible(fn (Get $get) => blank($get('trip_id')) || ! Trip::find($get('trip_id')) || Trip::find($get('trip_id'))?->availableSeatsCountForSession(session()->getId()) < (int) $get('passengers_count')),

                        Hidden::make('seat_ids')
                            ->default([])
                            ->dehydrated()
                            ->required(
                                fn (Get $get) => ! blank($get('trip_id')) &&
                                    Trip::find($get('trip_id')) &&
                                    Trip::find($get('trip_id'))?->availableSeatsCountForSession(session()->getId()) >= (int) $get('passengers_count')
                            )
                            ->rule(fn (Get $get) => function ($attribute, $value, $fail) use ($get) {
                                $required = (int) $get('passengers_count');
                                if (count($value ?? []) !== $required) {
                                    $fail("Debe seleccionar exactamente {$required} asiento(s).");
                                }
                            }),

                        ViewField::make('seat_selector')
                            ->label('Seleccione los asientos')
                            ->view('tickets.seat-selector')
                            ->viewData(function (Get $get, Set $set) {
                                $tripId = $get('trip_id');
                                $trip = $tripId ? Trip::find($tripId) : null;
                                $selectedSeats = $get('seat_ids') ?? [];

                                // No limpiar reservas expiradas aquí para evitar eliminar reservas recién creadas
                                // SeatReservation::cleanupExpired();

                                // Asegurar que sea un array
                                if (! is_array($selectedSeats)) {
                                    if (is_string($selectedSeats)) {
                                        $selectedSeats = json_decode($selectedSeats, true) ?? [];
                                    } else {
                                        $selectedSeats = [];
                                    }
                                }

                                $requiredSeats = (int) $get('passengers_count');
                                $sessionId = session()->getId();

                                // Verificar estado de las reservas existentes al cargar la vista
                                if ($tripId && ! empty($selectedSeats)) {
                                    // Limpiar reservas expiradas primero
                                    // SeatReservation::cleanupExpired();

                                    $expiredSeats = [];
                                    $validSeats = [];

                                    foreach ($selectedSeats as $seatId) {
                                        $isReservedBySession = SeatReservation::isSeatReservedBySession($tripId, $seatId, $sessionId);
                                        $isOccupied = \App\Models\Ticket::where('trip_id', $tripId)
                                            ->where('seat_id', $seatId)
                                            ->exists();

                                        if (! $isReservedBySession && ! $isOccupied) {
                                            // El asiento expiró o fue tomado por otro
                                            $expiredSeats[] = $seatId;
                                        } else {
                                            // El asiento sigue reservado por esta sesión
                                            $validSeats[] = $seatId;
                                        }
                                    }

                                    // Si hay asientos expirados
                                    if (! empty($expiredSeats)) {
                                        // Verificar si se debe omitir la notificación (por conflicto)
                                        $skipNotification = $get('skip_expiration_notification', false);

                                        // Limpiar la bandera después de usarla
                                        $set('skip_expiration_notification', false);

                                        // Solo mostrar notificación si no es un conflicto
                                        if (! $skipNotification) {
                                            // Obtener números de asiento para notificación
                                            $expiredSeatNumbers = [];
                                            foreach ($expiredSeats as $seatId) {
                                                $seat = \App\Models\Seat::find($seatId);
                                                if ($seat) {
                                                    $expiredSeatNumbers[] = $seat->seat_number;
                                                }
                                            }

                                            // Fue expiración real por tiempo
                                            Notification::make()
                                                ->title('Asientos expirados')
                                                ->icon('heroicon-m-clock')
                                                ->persistent()
                                                ->body('Los siguientes asientos expiraron: '.implode(', ', $expiredSeatNumbers).'. Por favor, selecciónelos nuevamente.')
                                                ->warning()
                                                ->send();
                                        }

                                        // Limpiar datos de pasos posteriores
                                        $set('passenger_data', []);
                                        $set('return_seat_ids', []);
                                        $set('return_passenger_data', []);

                                        // Actualizar selección solo con asientos válidos
                                        $set('seat_ids', $validSeats);
                                        $selectedSeats = $validSeats; // Actualizar variable local
                                    } elseif (! empty($validSeats)) {
                                        // Extender tiempo de las reservas válidas para este viaje específico
                                        $extendedCount = SeatReservation::where('user_session_id', $sessionId)
                                            ->where('trip_id', $tripId)
                                            ->where('expires_at', '>', now())
                                            ->update(['expires_at' => now()->addMinutes(5)]);

                                        if ($extendedCount > 0) {
                                            // Obtener la nueva hora de expiración para pasarla al frontend
                                            $newExpirationTime = now()->addMinutes(5);

                                            /*                                             // Notificar extensión
                                            Notification::make()
                                                ->title('Reservas extendidas')
                                                ->icon('heroicon-m-arrow-path')
                                                ->body('Sus reservas han sido extendidas por 5 minutos adicionales.')
                                                ->success()
                                                ->duration(3000)
                                                ->send(); */

                                            // Agregar la nueva hora de expiración al viewData
                                            return [
                                                'trip_id' => $tripId,
                                                'trip' => $trip,
                                                'seat_ids' => $selectedSeats,
                                                'passengers_count' => $requiredSeats,
                                                'fieldId' => 'seat_ids',
                                                'class_sale_pricing' => true,
                                                'session_id' => $sessionId,
                                                'enable_reservation' => true,
                                                'reservation_timeout' => 5,
                                                'reservation_expires_at' => $newExpirationTime->toISOString(), // Pasar nueva hora al frontend
                                            ];
                                        }
                                    }
                                }

                                return [
                                    'trip_id' => $tripId,
                                    'trip' => $trip,
                                    'seat_ids' => $selectedSeats,
                                    'passengers_count' => $requiredSeats,
                                    'fieldId' => 'seat_ids',
                                    'class_sale_pricing' => true,
                                    'session_id' => $sessionId,
                                    'enable_reservation' => true,
                                    'reservation_timeout' => 5,
                                ];
                            })
                            ->visible(
                                fn (Get $get) => ! blank($get('trip_id')) &&
                                    Trip::find($get('trip_id')) &&
                                    Trip::find($get('trip_id'))?->availableSeatsCountForSession(session()->getId()) >= (int) $get('passengers_count')
                            ),
                    ]),
                Step::make('Asientos (Vuelta)')
                    ->visible(fn (Get $get) => $get('is_round_trip') && ! (bool) $get('sell_without_date_vuelta'))
                    ->beforeValidation(function (Get $get, Set $set) {
                        // No limpiar reservas expiradas aquí para evitar eliminar reservas recién creadas
                        // SeatReservation::cleanupExpired();
                    })
                    ->afterValidation(function (Get $get) {
                        $required = (int) $get('passengers_count');
                        $selected = $get('return_seat_ids') ?? [];

                        if (! is_array($selected)) {
                            if (is_string($selected)) {
                                $selected = json_decode($selected, true) ?? [];
                            } else {
                                $selected = [];
                            }
                        }

                        if (count($selected) !== $required) {
                            Notification::make()
                                ->title('Asientos incompletos (vuelta)')
                                ->body("Debe seleccionar exactamente {$required} asiento(s) de vuelta.")
                                ->warning()
                                ->send();

                            throw new Halt;
                        }

                        // Verificar disponibilidad final de asientos de vuelta
                        $returnTripId = $get('return_trip_id');
                        if ($returnTripId) {
                            $returnTrip = Trip::find($returnTripId);
                            if ($returnTrip) {
                                $sessionId = session()->getId();

                                // Obtener asientos realmente disponibles de vuelta (excluyendo ocupados y reservas de otros)
                                $occupiedSeatIds = \App\Models\Ticket::where('trip_id', $returnTripId)
                                    ->whereNotNull('seat_id')
                                    ->pluck('seat_id')
                                    ->toArray();

                                $reservedByOthersSeatIds = \App\Models\SeatReservation::where('trip_id', $returnTripId)
                                    ->where('expires_at', '>', now())
                                    ->where('user_session_id', '!=', $sessionId)
                                    ->pluck('seat_id')
                                    ->toArray();

                                $unavailableSeatIds = array_merge($occupiedSeatIds, $reservedByOthersSeatIds);
                                $availableSeatIds = \App\Models\Seat::where('bus_id', $returnTrip->bus_id)
                                    ->where('is_active', true)
                                    ->whereNotIn('id', $unavailableSeatIds)
                                    ->pluck('id')
                                    ->toArray();

                                // Filtrar solo los asientos seleccionados que aún están disponibles
                                $validSelectedSeats = array_intersect($selected, $availableSeatIds);

                                // Si se eliminaron algunos asientos de la selección, notificar al usuario
                                $removedSeats = array_diff($selected, $validSelectedSeats);
                                if (! empty($removedSeats)) {
                                    $removedSeatNumbers = [];
                                    foreach ($removedSeats as $seatId) {
                                        $seat = \App\Models\Seat::find($seatId);
                                        if ($seat) {
                                            $removedSeatNumbers[] = $seat->seat_number;
                                        }
                                    }

                                    Notification::make()
                                        ->title('Asientos de vuelta no disponibles')
                                        ->icon('heroicon-m-exclamation-triangle')
                                        ->body('Los siguientes asientos de vuelta fueron vendidos: '.implode(', ', $removedSeatNumbers).'. Por favor, seleccione otros asientos.')
                                        ->warning()
                                        ->persistent()
                                        ->send();

                                    throw new Halt;
                                } else {
                                    // Todos los asientos seleccionados siguen disponibles
                                    /*                                     Notification::make()
                                        ->title('Asientos de vuelta verificados')
                                        ->icon('heroicon-m-check-circle')
                                        ->body("Todos los asientos de vuelta seleccionados ({$required}) están disponibles. Puede continuar.")
                                        ->success()
                                        ->send(); */
                                }
                            }
                        }
                    })
                    ->schema([
                        ViewField::make('wizard_header_vuelta')
                            ->view('tickets.wizard-step-header')
                            ->viewData(function (Get $get) {
                                $trip = $get('trip_id') ? Trip::find($get('trip_id')) : null;
                                $returnTrip = $get('return_trip_id') ? Trip::find($get('return_trip_id')) : null;

                                $times = app(TripTimesService::class);
                                $idaTimes = $times->getLegTimes(
                                    $trip,
                                    $get('schedule_id') ? Schedule::find($get('schedule_id')) : null,
                                    $get('origin_location_id'),
                                    $get('destination_location_id'),
                                );
                                $vueltaTimes = $times->getLegTimes(
                                    $returnTrip,
                                    $get('return_schedule_id') ? Schedule::find($get('return_schedule_id')) : null,
                                    $get('destination_location_id'),
                                    $get('origin_location_id'),
                                );

                                return [
                                    'busName' => self::busNameFor($get('schedule_id'), $get('bus_id')),
                                    'originName' => $get('origin_location_id') ? \App\Models\Location::find($get('origin_location_id'))?->name : '—',
                                    'destinationName' => $get('destination_location_id') ? \App\Models\Location::find($get('destination_location_id'))?->name : '—',
                                    'departureTime' => $idaTimes['departure'],
                                    'arrivalTime' => $idaTimes['arrival'],
                                    'isRoundTrip' => (bool) $get('is_round_trip') && $get('return_trip_id'),
                                    'returnBusName' => $returnTrip?->bus?->name,
                                    'returnOriginName' => $get('destination_location_id') ? \App\Models\Location::find($get('destination_location_id'))?->name : null,
                                    'returnDestinationName' => $get('origin_location_id') ? \App\Models\Location::find($get('origin_location_id'))?->name : null,
                                    'returnDepartureTime' => $vueltaTimes['departure'],
                                    'returnArrivalTime' => $vueltaTimes['arrival'],
                                ];
                            }),
                        ViewField::make('return_trip_required_info')
                            ->label('')
                            ->view('tickets.return-trip-required-info')
                            ->viewData(function (Get $get) {
                                $tripId = $get('return_trip_id');
                                $trip = $tripId ? Trip::find($tripId) : null;
                                $availableSeats = $trip ? $trip->availableSeatsCountForSession(session()->getId()) : 0;
                                $requiredSeats = (int) $get('passengers_count');

                                return [
                                    'tripId' => $tripId,
                                    'trip' => $trip,
                                    'availableSeats' => $availableSeats,
                                    'requiredSeats' => $requiredSeats,
                                ];
                            })
                            ->visible(
                                fn (Get $get) => blank($get('return_trip_id')) ||
                                    ! Trip::find($get('return_trip_id')) ||
                                    Trip::find($get('return_trip_id'))?->availableSeatsCountForSession(session()->getId()) < (int) $get('passengers_count')
                            ),

                        Hidden::make('return_seat_ids')
                            ->default([])
                            ->dehydrated()
                            ->required(
                                fn (Get $get) => ! blank($get('return_trip_id')) &&
                                    Trip::find($get('return_trip_id')) &&
                                    Trip::find($get('return_trip_id'))?->availableSeatsCountForSession(session()->getId()) >= (int) $get('passengers_count')
                            )
                            ->rule(fn (Get $get) => function ($attribute, $value, $fail) use ($get) {
                                $required = (int) $get('passengers_count');

                                if (count($value ?? []) !== $required) {
                                    $fail("Debe seleccionar exactamente {$required} asiento(s) de vuelta.");
                                }
                            }),

                        ViewField::make('return_seat_selector')
                            ->label('Seleccione los asientos de vuelta')
                            ->view('tickets.seat-selector')
                            ->viewData(function (Get $get, Set $set) {
                                $tripId = $get('return_trip_id');
                                $trip = $tripId ? Trip::find($tripId) : null;
                                $selectedSeats = $get('return_seat_ids') ?? [];

                                // Limpiar reservas expiradas de TODOS los usuarios siempre al entrar
                                // SeatReservation::cleanupExpired();

                                // Asegurar que sea un array
                                if (! is_array($selectedSeats)) {
                                    if (is_string($selectedSeats)) {
                                        $selectedSeats = json_decode($selectedSeats, true) ?? [];
                                    } else {
                                        $selectedSeats = [];
                                    }
                                }

                                $requiredSeats = (int) $get('passengers_count');
                                $sessionId = session()->getId();

                                // Verificar estado de las reservas existentes al cargar la vista
                                if ($tripId && ! empty($selectedSeats)) {
                                    // Limpiar reservas expiradas primero
                                    // SeatReservation::cleanupExpired();

                                    $expiredSeats = [];
                                    $validSeats = [];

                                    foreach ($selectedSeats as $seatId) {
                                        $isReservedBySession = SeatReservation::isSeatReservedBySession($tripId, $seatId, $sessionId);
                                        $isOccupied = \App\Models\Ticket::where('trip_id', $tripId)
                                            ->where('seat_id', $seatId)
                                            ->exists();

                                        if (! $isReservedBySession && ! $isOccupied) {
                                            // El asiento expiró o fue tomado por otro
                                            $expiredSeats[] = $seatId;
                                        } else {
                                            // El asiento sigue reservado por esta sesión
                                            $validSeats[] = $seatId;
                                        }
                                    }

                                    // Si hay asientos expirados
                                    if (! empty($expiredSeats)) {
                                        // Verificar si se debe omitir la notificación (por conflicto)
                                        $skipNotification = $get('skip_expiration_notification', false);

                                        // Limpiar la bandera después de usarla
                                        $set('skip_expiration_notification', false);

                                        // Solo mostrar notificación si no es un conflicto
                                        if (! $skipNotification) {
                                            // Obtener números de asiento para notificación
                                            $expiredSeatNumbers = [];
                                            foreach ($expiredSeats as $seatId) {
                                                $seat = \App\Models\Seat::find($seatId);
                                                if ($seat) {
                                                    $expiredSeatNumbers[] = $seat->seat_number;
                                                }
                                            }

                                            // Fue expiración real por tiempo
                                            Notification::make()
                                                ->title('Asientos de vuelta expirados')
                                                ->icon('heroicon-m-clock')
                                                ->body('Los siguientes asientos de vuelta expiraron: '.implode(', ', $expiredSeatNumbers).'. Por favor, selecciónelos nuevamente.')
                                                ->persistent()
                                                ->warning()
                                                ->send();
                                        }

                                        // Limpiar datos de pasos posteriores
                                        $set('return_passenger_data', []);

                                        // Actualizar selección solo con asientos válidos
                                        $set('return_seat_ids', $validSeats);
                                        $selectedSeats = $validSeats; // Actualizar variable local
                                    } elseif (! empty($validSeats)) {
                                        // Extender tiempo de las reservas válidas para este viaje de vuelta específico
                                        $extendedCount = SeatReservation::where('user_session_id', $sessionId)
                                            ->where('trip_id', $tripId)
                                            ->where('expires_at', '>', now())
                                            ->update(['expires_at' => now()->addMinutes(5)]);

                                        if ($extendedCount > 0) {
                                            // Obtener la nueva hora de expiración para pasarla al frontend
                                            $newExpirationTime = now()->addMinutes(5);

                                            // Notificar extensión
                                            /*                                             Notification::make()
                                                ->title('Reservas de vuelta extendidas')
                                                ->icon('heroicon-m-arrow-path')
                                                ->body('Sus reservas de vuelta han sido extendidas por 5 minutos adicionales.')
                                                ->success()
                                                ->duration(3000)
                                                ->send(); */

                                            // Agregar la nueva hora de expiración al viewData
                                            return [
                                                'trip_id' => $tripId,
                                                'trip' => $trip,
                                                'seat_ids' => $selectedSeats,
                                                'passengers_count' => $requiredSeats,
                                                'fieldId' => 'return_seat_ids',
                                                'class_sale_pricing' => true,
                                                'session_id' => $sessionId,
                                                'enable_reservation' => true,
                                                'reservation_timeout' => 5,
                                                'reservation_expires_at' => $newExpirationTime->toISOString(), // Pasar nueva hora al frontend
                                            ];
                                        }
                                    }
                                }

                                return [
                                    'trip_id' => $tripId,
                                    'trip' => $trip,
                                    'seat_ids' => $selectedSeats,
                                    'passengers_count' => $requiredSeats,
                                    'fieldId' => 'return_seat_ids',
                                    'class_sale_pricing' => true,
                                    'session_id' => $sessionId,
                                    'enable_reservation' => true,
                                    'reservation_timeout' => 5,
                                ];
                            })
                            ->visible(
                                fn (Get $get) => ! blank($get('return_trip_id')) &&
                                    Trip::find($get('return_trip_id')) &&
                                    Trip::find($get('return_trip_id'))?->availableSeatsCountForSession(session()->getId()) >= (int) $get('passengers_count')
                            ),
                    ]),

                Step::make('Pasajeros')
                    // Una persona por viaje: al presionar "Siguiente", si algún
                    // DNI (adulto o menor) ya tiene boleto en el viaje de ida
                    // o de vuelta, se abre el modal de duplicado y no se avanza.
                    ->afterValidation(function (Get $get, LivewireComponent $livewire): void {
                        $dnis = TripPassengerConflicts::saleDnis((array) $get('passengers'));
                        $tripIds = TripPassengerConflicts::saleTripIds([
                            'trip_id' => $get('trip_id'),
                            'return_trip_id' => $get('return_trip_id'),
                            'is_round_trip' => $get('is_round_trip'),
                            'sell_without_date_ida' => $get('sell_without_date_ida'),
                            'sell_without_date_vuelta' => $get('sell_without_date_vuelta'),
                        ]);

                        if (TripPassengerConflicts::find($dnis, $tripIds)->isEmpty()) {
                            return;
                        }

                        $livewire->mountAction(CreateTicket::DUPLICATE_PASSENGER_ACTION, [
                            'dnis' => $dnis,
                            'tripIds' => $tripIds,
                        ]);

                        throw new Halt;
                    })
                    ->schema([
                        ViewField::make('wizard_header_pasajeros')
                            ->view('tickets.wizard-step-header')
                            ->viewData(function (Get $get) {
                                $trip = $get('trip_id') ? Trip::find($get('trip_id')) : null;
                                $returnTrip = $get('return_trip_id') ? Trip::find($get('return_trip_id')) : null;

                                $times = app(TripTimesService::class);
                                $idaTimes = $times->getLegTimes(
                                    $trip,
                                    $get('schedule_id') ? Schedule::find($get('schedule_id')) : null,
                                    $get('origin_location_id'),
                                    $get('destination_location_id'),
                                );
                                $vueltaTimes = $times->getLegTimes(
                                    $returnTrip,
                                    $get('return_schedule_id') ? Schedule::find($get('return_schedule_id')) : null,
                                    $get('destination_location_id'),
                                    $get('origin_location_id'),
                                );

                                return [
                                    'busName' => self::busNameFor($get('schedule_id'), $get('bus_id')),
                                    'originName' => $get('origin_location_id') ? \App\Models\Location::find($get('origin_location_id'))?->name : '—',
                                    'destinationName' => $get('destination_location_id') ? \App\Models\Location::find($get('destination_location_id'))?->name : '—',
                                    'departureTime' => $idaTimes['departure'],
                                    'arrivalTime' => $idaTimes['arrival'],
                                    'isRoundTrip' => (bool) $get('is_round_trip') && $get('return_trip_id'),
                                    'returnBusName' => $returnTrip?->bus?->name,
                                    'returnOriginName' => $get('destination_location_id') ? \App\Models\Location::find($get('destination_location_id'))?->name : null,
                                    'returnDestinationName' => $get('origin_location_id') ? \App\Models\Location::find($get('origin_location_id'))?->name : null,
                                    'returnDepartureTime' => $vueltaTimes['departure'],
                                    'returnArrivalTime' => $vueltaTimes['arrival'],
                                ];
                            }),
                        /*                         Text::make('Pasajeros seleccionados')
                            ->content(fn(Get $get) => $get('passengers_count') . ' pasajero(s) seleccionado(s).'),
                        Text::make('Asientos de ida seleccionados')
                            ->content(fn(Get $get) => implode(', ', $get('seat_ids'))),
                        Text::make('Asientos de vuelta seleccionados')
                            ->content(fn(Get $get) => implode(', ', $get('return_seat_ids'))), */
                        Repeater::make('passengers')
                            ->label('Pasajeros')
                            ->schema([
                                // DNI y teléfono primero: lo primero que carga el
                                // vendedor es el DNI y los demás datos se
                                // autocompletan si el pasajero ya existe en el
                                // padrón de clientes.
                                Grid::make(2)
                                    ->schema([
                                        self::withoutBrowserAutofill(TextInput::make('dni'))
                                            ->label('DNI')
                                            ->required()
                                            // Se valida en el momento: el aviso de cliente
                                            // baneado (y el resto) aparece sin avanzar de
                                            // paso ni confirmar. Lo mismo dispara el
                                            // autocompletado desde el padrón.
                                            ->live()
                                            ->afterStateUpdated(static function (TextInput $component, $state, Set $set): void {
                                                // Menos de 7 dígitos = campo todavía en
                                                // edición: ni validar (números parciales
                                                // marcarían error antes de tiempo) ni buscar
                                                // en el padrón (el mínimo del DNI es 7).
                                                $dni = preg_replace('/\D+/', '', trim((string) $state));

                                                if (strlen($dni) < 7) {
                                                    return;
                                                }

                                                LiveValidation::only($component);

                                                $client = Clients::query()->where('dni', $dni)->first();

                                                if (! $client) {
                                                    return;
                                                }

                                                // El DNI identifica a la persona: los datos de
                                                // la ficha del padrón ganan sobre lo tipeado a
                                                // mano. De paso, las acciones Crear/Cargar
                                                // cliente viajan con nombres ya coordinados con
                                                // la ficha existente (menos fichas duplicadas).
                                                $set('last_name', $client->apellido);
                                                $set('first_name', $client->nombre);

                                                // Sólo si entra en la regla del campo (7-12 cifras).
                                                if (preg_match('/^\d{7,12}$/', (string) $client->telefono)) {
                                                    $set('phone_number', $client->telefono);
                                                }
                                            })
                                            ->numeric()
                                            ->rules([
                                                'digits_between:7,8',
                                            ])
                                            ->rule(static function (Get $get): \Closure {
                                                return static function (string $attribute, $value, \Closure $fail): void {
                                                    if (blank($value)) {
                                                        return;
                                                    }

                                                    $banned = Clients::query()
                                                        ->where('dni', $value)
                                                        ->where('can_buy', false)
                                                        ->first();

                                                    if ($banned) {
                                                        $reason = filled($banned->comments)
                                                            ? " Motivo: {$banned->comments}"
                                                            : '';

                                                        $fail("El cliente {$banned->nombre} {$banned->apellido} (DNI {$banned->dni}) está baneado y no se le pueden vender boletos.{$reason}");
                                                    }
                                                };
                                            })
                                            // Venta sin fecha: sólo pasajeros del padrón. El panel de
                                            // clientes ubica los boletos vía el DNI del padrón
                                            // (App\Support\ClientSession::fromDni), así que un boleto
                                            // sin fecha emitido a un DNI fuera del padrón le quedaria
                                            // invisible al cliente. Corre en vivo igual que la regla
                                            // de baneados (al salir del campo).
                                            ->rule(static function (Get $get): \Closure {
                                                return static function (string $attribute, $value, \Closure $fail) use ($get): void {
                                                    if (blank($value)) {
                                                        return;
                                                    }

                                                    // Desde el item del repeater, la raíz del wizard queda
                                                    // dos niveles arriba (item -> repeater).
                                                    $withoutDate = (bool) $get('../../sell_without_date_ida')
                                                        || (bool) $get('../../sell_without_date_vuelta');

                                                    if (! $withoutDate) {
                                                        return;
                                                    }

                                                    if (! Clients::query()->where('dni', $value)->exists()) {
                                                        $fail("El pasajero con DNI {$value} no está registrado en el padrón de clientes. Los boletos sin fecha sólo se venden a pasajeros registrados.");
                                                    }
                                                };
                                            })
                                            // Una persona por venta (adultos y menores).
                                            ->rule(static fn (Get $get): Closure => self::distinctSaleDniRule($get, 'dni'))
                                            ->validationMessages([
                                                'required' => 'Debe ingresar un DNI.',
                                                'numeric' => 'El DNI debe ser numérico.',
                                                'digits_between' => 'El DNI debe tener entre 7 y 8 dígitos.',
                                            ]),
                                        self::withoutBrowserAutofill(TextInput::make('phone_number'))
                                            ->label('Teléfono')
                                            ->numeric()
                                            ->rules([
                                                'digits_between:7,12',
                                            ])
                                            ->validationMessages([
                                                'required' => 'Debe ingresar un número de teléfono.',
                                                'numeric' => 'El número de teléfono debe ser numérico.',
                                                'digits_between' => 'El número de teléfono debe tener entre 7 y 12 dígitos.',
                                            ]),
                                    ]),

                                // Apellido y nombre después del DNI/Teléfono: si el
                                // pasajero existe en el padrón, ya vienen llenos.
                                Grid::make(2)
                                    ->schema([
                                        self::withoutBrowserAutofill(TextInput::make('last_name'))
                                            ->label('Apellido')
                                            ->minLength(2)
                                            ->maxLength(80)
                                            ->live()
                                            ->required()
                                            ->regex('/^[\pL\s\'\-\x{2019}]+$/u') // Letras, acentos, espacios, apóstrofo (') y guión
                                            ->validationMessages([
                                                'required' => 'Debe ingresar un apellido.',
                                                'min' => 'El apellido debe tener al menos :min caracteres.',
                                                'maxLength' => 'El apellido no puede tener más de :max caracteres.',
                                                'regex' => 'El apellido solo puede contener letras y espacios.',
                                            ]),
                                        self::withoutBrowserAutofill(TextInput::make('first_name'))
                                            ->label('Nombre')
                                            ->minLength(2)
                                            ->maxLength(80)
                                            ->live()
                                            ->required()
                                            ->regex('/^[\pL\s\'\-\x{2019}]+$/u') // Letras, acentos, espacios, apóstrofo (') y guión
                                            ->validationMessages([
                                                'required' => 'Debe ingresar un nombre.',
                                                'min' => 'El nombre debe tener al menos :min caracteres.',
                                                'max' => 'El nombre no puede tener más de :max caracteres.',
                                                'regex' => 'El nombre solo puede contener letras y espacios.',
                                            ]),
                                    ]),

                                Grid::make(2)
                                    ->schema([
                                        Checkbox::make('travels_with_child')
                                            ->label('¿Viaja con un menor?')
                                            ->default(false)
                                            ->live()
                                            ->extraAttributes([
                                                'class' => 'toggle-checkbox',
                                            ])
                                            ->afterStateUpdated(function ($state, callable $set, $get) {
                                                $passengerIndex = $get('..');
                                                if (! $state) {
                                                    $set('child_data', []);
                                                }
                                                // Si viaja con menor, desmarcar mascotas
                                                if ($state) {
                                                    $set('travels_with_pets', false);
                                                    $set('pet_data', []);
                                                }
                                            }),

                                        Checkbox::make('travels_with_pets')
                                            ->label('¿Viaja con mascotas?')
                                            ->default(false)
                                            ->live()
                                            ->extraAttributes([
                                                'class' => 'toggle-checkbox',
                                            ])
                                            ->afterStateUpdated(function ($state, callable $set, $get) {
                                                $passengerIndex = $get('..');
                                                if (! $state) {
                                                    $set('pet_data', []);
                                                }
                                                // Si viaja con mascotas, desmarcar menor
                                                if ($state) {
                                                    $set('travels_with_child', false);
                                                    $set('child_data', []);
                                                }
                                            }),
                                    ])
                                    // Parámetro visual de "Parámetros": con la venta con
                                    // acompañante desactivada no se muestran los switches
                                    // "¿Viaja con...?" ni, por lo tanto, sus datos.
                                    ->visible(fn (Get $get) => Setting::permiteAcompanantes()
                                        && $get('dni') !== null && $get('dni') !== '' && $get('first_name') !== null && $get('first_name') !== '' && $get('last_name') !== null && $get('last_name') !== ''),

                                // Sección de datos del menor (condicional)
                                Grid::make(2)
                                    ->schema([
                                        self::withoutBrowserAutofill(TextInput::make('child_data.last_name'))
                                            ->label('Apellido del menor')
                                            ->required()
                                            ->minLength(2)
                                            ->maxLength(80)
                                            ->regex('/^[\pL\s\'\-\x{2019}]+$/u') // Letras, acentos, espacios, apóstrofo (') y guión
                                            ->validationMessages([
                                                'required' => 'Debe ingresar un apellido.',
                                                'min' => 'El apellido debe tener al menos :min caracteres.',
                                                'max' => 'El apellido no puede tener más de :max caracteres.',
                                                'regex' => 'El apellido solo puede contener letras y espacios.',
                                            ]),

                                        self::withoutBrowserAutofill(TextInput::make('child_data.first_name'))
                                            ->label('Nombre del menor')
                                            ->required()
                                            ->minLength(2)
                                            ->maxLength(80)
                                            ->regex('/^[\pL\s\'\-\x{2019}]+$/u') // Letras, acentos, espacios, apóstrofo (') y guión
                                            ->validationMessages([
                                                'required' => 'Debe ingresar un nombre.',
                                                'min' => 'El nombre debe tener al menos :min caracteres.',
                                                'max' => 'El nombre no puede tener más de :max caracteres.',
                                                'regex' => 'El nombre solo puede contener letras y espacios.',
                                            ]),

                                        self::withoutBrowserAutofill(TextInput::make('child_data.dni'))
                                            ->label('DNI del menor')
                                            ->required()
                                            ->numeric()
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(static function (TextInput $component, $state): void {
                                                if (strlen(preg_replace('/\D+/', '', trim((string) $state))) >= 7) {
                                                    LiveValidation::only($component);
                                                }
                                            })
                                            ->rules([
                                                'digits_between:7,8',
                                            ])
                                            ->rule(static fn (Get $get): Closure => self::distinctSaleDniRule($get, 'child_data.dni'))
                                            ->validationMessages([
                                                'required' => 'Debe ingresar un DNI.',
                                                'numeric' => 'El DNI debe ser numérico.',
                                                'digits_between' => 'El DNI debe tener entre 7 y 8 dígitos.',
                                            ]),

                                        /* self::withoutBrowserAutofill(TextInput::make('child_data.age'))
                                            ->label('Edad del menor')
                                            ->numeric()
                                            ->minValue(0)
                                            ->maxValue(4)
                                            ->required(fn($get) => $get('travels_with_child'))
                                            ->visible(fn($get) => $get('travels_with_child'))
                                            ->helperText('Edad entre 0 y 4 años'), */
                                    ])
                                    ->visible(fn ($get) => $get('travels_with_child'))
                                    ->live(),

                                // Sección de datos de mascotas (condicional)
                                Grid::make(2)
                                    ->schema([
                                        self::withoutBrowserAutofill(TextInput::make('pet_data.pet_names'))
                                            ->label('Mascotas')
                                            ->required()
                                            ->placeholder('Ej: Perro, Gato, etc')
                                            ->validationMessages([
                                                'required' => 'Debe ingresar las mascotas.',
                                            ]),

                                        Select::make('pet_data.pet_count')
                                            ->label('Cantidad')
                                            ->required()
                                            ->options([
                                                '1' => '1',
                                                '2' => '2',
                                                '3' => '3',
                                                '4' => '4',
                                                '5' => '5',
                                            ])
                                            ->rule(
                                                'in:1,2,3,4,5'
                                            )
                                            ->validationMessages([
                                                'required' => 'Debe ingresar la cantidad de mascotas.',
                                                'in' => 'La cantidad debe ser entre 1 y 5.',
                                            ]),
                                    ])
                                    ->visible(fn ($get) => $get('travels_with_pets'))
                                    ->live(),

                                Hidden::make('passenger_number')
                                    ->dehydrated(),

                                // Un tramo sin fecha no tiene asiento: si el colectivo tiene
                                // clases, se elige acá la clase que se cobra y en la que va a
                                // viajar cuando se le asigne la fecha.
                                Grid::make(2)
                                    ->schema([
                                        self::pendingLegClassSelect('outbound_seat_class', 'Clase de la ida', 'sell_without_date_ida'),
                                        self::pendingLegClassSelect('return_seat_class', 'Clase de la vuelta', 'sell_without_date_vuelta'),
                                    ]),

                                Grid::make(2)
                                    ->schema([
                                        // Con precio fijo el precio se calcula y no se edita: el
                                        // servidor lo vuelve a calcular al emitir.
                                        // Mismo estilo que el precio del paso "Resumen".
                                        TextEntry::make('fixed_price_preview')
                                            ->label('Precio')
                                            ->state(fn (Get $get): ?string => self::fixedPriceLabel($get))
                                            ->helperText(fn (Get $get): ?string => self::fixedLegBreakdown(
                                                $get('../../fixed_price_snapshot'),
                                                (bool) $get('travels_with_child'),
                                                self::passengerLegClasses($get),
                                            ))
                                            ->color('primary')
                                            ->size(TextSize::Large)
                                            ->weight(FontWeight::SemiBold)
                                            ->visible(fn (Get $get): bool => FixedTicketPrice::snapshotIsActive($get('../../fixed_price_snapshot'))),
                                        self::withoutBrowserAutofill(TextInput::make('price'))
                                            ->label('Precio')
                                            ->prefix('$')
                                            ->visible(fn (Get $get): bool => ! FixedTicketPrice::snapshotIsActive($get('../../fixed_price_snapshot')))
                                            // En ida y vuelta se carga el pasaje y se reparte entre los dos boletos.
                                            ->live(onBlur: true)
                                            ->helperText(fn (Get $get): ?string => self::legBreakdown(
                                                is_numeric($get('price')) ? (float) $get('price') : null,
                                                (bool) $get('../../is_round_trip'),
                                            ))
                                            ->required()
                                            ->numeric()
                                            ->minValue(0)
                                            ->maxValue(999999)
                                            ->validationMessages([
                                                'required' => 'Debe ingresar el precio.',
                                                'numeric' => 'El precio debe ser un número.',
                                                'min' => 'El precio no puede ser negativo.',
                                                'max' => 'El precio no puede ser mayor a 999999.',
                                            ]),
                                        Select::make('payment_method')
                                            ->label('Método de pago')
                                            ->required()
                                            ->native(false)
                                            ->preload()
                                            ->options(fn () => PaymentMethod::options())
                                            ->placeholder('Seleccione un método de pago')
                                            ->createOptionModalHeading('Nuevo método de pago')
                                            ->createOptionAction(fn ($action) => $action
                                                ->visible(fn (): bool => (bool) Auth::user()?->can('payment_methods.create')))
                                            ->createOptionForm([
                                                self::withoutBrowserAutofill(TextInput::make('label'))
                                                    ->label('Nombre')
                                                    ->required()
                                                    ->maxLength(100)
                                                    ->columnSpanFull()
                                                    ->validationMessages([
                                                        'required' => 'El nombre del método es obligatorio.',
                                                        'max' => 'El nombre no debe exceder :max caracteres.',
                                                    ]),
                                            ])
                                            ->createOptionUsing(function (array $data) {
                                                // Server-side: solo admins pueden crear métodos,
                                                // incluso si ocultaran el botón por JS.
                                                abort_unless((bool) Auth::user()?->can('payment_methods.create'), 403);

                                                $method = PaymentMethod::create([
                                                    'label' => $data['label'],
                                                    'is_active' => true,
                                                ]);

                                                Notification::make()
                                                    ->title('Método de pago creado')
                                                    ->body("\"{$method->label}\" ya está disponible y quedó seleccionado.")
                                                    ->success()
                                                    ->send();

                                                // Al devolver el código, Filament lo deja seleccionado en el select.
                                                return $method->code;
                                            })
                                            ->validationMessages([
                                                'required' => 'Debe seleccionar un método de pago.',
                                            ]),
                                    ])->visible(fn (Get $get) => $get('dni') !== null && $get('dni') !== '' && $get('dni') !== '' && $get('first_name') !== null && $get('first_name') !== '' && $get('first_name') !== '' && $get('last_name') !== null && $get('last_name') !== '' && $get('last_name') !== ''),
                            ])
                            ->extraItemActions([
                                Action::make('createClient')
                                    ->label('Crear cliente')
                                    ->visible(fn () => (bool) Auth::user()?->can('clients.create'))
                                    ->icon(Heroicon::UserPlus)
                                    ->color('primary')
                                    ->modalHeading('Crear cliente')
                                    ->modalDescription('Cree un nuevo cliente para completar los datos del pasajero.')
                                    ->modalSubmitActionLabel('Crear cliente')
                                    ->modalWidth('4xl')
                                    ->schema([

                                        Grid::make(2)
                                            ->schema([
                                                self::withoutBrowserAutofill(TextInput::make('apellido'))
                                                    ->label('Apellido')
                                                    ->minLength(2)
                                                    ->maxLength(255)
                                                    ->required()
                                                    ->regex('/^[\pL\s\'\-\x{2019}]+$/u') // Letras, acentos, espacios, apóstrofo (') y guión
                                                    ->validationMessages([
                                                        'min' => 'El apellido debe tener al menos :min caracteres.',
                                                        'required' => 'El apellido es obligatorio.',
                                                        'max' => 'El apellido no debe exceder los :max caracteres.',
                                                        'regex' => 'El apellido solo puede contener letras y espacios.',
                                                    ]),
                                                self::withoutBrowserAutofill(TextInput::make('nombre'))
                                                    ->label('Nombre')
                                                    ->minLength(2)
                                                    ->maxLength(255)
                                                    ->required()
                                                    ->regex('/^[\pL\s\'\-\x{2019}]+$/u') // Letras, acentos, espacios, apóstrofo (') y guión
                                                    ->validationMessages([
                                                        'min' => 'El nombre debe tener al menos :min caracteres.',
                                                        'required' => 'El nombre es obligatorio.',
                                                        'max' => 'El nombre no debe exceder los :max caracteres.',
                                                        'regex' => 'El nombre solo puede contener letras y espacios.',
                                                    ]),

                                                self::withoutBrowserAutofill(TextInput::make('dni'))
                                                    ->required()
                                                    ->label('DNI')
                                                    ->unique(table: 'clients', column: 'dni')
                                                    ->numeric()
                                                    ->minLength(6)
                                                    ->maxLength(9)
                                                    ->rules([
                                                        'digits_between:7,8',
                                                    ])
                                                    ->validationMessages([
                                                        'min' => 'El DNI debe tener al menos :min caracteres.',
                                                        'required' => 'El DNI es obligatorio.',
                                                        'max' => 'El DNI no debe exceder los :max caracteres.',
                                                        'unique' => 'El DNI ya está en uso.',
                                                        'numeric' => 'El DNI debe ser un número.',
                                                        'digits_between' => 'El DNI debe tener entre 7 y 8 dígitos.',
                                                    ]),
                                                self::withoutBrowserAutofill(TextInput::make('telefono'))
                                                    ->label('Teléfono')
                                                    ->numeric()
                                                    ->minLength(6)
                                                    ->maxLength(20)
                                                    ->rules([
                                                        'digits_between:7,12',
                                                    ])
                                                    ->validationMessages([
                                                        'min' => 'El teléfono debe tener al menos :min caracteres.',
                                                        'max' => 'El teléfono no debe exceder los :max caracteres.',
                                                        'numeric' => 'El teléfono debe ser un número.',
                                                        'digits_between' => 'El teléfono debe tener entre 7 y 12 dígitos.',
                                                    ]),
                                            ]),
                                    ])
                                    ->action(function (array $arguments, array $data, Repeater $component): void {
                                        $client = Clients::create([
                                            'nombre' => $data['nombre'],
                                            'apellido' => $data['apellido'],
                                            'dni' => $data['dni'],
                                            'telefono' => $data['telefono'] ?? null,
                                        ]);

                                        if (! $client) {
                                            Notification::make()
                                                ->title('Error al crear el cliente')
                                                ->danger()
                                                ->send();

                                            return;
                                        }

                                        $itemKey = $arguments['item'];
                                        $state = $component->getState();

                                        $state[$itemKey] = array_merge($state[$itemKey] ?? [], [
                                            'last_name' => $client->apellido,
                                            'first_name' => $client->nombre,
                                            'dni' => $client->dni,
                                            'phone_number' => $client->telefono,
                                        ]);

                                        $component->state($state);

                                        Notification::make()
                                            ->title('Datos cargados')
                                            ->body("Se cargaron los datos de {$client->nombre} {$client->apellido}.")
                                            ->success()
                                            ->send();
                                    }),
                                Action::make('loadClient')
                                    ->visible(fn () => (bool) Auth::user()?->can('clients.view_any'))
                                    ->label('Cargar cliente')
                                    ->icon(Heroicon::User)
                                    ->color('primary')
                                    ->modalHeading('Buscar cliente')
                                    ->modalDescription('Seleccione un cliente para completar los datos del pasajero.')
                                    ->modalSubmitActionLabel('Cargar datos')
                                    ->modalWidth('4xl')
                                    ->schema([
                                        TableSelect::make('client_id')
                                            ->hiddenLabel()
                                            ->tableConfiguration(ClientsPickerTable::class)
                                            ->required()
                                            ->validationMessages([
                                                'required' => 'Debe seleccionar un cliente.',
                                            ]),
                                    ])
                                    ->action(function (array $arguments, array $data, Repeater $component): void {
                                        $client = Clients::find($data['client_id']);

                                        if (! $client) {
                                            Notification::make()
                                                ->title('Cliente no encontrado')
                                                ->danger()
                                                ->send();

                                            return;
                                        }

                                        // Bloquear clientes baneados (defensa extra: no deberían poder seleccionarse en el listado)
                                        if (! $client->can_buy) {
                                            $reason = filled($client->comments)
                                                ? " Motivo: {$client->comments}"
                                                : '';

                                            Notification::make()
                                                ->title('Cliente baneado')
                                                ->body("{$client->nombre} {$client->apellido} (DNI {$client->dni}) está baneado y no se le pueden vender boletos.{$reason}")
                                                ->danger()
                                                ->persistent()
                                                ->send();

                                            return;
                                        }

                                        $itemKey = $arguments['item'];
                                        $state = $component->getState();

                                        $state[$itemKey] = array_merge($state[$itemKey] ?? [], [
                                            'last_name' => $client->apellido,
                                            'first_name' => $client->nombre,
                                            'dni' => $client->dni,
                                            'phone_number' => $client->telefono,
                                        ]);

                                        $component->state($state);

                                        Notification::make()
                                            ->title('Datos cargados')
                                            ->body("Se cargaron los datos de {$client->nombre} {$client->apellido}.")
                                            ->success()
                                            ->send();
                                    }),
                            ])

                            ->extraAttributes(
                                ['class' => '[&_.fi-fo-repeater-item-header-label]:text-primary-600 dark:[&_.fi-fo-repeater-item-header-label]:text-primary-400']
                            )
                            ->minItems(fn (Get $get) => (int) $get('passengers_count'))
                            ->maxItems(fn (Get $get) => (int) $get('passengers_count'))
                            ->required()
                            ->addActionLabel('Agregar pasajero')
                            ->validationMessages([
                                'minItems' => 'Debe agregar al menos {min} pasajero(s).',
                                'maxItems' => 'No puede agregar más de {max} pasajero(s).',
                                'required' => 'Debe agregar al menos un pasajero.',
                            ])
                            ->afterStateHydrated(function ($state, callable $set, Get $get) {
                                $required = (int) $get('passengers_count');

                                if (count($state ?? []) !== $required) {
                                    $passengers = [];

                                    for ($i = 0; $i < $required; $i++) {
                                        $passengers[$i] = [
                                            'passenger_number' => $i + 1, // 1, 2, 3...
                                        ];
                                    }

                                    $set('passengers', $passengers);
                                }
                            })

                            ->deletable(false)
                            ->reorderable(false)
                            /* ->grid(2) */
                            ->itemLabel(function (array $state, ?string $uuid, $component): ?string {
                                $passengerNumber = $state['passenger_number'] ?? 1;
                                $formData = $component->getContainer()->getRawState();
                                $seatIds = $formData['seat_ids'] ?? [];
                                $returnSeatIds = $formData['return_seat_ids'] ?? [];

                                $seatId = $seatIds[$passengerNumber - 1] ?? null;
                                $returnSeatId = $returnSeatIds[$passengerNumber - 1] ?? null;

                                $idaBusId = Trip::find($formData['trip_id'] ?? null)?->bus_id;
                                $vueltaBusId = Trip::find($formData['return_trip_id'] ?? null)?->bus_id;

                                $seatNumberIda = null;
                                if ($seatId !== null && $seatId !== '' && $idaBusId) {
                                    $seatNumberIda = Seat::where('id', $seatId)->where('bus_id', $idaBusId)->value('seat_number');
                                }
                                $seatNumberVuelta = null;
                                if ($returnSeatId !== null && $returnSeatId !== '' && $vueltaBusId) {
                                    $seatNumberVuelta = Seat::where('id', $returnSeatId)->where('bus_id', $vueltaBusId)->value('seat_number');
                                }

                                $label = 'Pasajero '.$passengerNumber;
                                if ($seatNumberIda !== null) {
                                    $label .= ' | Asiento ida: '.$seatNumberIda;
                                } elseif ($seatId !== null && $seatId !== '') {
                                    $label .= ' | Asiento ida: '.$seatId;
                                }
                                if ($seatNumberVuelta !== null) {
                                    $label .= ' | Asiento vuelta: '.$seatNumberVuelta;
                                } elseif ($returnSeatId !== null && $returnSeatId !== '') {
                                    $label .= ' | Asiento vuelta: '.$returnSeatId;
                                }

                                return $label;
                            }),
                    ]),
                Step::make('Resumen')
                    ->schema([
                        ViewField::make('summary')
                            ->view('tickets.summary')
                            ->viewData(fn (Get $get) => [
                                'get' => $get,
                                'section' => 'trip',
                            ]),
                        self::observationField()
                            ->helperText('Se guarda en todos los boletos de esta venta. Opcional.'),
                        ViewField::make('summary_passengers')
                            ->view('tickets.summary')
                            ->viewData(fn (Get $get) => [
                                'get' => $get,
                                'section' => 'passengers',
                            ]),
                    ]),
            ])
                ->submitAction(new HtmlString('<button type="submit" class="fi-color fi-color-primary fi-bg-color-600 hover:fi-bg-color-500 dark:fi-bg-color-600 dark:hover:fi-bg-color-500 fi-text-color-0 hover:fi-text-color-0 dark:fi-text-color-0 dark:hover:fi-text-color-0 fi-btn fi-size-md  fi-ac-btn-action">Finalizar</button>'))
                ->skippable(false),
        ])->columns(0);
    }

    /**
     * Clase de cada tramo de un pasajero de la venta: la del asiento elegido
     * o, en un tramo sin fecha, la elegida en el paso Pasajeros. Sin clase
     * (o sin elegir todavía) el tramo es "Normal" (id y nombre null). Es la
     * misma regla que usa la emisión.
     *
     * @param  Closure(string): mixed  $root  Lee un campo de la raíz del formulario.
     * @param  array<string, mixed>  $passenger
     * @return list<array{seat_class_id: ?int, seat_class_name: ?string}>
     */
    public static function saleLegClasses(Closure $root, array $passenger, int $position): array
    {
        $legFields = [['sell_without_date_ida', 'seat_ids', 'outbound_seat_class']];

        if ((bool) $root('is_round_trip')) {
            $legFields[] = ['sell_without_date_vuelta', 'return_seat_ids', 'return_seat_class'];
        }

        $normal = ['seat_class_id' => null, 'seat_class_name' => null];
        $legs = [];

        foreach ($legFields as [$pendingField, $seatsField, $classField]) {
            if ((bool) $root($pendingField)) {
                $chosen = (string) ($passenger[$classField] ?? '');
                $options = filled($root('bus_id')) ? Bus::seatClassOptions((int) $root('bus_id')) : [];

                $legs[] = $chosen !== 'normal' && isset($options[$chosen])
                    ? ['seat_class_id' => (int) $chosen, 'seat_class_name' => $options[$chosen]]
                    : $normal;

                continue;
            }

            $seatIds = $root($seatsField);
            $seatIds = is_string($seatIds) ? (json_decode($seatIds, true) ?? []) : (array) $seatIds;
            $seatId = array_values($seatIds)[$position] ?? null;
            $seat = filled($seatId) ? Seat::query()->with('seatClass')->find($seatId) : null;

            $legs[] = $seat?->seatClass
                ? ['seat_class_id' => $seat->seat_class_id, 'seat_class_name' => $seat->seatClass->name]
                : $normal;
        }

        return $legs;
    }

    /**
     * Clase de un tramo sin fecha, entre las clases con asientos activos del
     * colectivo de la venta. Solo aparece (y es obligatoria) si ese tramo va
     * sin fecha y el colectivo tiene clases; si no, el tramo es "Normal".
     */
    private static function pendingLegClassSelect(string $name, string $label, string $pendingField): Select
    {
        $options = fn (Get $get): array => filled($get('../../bus_id')) ? Bus::seatClassOptions((int) $get('../../bus_id')) : [];

        return Select::make($name)
            ->label($label)
            ->options($options)
            ->placeholder('Elegí la clase')
            ->visible(fn (Get $get): bool => (bool) $get("../../{$pendingField}")
                && ($pendingField === 'sell_without_date_ida' || (bool) $get('../../is_round_trip'))
                && $options($get) !== [])
            ->required()
            ->in(fn (Get $get): array => array_map('strval', array_keys($options($get))))
            ->live()
            ->helperText('Al asignarle la fecha, va a viajar en un asiento de esta clase.')
            ->validationMessages([
                'required' => 'Elegí la '.mb_strtolower($label).'.',
                'in' => 'La clase elegida no existe en este colectivo.',
            ]);
    }

    /**
     * Tramos de un pasajero desde un campo de su ítem del repeater.
     *
     * @return list<array{seat_class_id: ?int, seat_class_name: ?string}>
     */
    private static function passengerLegClasses(Get $get): array
    {
        return self::saleLegClasses(
            fn (string $key): mixed => $get("../../{$key}"),
            [
                'outbound_seat_class' => $get('outbound_seat_class'),
                'return_seat_class' => $get('return_seat_class'),
            ],
            max(0, (int) $get('passenger_number') - 1),
        );
    }

    /**
     * Precio calculado de un pasajero (desde un campo de su ítem del
     * repeater), con la fotografía del precio fijo que guardó la venta: la
     * suma del precio de la clase de cada tramo. En solo ida nombra la clase
     * si no es "Normal", por ejemplo "Planta baja · $18.000,00".
     */
    public static function fixedPriceLabel(Get $get): ?string
    {
        return self::fixedPassageLabel(
            $get('../../fixed_price_snapshot'),
            (bool) $get('travels_with_child'),
            self::passengerLegClasses($get),
        );
    }

    /**
     * @param  list<array{seat_class_id: ?int, seat_class_name: ?string}>  $legs
     */
    public static function fixedPassageLabel(?string $snapshot, bool $withChild, array $legs): ?string
    {
        $price = FixedTicketPrice::passageFromSnapshot($snapshot, $withChild, array_column($legs, 'seat_class_id'));

        if ($price === null) {
            return null;
        }

        $amount = '$'.number_format($price, 2, ',', '.');
        $className = count($legs) === 1 ? $legs[0]['seat_class_name'] : null;

        return $className === null ? $amount : "{$className} · {$amount}";
    }

    /**
     * Desglose de un pasaje de ida y vuelta con precio fijo: el precio de
     * cada tramo según su clase, por ejemplo "Ida Planta alta $14.000 ·
     * Vuelta Planta baja $18.000". Los tramos "Normal" no nombran la clase.
     *
     * @param  list<array{seat_class_id: ?int, seat_class_name: ?string}>  $legs
     */
    public static function fixedLegBreakdown(?string $snapshot, bool $withChild, array $legs): ?string
    {
        if (count($legs) < 2) {
            return null;
        }

        $parts = [];

        foreach (['Ida', 'Vuelta'] as $i => $label) {
            $price = FixedTicketPrice::legFromSnapshot($snapshot, $legs[$i]['seat_class_id'], $withChild);

            if ($price === null) {
                return null;
            }

            $parts[] = trim("{$label} ".($legs[$i]['seat_class_name'] ?? '')).' '.self::money((float) $price);
        }

        return implode(' · ', $parts);
    }

    /**
     * Cuánto va a valer cada boleto de un pasaje de ida y vuelta, por ejemplo
     * "Ida $78.000 · Vuelta $78.000". Null en solo ida o sin precio: ahí el
     * precio del pasajero ya es el del único boleto.
     */
    public static function legBreakdown(int|float|null $passagePrice, bool $isRoundTrip): ?string
    {
        if (! $isRoundTrip || $passagePrice === null) {
            return null;
        }

        [$outbound, $return] = FixedTicketPrice::split($passagePrice, 2);

        return 'Ida '.self::money($outbound).' · Vuelta '.self::money($return);
    }

    /** Monto sin decimales si es entero ("$78.000") y con centavos si no ("$7.500,50"). */
    public static function money(float $amount): string
    {
        $decimals = fmod($amount, 1.0) === 0.0 ? 0 : 2;

        return '$'.number_format($amount, $decimals, ',', '.');
    }

    /**
     * Le pide al navegador que no autocomplete el campo con valores guardados:
     * en la venta y en la edición de boletos los datos se escriben a mano o
     * vienen del padrón (spec ticket-form-autofill). Todos los campos de texto
     * de esos formularios pasan por acá, así un cambio de técnica se hace en un
     * solo lugar. Chrome ignora esta indicación en su autocompletado de
     * direcciones (nombre, apellido, teléfono); se probaron las alternativas
     * conocidas sin éxito (ver design del cambio venta-sin-autocompletar).
     *
     * @template TField of Field
     *
     * @param  TField  $field
     * @return TField
     */
    public static function withoutBrowserAutofill(Field $field): Field
    {
        if ($field instanceof TextInput) {
            return $field->autocomplete(false);
        }

        return $field->extraInputAttributes(['autocomplete' => 'off'], merge: true);
    }

    /**
     * Campo "Observaciones" (nota interna del boleto, nunca visible para el
     * pasajero). Lo comparten la venta y la edición del boleto, y solo se
     * muestra con el parámetro "Observaciones en la venta" prendido. El contador
     * se calcula en el navegador para no hacer un request por tecla.
     */
    public static function observationField(): Textarea
    {
        $max = Ticket::MAX_OBSERVATION_LENGTH;

        return self::withoutBrowserAutofill(Textarea::make('observation'))
            ->label('Observaciones')
            ->placeholder('Ej: Baja en el peaje de Metán. Paga el saldo al subir.')
            ->rows(3)
            ->maxLength($max)
            ->columnSpanFull()
            ->visible(fn (): bool => Setting::observacionesActivas())
            ->hint(new HtmlString(
                '<span class="tabular-nums" x-data x-text="(($wire.data?.observation ?? \'\').length) + \' / '.$max.'\'">0 / '.$max.'</span>'
            ))
            ->validationMessages([
                'max' => 'La observación no puede superar los :max caracteres.',
            ]);
    }

    /**
     * Acción (modal) para ver paradas y horarios del colectivo elegido.
     * Se muestra como botón sufijo del select Colectivo y se activa sólo
     * cuando hay colectivo seleccionado.
     */
    /**
     * Al avanzar el paso 1: si el viaje de un tramo cambió respecto del que
     * tenía los asientos elegidos, libera las reservas de la sesión en el viaje
     * abandonado y descarta la selección de ese tramo (sin aviso de
     * "asientos expirados"). Recuerda los viajes actuales para la próxima vez.
     */
    private static function releaseAbandonedTrips(Get $get, Set $set): void
    {
        $outboundTripId = $get('sell_without_date_ida') ? null : $get('trip_id');
        $returnTripId = ($get('is_round_trip') && ! $get('sell_without_date_vuelta')) ? $get('return_trip_id') : null;

        $legs = [
            ['reserved' => 'reserved_trip_id', 'current' => $outboundTripId, 'seats' => 'seat_ids'],
            ['reserved' => 'reserved_return_trip_id', 'current' => $returnTripId, 'seats' => 'return_seat_ids'],
        ];

        foreach ($legs as $leg) {
            $reservedTripId = $get($leg['reserved']);
            $currentTripId = filled($leg['current']) ? (int) $leg['current'] : null;

            if (filled($reservedTripId) && (int) $reservedTripId !== $currentTripId) {
                SeatReservation::releaseBySession(session()->getId(), [(int) $reservedTripId]);
                $set($leg['seats'], []);
            }

            $set($leg['reserved'], $currentTripId);
        }
    }

    private static function stopsAndTimesModal(): Action
    {
        return Action::make('ver_paradas_y_horarios')
            ->label('Paradas y horarios')
            ->icon('heroicon-m-clock')
            ->color('gray')
            ->extraAttributes(['title' => 'Ver paradas y horarios del colectivo'])
            ->visible(fn (Action $action): bool => filled(data_get($action->getLivewire(), 'data.bus_id')))
            ->modalHeading(function (Action $action) {
                $bus = self::busForAction($action);

                return 'Paradas y horarios'.($bus !== null ? ' — '.$bus->name : '');
            })
            ->modalDescription('Horarios del colectivo segun paradas configuradas')
            ->modalWidth('5xl')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Cerrar')
            ->modalContent(function (Action $action) {
                $bus = self::busForAction($action);

                if ($bus === null) {
                    return null;
                }

                return view('filament.tickets.paradas-horarios', [
                    'bus' => $bus,
                    'rutas' => self::busRoutesForModal($bus->id),
                ]);
            });
    }

    /** Colectivo elegido en el formulario, leído del estado Livewire. */
    private static function busForAction(Action $action): ?Bus
    {
        $busId = data_get($action->getLivewire(), 'data.bus_id');

        return blank($busId) ? null : Bus::query()->find($busId);
    }

    /**
     * Rutas activas del colectivo con sus horarios activos y sus paradas
     * (con la ubicación), para armar el modal de paradas y horarios.
     */
    private static function busRoutesForModal(mixed $busId): Collection
    {
        return Route::query()
            ->where('bus_id', $busId)
            ->where('is_active', true)
            ->with([
                'stops.location',
                'schedules' => fn ($q) => $q->where('is_active', true),
            ])
            ->orderBy('id')
            ->get();
    }

    /**
     * Horario único disponible para el tramo/fecha actuales: ida (origen →
     * destino) o vuelta (destino → origen). Si existe exactamente uno, duelve
     * su id para usarlo como default del select (mechanismo `default()` de
     * Filament) y para preseleccionarlo cuando cambian los campos de los que
     * dependen sus opciones; con ninguno o más de uno duelve null y el
     * vendedor elige manualmente.
     *
     * Aplica los mismos filtros que las opciones de cada select (horarios
     * activos y rutas activas del colectivo, segmento válido, venta fuera de
     * término y, en la vuelta, salir después del horario de ida si es el
     * mismo día).
     */
    private static function autoSelectedScheduleId(Get $get, string $leg = 'ida'): ?int
    {
        if ($leg === 'vuelta') {
            $date = $get('return_date');
            $fromLocationId = $get('destination_location_id');
            $toLocationId = $get('origin_location_id');

            // Vuelta el mismo día que la ida: debe salir después del horario
            // de ida seleccionado.
            $afterDepartureTime = null;

            if ($date && $get('schedule_id')) {
                $idaDate = $get('departure_date');

                if ($idaDate) {
                    $dateIda = is_string($idaDate) ? Carbon::parse($idaDate) : $idaDate;
                    $dateVuelta = is_string($date) ? Carbon::parse($date) : $date;

                    if ($dateIda->format('Y-m-d') === $dateVuelta->format('Y-m-d')) {
                        $afterDepartureTime = Schedule::find($get('schedule_id'))?->forDate($idaDate)?->departure_time;
                    }
                }
            }
        } else {
            $date = $get('departure_date');
            $fromLocationId = $get('origin_location_id');
            $toLocationId = $get('destination_location_id');
            $afterDepartureTime = null;
        }

        if (blank($get('bus_id')) || blank($date) || blank($fromLocationId) || blank($toLocationId)) {
            return null;
        }

        $schedules = Schedule::query()
            ->bookable()
            ->whereHas('route', fn ($q) => $q->whereIn('bus_id', self::lineBusIds($get('bus_id'))))
            ->whereHas('route.stops', fn ($q) => $q->where('location_id', $fromLocationId))
            ->whereHas('route.stops', fn ($q) => $q->where('location_id', $toLocationId))
            ->get()
            ->map(fn (Schedule $schedule): Schedule => $schedule->forDate($date))
            ->filter(fn ($schedule) => $schedule->route->isValidSegment(
                (int) $fromLocationId,
                (int) $toLocationId,
            ));

        // Vuelta el mismo día que la ida: el horario de vuelta debe salir
        // después del horario de ida seleccionado.
        if ($afterDepartureTime !== null) {
            $afterTime = Carbon::parse($afterDepartureTime)->format('H:i:s');
            $schedules = $schedules->filter(fn ($schedule) => $schedule->departure_time !== null
                && Carbon::parse($schedule->departure_time)->format('H:i:s') > $afterTime);
        }

        // Venta fuera de término: sin el permiso no se listan fechas
        // anteriores ni salidas ya vencidas.
        $schedules = $schedules->filter(fn ($schedule) => SaleCutoff::blockReasonForSchedule(
            $date,
            $schedule,
            (int) $fromLocationId,
        ) === null);

        $schedules = self::withServiceOn($schedules, $date);

        return $schedules->count() === 1
            ? (int) $schedules->first()->getKey()
            : null;
    }

    /**
     * Ids de los colectivos que comparten línea con el elegido, o solo el
     * elegido si no tiene línea.
     *
     * @return array<int, int>
     */
    private static function lineBusIds(mixed $busId): array
    {
        return Bus::idsInSameLineAs($busId);
    }

    /**
     * Opciones del selector Colectivo: los colectivos que no son refuerzo, del
     * más viejo al más nuevo (el primero es el valor por defecto). Se
     * conserva el colectivo ya guardado aunque sea refuerzo, para que una venta
     * existente no quede sin valor al editarla.
     *
     * @return array<int, string>
     */
    private static function saleBusOptions(mixed $currentBusId): array
    {
        return Bus::query()
            ->where(function ($query) use ($currentBusId): void {
                $query->where('is_reinforcement', false);

                if (filled($currentBusId)) {
                    $query->orWhere('id', $currentBusId);
                }
            })
            ->orderBy('created_at')
            ->orderBy('id')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * ¿El select tiene más de 10 opciones como para mostrar el buscador? Con
     * pocas estorba. Cuenta las opciones dentro de cada grupo (Destino viene
     * agrupado por sentido), no la cantidad de grupos.
     *
     * @param  array<int|string, string|array<int, string>>  $options
     */
    private static function hasEnoughOptionsToSearch(array $options): bool
    {
        $count = 0;

        foreach ($options as $option) {
            $count += is_array($option) ? count($option) : 1;
        }

        return $count > 10;
    }

    /**
     * ¿Origen y Destino se muestran con el estilo detallado (Parámetros > Venta)?
     */
    private static function detailedSelectors(): bool
    {
        return Setting::selectoresDetallados();
    }

    /**
     * Opciones del select Origen: las paradas de todas las rutas activas de la
     * línea del colectivo, sin repetir localidades. En estilo detallado cada
     * parada se numera con su posición en la primera ruta de la línea que la
     * contiene; en el simple se muestra solo el nombre.
     *
     * @return array<int, string>
     */
    private static function originOptions(mixed $busId, bool $detailed): array
    {
        $lineBusIds = self::lineBusIds($busId);

        if ($lineBusIds === []) {
            return [];
        }

        $routes = Route::query()
            ->whereIn('bus_id', $lineBusIds)
            ->where('is_active', true)
            ->with('stops.location')
            ->orderBy('id')
            ->get();

        $options = [];

        foreach ($routes as $route) {
            foreach ($route->stops as $position => $stop) {
                if ($stop->location?->is_active === false || array_key_exists($stop->location_id, $options)) {
                    continue;
                }

                $options[$stop->location_id] = $detailed
                    ? self::stopOptionLabel($position + 1, (string) $stop->location->name)
                    : (string) $stop->location->name;
            }
        }

        return $options;
    }

    /**
     * Opciones del select Destino: paradas posteriores al origen en las rutas
     * activas de la línea del colectivo. En estilo detallado se agrupan por
     * sentido y se numeran con la posición de la parada dentro de su ruta
     * (mismo criterio que Origen); en el simple son una lista plana, sin
     * repetir, ordenada por posición de la parada y luego por ruta.
     *
     * @return array<string, array<int, string>>|array<int, string>
     */
    private static function destinationOptions(mixed $busId, mixed $originId, bool $detailed): array
    {
        if (blank($busId) || blank($originId)) {
            return [];
        }

        $rows = RouteStop::query()
            ->withoutGlobalScopes()
            ->from('route_stops as destination')
            ->join('route_stops as origin', function ($join) use ($originId) {
                $join->on('destination.route_id', '=', 'origin.route_id')
                    ->where('origin.location_id', $originId);
            })
            ->join('routes', 'routes.id', '=', 'destination.route_id')
            ->whereNull('routes.deleted_at')
            ->whereNull('destination.deleted_at')
            ->whereNull('origin.deleted_at')
            ->where('routes.is_active', true)
            ->whereIn('routes.bus_id', self::lineBusIds($busId))
            ->whereColumn('destination.stop_order', '>', 'origin.stop_order')
            ->where('destination.location_id', '!=', $originId)
            ->join('locations', 'locations.id', '=', 'destination.location_id')
            ->orderBy('destination.route_id')
            ->orderBy('destination.stop_order')
            ->get([
                'destination.route_id',
                'destination.location_id',
                'destination.stop_order',
                'destination.departure_offset_minutes',
                'locations.name',
            ]);

        if (! $detailed) {
            return $rows
                ->sortBy([['stop_order', 'asc'], ['route_id', 'asc']])
                ->unique('location_id')
                ->mapWithKeys(fn ($row): array => [(int) $row->location_id => (string) $row->name])
                ->all();
        }

        $routeMeta = [];
        $groups = [];

        foreach ($rows as $row) {
            $routeId = (int) $row->route_id;

            // [etiqueta del grupo, posición de cada localidad] por ruta. No se
            // usa stop_order: tiene huecos si se eliminaron paradas.
            if (! array_key_exists($routeId, $routeMeta)) {
                $route = Route::query()->with('stops.location')->find($routeId);
                $routeMeta[$routeId] = [
                    $route !== null ? self::routeGroupLabel($route) : 'Ruta',
                    $route?->stops->pluck('location_id')->flip()->all() ?? [],
                ];
            }
            [$groupLabel, $positions] = $routeMeta[$routeId];

            $groups[$groupLabel][(int) $row->location_id] ??= self::stopOptionLabel(
                $positions[(int) $row->location_id] + 1,
                (string) $row->name,
            );
        }

        return $groups;
    }

    /**
     * Etiqueta de una parada para las opciones: "3 · Tolosa".
     */
    private static function stopOptionLabel(int $order, string $locationName): string
    {
        return "{$order} · {$locationName}";
    }

    /**
     * Encabezado del grupo de destinos por sentido: "Hacia Salta", según la
     * última parada de la ruta. Regular y refuerzo con el mismo sentido caen
     * en el mismo grupo.
     */
    private static function routeGroupLabel(Route $route): string
    {
        $last = $route->stops->last()?->location?->name;

        return $last !== null
            ? "Hacia {$last}"
            : (string) ($route->name ?? 'Ruta');
    }

    /**
     * Colectivo que viaja en el horario elegido. Si no hay horario, el del selector.
     */
    private static function busNameFor(mixed $scheduleId, mixed $busId): string
    {
        $scheduleBusName = filled($scheduleId) ? Schedule::find($scheduleId)?->route?->bus?->name : null;

        if ($scheduleBusName !== null) {
            return $scheduleBusName;
        }

        return filled($busId) ? (Bus::find($busId)?->name ?? '—') : '—';
    }

    /**
     * Etiqueta de un horario en el select: incluye el colectivo al que pertenece,
     * porque dentro de una línea puede ser un refuerzo.
     */
    private static function scheduleOptionLabel(Schedule $schedule): string
    {
        $busName = $schedule->route?->bus?->name;

        return $busName !== null
            ? "{$schedule->display_name} · {$busName}"
            : $schedule->display_name;
    }

    /**
     * Ayuda de los interruptores de venta sin fecha (ida y vuelta). Menciona
     * el panel de clientes solo cuando está activo.
     */
    public static function withoutDateHelperText(): string
    {
        return Setting::panelClientesActivo()
            ? 'El boleto se vende sin fecha ni horario y se asignan después desde la opción "reprogramar boleto", o el pasajero los elige desde el panel de clientes.'
            : 'El boleto se vende sin fecha ni horario y se asignan después desde la opción "reprogramar boleto".';
    }

    /**
     * Aviso para quien tiene el permiso de días sin servicio y eligió uno.
     *
     * @param  list<int>  $routeIds
     */
    private static function serviceDayWarning(mixed $date, array $routeIds): ?string
    {
        return ServiceDays::userCanBypass() ? ServiceDays::warning($date, $routeIds) : null;
    }

    /**
     * Rutas del tramo de un calendario (ida: origen a destino; vuelta: al
     * revés), de los colectivos de la línea elegida.
     *
     * @return list<int>
     */
    private static function segmentRouteIds(Get $get, string $leg = 'ida'): array
    {
        [$fromLocationId, $toLocationId] = $leg === 'vuelta'
            ? [$get('destination_location_id'), $get('origin_location_id')]
            : [$get('origin_location_id'), $get('destination_location_id')];

        return ServiceDays::routeIdsForSegment($fromLocationId, $toLocationId, self::lineBusIds($get('bus_id')) ?: null);
    }

    /**
     * Rutas contra las que se valida la fecha de un tramo: la del horario ya
     * elegido o, si todavía no hay horario, las del tramo.
     *
     * @return list<int>
     */
    private static function serviceDayRouteIds(Get $get, string $leg = 'ida'): array
    {
        $scheduleId = $get($leg === 'vuelta' ? 'return_schedule_id' : 'schedule_id');
        $routeId = filled($scheduleId) ? Schedule::query()->whereKey($scheduleId)->value('route_id') : null;

        return $routeId !== null ? [(int) $routeId] : self::segmentRouteIds($get, $leg);
    }

    /**
     * Horarios cuya ruta tiene servicio en la fecha (App\Support\ServiceDays).
     * Con el permiso de días sin servicio se ofrecen todos.
     *
     * @param  Collection<int, Schedule>  $schedules
     * @return Collection<int, Schedule>
     */
    private static function withServiceOn(Collection $schedules, mixed $date): Collection
    {
        if (blank($date) || ServiceDays::userCanBypass()) {
            return $schedules;
        }

        return $schedules->filter(fn (Schedule $schedule): bool => ServiceDays::hasService($date, (int) $schedule->route_id));
    }

    /**
     * Regla de validación de un DNI de la venta (adulto o menor): no puede
     * repetirse dentro de la venta. Falla si el mismo DNI está cargado en
     * cualquier otro campo DNI de la venta (de adulto o de menor).
     */
    private static function distinctSaleDniRule(Get $get, string $field): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($get, $field): void {
            $dni = trim((string) $value);

            if ($dni === '' || ! preg_match('/passengers\.([^.]+)\.(?:child_data\.)?dni$/', $attribute, $matches)) {
                return;
            }

            foreach (TripPassengerConflicts::saleDniSlots((array) $get('../../passengers')) as $slot) {
                $isCurrentField = (string) $slot['key'] === $matches[1] && $slot['field'] === $field;

                if (! $isCurrentField && $slot['dni'] === $dni) {
                    $fail('Este DNI ya está cargado en otro pasajero de la venta.');

                    return;
                }
            }
        };
    }

    /**
     * Regla de validación: la fecha debe tener servicio en las rutas del
     * tramo (o la del horario elegido), salvo permiso.
     *
     * @param  list<int>  $routeIds
     */
    private static function serviceDayRule(array $routeIds): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($routeIds): void {
            $reason = ServiceDays::blockReason($value, routeIds: $routeIds);

            if ($reason !== null) {
                $fail($reason);
            }
        };
    }
}
