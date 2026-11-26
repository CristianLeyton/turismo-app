{{-- resources/views/tickets/summary.blade.php --}}

@php
    use Carbon\Carbon;

    $bus = $get('bus_id') ? \App\Models\Bus::find($get('bus_id')) : null;
    $originLocation = \App\Models\Location::find($get('origin_location_id'));
    $destinationLocation = \App\Models\Location::find($get('destination_location_id'));

    $trip = $get('trip_id') ? \App\Models\Trip::find($get('trip_id')) : null;
    $returnTrip = $get('return_trip_id') ? \App\Models\Trip::find($get('return_trip_id')) : null;

    $schedule = $get('schedule_id') ? \App\Models\Schedule::find($get('schedule_id')) : null;
    $returnSchedule = $get('return_schedule_id') ? \App\Models\Schedule::find($get('return_schedule_id')) : null;

    $route = $trip?->route ?? $schedule?->route;
    $returnRoute = $returnTrip?->route ?? $returnSchedule?->route;

    // Cálculo centralizado (compartido con el header de pasos intermedios del wizard)
    $timesService = app(\App\Services\TripTimesService::class);
    $idaTimes = $timesService->getLegTimes(
        $trip,
        $schedule,
        $get('origin_location_id'),
        $get('destination_location_id'),
    );
    $vueltaTimes = $timesService->getLegTimes(
        $returnTrip,
        $returnSchedule,
        $get('destination_location_id'),
        $get('origin_location_id'),
    );

    $idaBoardingDeparture = $idaTimes['departure'];
    $idaBoardingArrival = $idaTimes['arrival'];
    $vueltaBoardingDeparture = $vueltaTimes['departure'];
    $vueltaBoardingArrival = $vueltaTimes['arrival'];

    // El paso "Resumen" renderiza la vista dos veces ('trip' y 'passengers')
    // para ubicar el campo Observaciones entre las dos partes.
    $section = $section ?? 'all';

    $passengers = $get('passengers') ?? [];
    $seatIds = $get('seat_ids') ?? [];
    $returnSeatIds = $get('return_seat_ids') ?? [];

    $seatNumbersByIda =
        is_array($seatIds) && $trip?->bus_id
            ? \App\Models\Seat::whereIn('id', $seatIds)
                ->where('bus_id', $trip->bus_id)
                ->pluck('seat_number', 'id')
                ->toArray()
            : [];
    $seatNumbersByVuelta =
        is_array($returnSeatIds) && $returnTrip?->bus_id
            ? \App\Models\Seat::whereIn('id', $returnSeatIds)
                ->where('bus_id', $returnTrip->bus_id)
                ->pluck('seat_number', 'id')
                ->toArray()
            : [];
@endphp

<div class="space-y-6">

    @if ($section !== 'passengers')
    {{-- ================== RESUMEN GENERAL ================== --}}
    <div
        class="rounded-xl border p-5
                bg-white dark:bg-gray-900
                border-gray-200 dark:border-gray-700">

        <div class="flex flex-col md:flex-row md:justify-between gap-4">
            <div>
                <h2 class="text-2xl font-bold text-gray-900 dark:text-gray-100">
                    <span class="text-primary-600 dark:text-primary-400">{{ $originLocation?->name ?? 'Origen' }} </span>
                    →
                    <span class="text-primary-600 dark:text-primary-400">{{ $destinationLocation?->name ?? 'Destino' }}</span>
                </h2>



                <p class="text-sm text-gray-600 dark:text-gray-400 mt-1">
                    <strong class="font-semibold"> Ida: </strong>
                    @if (filled($get('departure_date')))
                        {{ Carbon::parse($get('departure_date'))->format('d/m/Y') }}
                        •
                        {{ $idaBoardingDeparture ? Carbon::parse($idaBoardingDeparture)->format('H:i') : '--:--' }}
                        →
                        {{ $idaBoardingArrival ? Carbon::parse($idaBoardingArrival)->format('H:i') : '--:--' }}
                    @else
                        <span class="font-semibold text-amber-600 dark:text-amber-400">Fecha y horario a confirmar</span>
                    @endif
                </p>

                {{-- El colectivo se elige siempre (bus_id requerido); el nombre
                     viene del bus elegido aunque el tramo aún no tenga viaje. --}}
                @php $busName = $bus?->name ?? ($get('bus_id') ? \App\Models\Bus::find($get('bus_id'))?->name : null); @endphp
                @if ($busName)
                    <p class="text-sm text-gray-600 dark:text-gray-400">
                        <strong class="font-semibold">Colectivo:</strong>
                        <span class="text-primary-600 dark:text-primary-400">{{ $busName }}</span>
                    </p>
                @endif

                <p class="text-sm text-gray-600 dark:text-gray-400">
                    <span class="font-semibold"> Ruta: </span>
                    <span class="text-primary-600 dark:text-primary-400">
                        {{ $route?->name ?? 'No especificada' }}
                    </span>
                </p>
            </div>

            <div class="text-left md:text-right">
                <div class="text-sm text-gray-500 dark:text-gray-400 uppercase">
                    Pasajeros
                </div>
                <div class="text-3xl font-bold text-primary-600 dark:text-primary-400">
                    {{ $get('passengers_count') }}
                </div>
            </div>
        </div>

        @if ($get('is_round_trip'))
            <div
                class="mt-4 pt-4 border-t border-gray-200 dark:border-gray-700 text-sm text-gray-600 dark:text-gray-400">
                <strong class="font-semibold"> Vuelta: </strong>
                @if (filled($get('return_date')))
                    {{ Carbon::parse($get('return_date'))->format('d/m/Y') }}
                    •
                    {{ $vueltaBoardingDeparture ? Carbon::parse($vueltaBoardingDeparture)->format('H:i') : '--:--' }}
                    →
                    {{ $vueltaBoardingArrival ? Carbon::parse($vueltaBoardingArrival)->format('H:i') : '--:--' }}
                @else
                    <span class="font-semibold text-amber-600 dark:text-amber-400">Fecha y horario a confirmar</span>
                @endif

                @if ($returnTrip?->bus)
                    <br> <span class="font-semibold">Colectivo:</span>
                    <span class="text-primary-600 dark:text-primary-400">{{ $returnTrip->bus->name }}</span>
                @endif
                <br> <span class="font-semibold">Ruta:</span>
                <span class="text-primary-600 dark:text-primary-400">
                    {{ $returnRoute?->name ?? 'No especificada' }}</span>
            </div>
        @endif
    </div>

    @endif

    @if ($section !== 'trip')
    {{-- ================== PASAJEROS ================== --}}
    <div class="space-y-4">

        <h3 class="text-xl font-bold text-gray-900 dark:text-gray-100">
            Pasajeros
        </h3>

        @foreach ($passengers as $index => $passenger)
            @php
                static $passengerCounter = 0;
                $currentPassengerIndex = $passengerCounter++;

                $seatId = null;
                $returnSeatId = null;

                if (is_array($seatIds) && count($seatIds) > 0) {
                    if (count($seatIds) === 1) {
                        $seatId = reset($seatIds);
                    } else {
                        $seatId = $seatIds[$currentPassengerIndex] ?? null;
                    }
                }

                if (is_array($returnSeatIds) && count($returnSeatIds) > 0) {
                    if (count($returnSeatIds) === 1) {
                        $returnSeatId = reset($returnSeatIds);
                    } else {
                        $returnSeatId = $returnSeatIds[$currentPassengerIndex] ?? null;
                    }
                }

                $seatNumber =
                    $seatId !== null && isset($seatNumbersByIda[$seatId]) ? $seatNumbersByIda[$seatId] : $seatId;
                $returnSeatNumber =
                    $returnSeatId !== null && isset($seatNumbersByVuelta[$returnSeatId])
                        ? $seatNumbersByVuelta[$returnSeatId]
                        : $returnSeatId;
            @endphp

            <div
                class="rounded-xl border p-5
                        bg-white dark:bg-gray-900
                        border-gray-200 dark:border-gray-700">

                {{-- Datos principales --}}
                <div class="flex justify-between gap-3 mb-1 flex-nowrap">
                    <div>
                        <div class="text-sm text-gray-500 dark:text-gray-400 mb-1">
                            Pasajero N°{{ is_numeric($index) ? $index + 1 : 1 }}
                        </div>
                        <div class="text-lg font-semibold text-gray-900 dark:text-gray-100">
                            {{ $passenger['last_name'] ?? '' }}
                            {{ $passenger['first_name'] ?? '' }}
                        </div>

                        <div class="text-sm text-gray-600 dark:text-gray-400">
                            <div class="text-sm text-gray-600 dark:text-gray-400 mt-1">
                                <span class="font-semibold">Documento: </span>
                                {{ $passenger['dni'] ?? 'No especificado' }}
                            </div>
                        </div>

                        @if (!empty($passenger['phone_number']))
                            <div class="text-sm text-gray-600 dark:text-gray-400 mt-1">
                                <span class="font-semibold">Teléfono: </span> {{ $passenger['phone_number'] }}
                            </div>
                        @endif
                    </div>

                    <span
                        class="self-start md:self-center
                                 px-3 py-1 rounded-full text-xs font-medium
                                 bg-gray-100 dark:bg-gray-800
                                 text-primary-600 dark:text-primary-400">
                        Adulto
                    </span>
                </div>

                {{-- Menor acompañante --}}
                @if (!empty($passenger['travels_with_child']) && !empty($passenger['child_data']))
                    <div
                        class="border-l-4 border-primary-500 pl-4 py-2 my-2
                                bg-gray-50 dark:bg-gray-800 rounded">
                        <div
                            class="text-sm font-semibold text-primary-600 dark:text-primary-400 flex flex-row justify-between gap-3 mb-1 flex-nowrap">
                            <span> Acompañante </span>
                            <span
                                class="self-start md:self-center
                                 px-3 py-1 rounded-full text-xs font-medium
                                 bg-gray-100 dark:bg-gray-900
                                 text-primary-600 dark:text-primary-400 mr-3">
                                Menor
                            </span>
                        </div>
                        <div class="text-sm text-gray-700 dark:text-gray-300">
                            {{ $passenger['child_data']['last_name'] ?? '' }}
                            {{ $passenger['child_data']['first_name'] ?? '' }}

                            <div class="text-sm text-gray-600 dark:text-gray-400 mt-1">
                                <span class="font-semibold"> Documento: </span>
                                {{ $passenger['child_data']['dni'] ?? 'No especificado' }}
                            </div>

                        </div>
                    </div>
                @endif

                {{-- Mascotas acompañantes --}}
                @if (!empty($passenger['travels_with_pets']) && !empty($passenger['pet_data']))
                    <div
                        class="border-l-4 border-orange-500 pl-4 py-2 my-2
                                bg-gray-50 dark:bg-gray-800 rounded">
                        <div
                            class="text-sm font-semibold text-orange-600 dark:text-orange-400 flex flex-row justify-between gap-3 mb-1 flex-nowrap">
                            <span> Acompañante </span>
                            <span
                                class="self-start md:self-center
                                 px-3 py-1 rounded-full text-xs font-medium
                                 bg-gray-100 dark:bg-gray-900
                                 text-orange-600 dark:text-orange-400 mr-3">
                                Mascota(s)
                            </span>
                        </div>
                        <div class="text-sm text-gray-700 dark:text-gray-300">
                            <div class="text-sm text-gray-600 dark:text-gray-400">
                                <span class="font-semibold"> Mascotas: </span>
                                {{ $passenger['pet_data']['pet_names'] ?? 'No especificado' }}
                            </div>

                            <div class="text-sm text-gray-600 dark:text-gray-400 mt-1">
                                <span class="font-semibold"> Cantidad: </span>
                                {{ $passenger['pet_data']['pet_count'] ?? 'No especificado' }}
                            </div>
                        </div>
                    </div>
                @endif

                {{-- Asientos (más pequeños y discretos) --}}
                <div class="text-sm text-gray-600 dark:text-gray-400 mb-2">
                    <span class="font-semibold ">Asientos: </span>
                </div>
                <div class="flex gap-3 mb-2">
                    <div
                        class="flex items-center gap-2
                                px-3 py-2 rounded-lg
                                bg-gray-100 dark:bg-gray-800">
                        <span class="text-xs text-gray-500 dark:text-gray-400 uppercase">
                            Ida
                        </span>
                        <span class="text-lg font-bold text-gray-900 dark:text-gray-100">
                            {{ $get('sell_without_date_ida') ? 'A asignar' : $seatNumber ?? '—' }}
                        </span>
                    </div>

                    @if ($get('is_round_trip'))
                        <div
                            class="flex items-center gap-2
                                    px-3 py-2 rounded-lg
                                    bg-gray-100 dark:bg-gray-800">
                            <span class="text-xs text-gray-500 dark:text-gray-400 uppercase">
                                Vuelta
                            </span>
                            <span class="text-lg font-bold text-gray-900 dark:text-gray-100">
                                {{ $get('sell_without_date_vuelta') ? 'A asignar' : $returnSeatNumber ?? '—' }}
                            </span>
                        </div>
                    @endif
                </div>

                {{-- Información de pago --}}
                <div class="border-t border-gray-200 dark:border-gray-700 pt-3 mt-3">
                    <div class="flex justify-between items-center gap-4">
                        <div class="flex-1">
                            <div class="text-sm text-gray-500 dark:text-gray-400 mb-1">
                                Precio
                            </div>
                            <div class="text-lg font-semibold text-primary-600 dark:text-primary-400">
                                @php
                                    // Con precio fijo se muestra el calculado (la clase de cada
                                    // tramo), no lo que traiga el formulario.
                                    $saleLegs = \App\Filament\Resources\Tickets\Schemas\TicketForm::saleLegClasses(
                                        fn (string $key): mixed => $get($key),
                                        $passenger,
                                        max(0, (int) ($passenger['passenger_number'] ?? ($loop->index + 1)) - 1),
                                    );
                                    $withChild = (bool) ($passenger['travels_with_child'] ?? false);
                                    $fixedLabel = \App\Filament\Resources\Tickets\Schemas\TicketForm::fixedPassageLabel($get('fixed_price_snapshot'), $withChild, $saleLegs);
                                    $legBreakdown = $fixedLabel !== null
                                        ? \App\Filament\Resources\Tickets\Schemas\TicketForm::fixedLegBreakdown($get('fixed_price_snapshot'), $withChild, $saleLegs)
                                        : \App\Filament\Resources\Tickets\Schemas\TicketForm::legBreakdown(
                                            isset($passenger['price']) && is_numeric($passenger['price']) ? (float) $passenger['price'] : null,
                                            (bool) $get('is_round_trip'),
                                        );
                                @endphp
                                @if ($fixedLabel !== null)
                                    {{ $fixedLabel }}
                                @else
                                    ${{ isset($passenger['price']) && is_numeric($passenger['price'])
                                        ? number_format($passenger['price'], 2, ',', '.')
                                        : 'No especificado' }}
                                @endif
                            </div>
                            @if ($legBreakdown)
                                <div class="text-xs text-gray-500 dark:text-gray-400">{{ $legBreakdown }}</div>
                            @endif
                        </div>
                        <div class="flex-1 text-right">
                            <div class="text-sm text-gray-500 dark:text-gray-400 mb-1">
                                Método de pago
                            </div>
                            @if (filled($passenger['payment_method'] ?? null))
                                <span
                                    class="inline-block px-3 py-1 rounded-full text-xs font-semibold {{ \App\Models\PaymentMethod::badgeClasses($passenger['payment_method']) }}">
                                    {{ \App\Models\PaymentMethod::label($passenger['payment_method']) }}
                                </span>
                            @else
                                <span class="text-gray-500">No especificado</span>
                            @endif
                        </div>
                    </div>
                </div>

            </div>
        @endforeach


    </div>

    @endif

</div>
