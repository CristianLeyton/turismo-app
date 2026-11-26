@php
    $tripId = $trip_id ?? null;
    $requiredSeats = (int) ($passengers_count ?? 0);
    // Sólo para calcular "reservado por mí" en el servidor: nunca se escribe
    // en el HTML ni viaja en los pedidos (la API usa la sesión del pedido).
    $sessionId = session()->getId();
    $enableReservation = $enable_reservation ?? false;
    $reservationTimeout = $reservation_timeout ?? 5;

    $trip = $trip ?? ($tripId ? \App\Models\Trip::find($tripId) : null);
    $layoutData = $trip ? $trip->getFullLayoutData() : null;

    // Obtener pisos disponibles
    $floors = $layoutData['seats'] ?? [];

    // Clases de asiento. Sin asientos con clase, el selector se ve como
    // siempre: sin franja, sin leyenda y con el tooltip de antes.
    // - $seat_class_restriction: clase del boleto que se reprograma ("normal"
    //   o id); los asientos de otras clases no se pueden elegir.
    // - $class_sale_pricing (venta): con el precio fijo, muestra el precio de
    //   cada clase y bloquea los asientos de una clase sin precio.
    $classRestriction = isset($seat_class_restriction) && $seat_class_restriction !== null ? (string) $seat_class_restriction : null;
    $classRestrictionName = $seat_class_restriction_name ?? null;
    $classRestrictionHint = $seat_class_restriction_hint ?? null;
    $showClassPrices = ($class_sale_pricing ?? false) && \App\Support\FixedTicketPrice::isActive();
    $pricePeriod = $showClassPrices ? \App\Support\FixedTicketPrice::periodFor(today()) : null;
    $allLayoutSeats = collect($floors)->flatten(1);
    $hasSeatClasses = $allLayoutSeats->contains(fn (array $s): bool => filled($s['seat_class_id'] ?? null));
    $seatClassKey = fn (array $s): string => filled($s['seat_class_id'] ?? null) ? (string) $s['seat_class_id'] : 'normal';
    $classPriceOf = fn (array $s): ?int => $showClassPrices
        ? \App\Support\FixedTicketPrice::classPrice(filled($s['seat_class_id'] ?? null) ? (int) $s['seat_class_id'] : null, $pricePeriod)
        : null;
    $money = fn (int $amount): string => '$' . number_format($amount, 0, ',', '.');
    $classLegend = $hasSeatClasses
        ? $allLayoutSeats
            ->unique($seatClassKey)
            ->sortBy(fn (array $s): string => ($s['seat_class_id'] ?? null) ? '1' . ($s['seat_class_name'] ?? '') : '0')
            ->map(fn (array $s): array => [
                'name' => $s['seat_class_name'] ?? \App\Models\SeatClass::BASE_NAME,
                'color' => $s['seat_class_color'] ?? null,
                'price' => $classPriceOf($s),
            ])
            ->values()
        : collect();
    // Sin asientos libres de la clase del boleto: aviso arriba del plano.
    $noSeatsOfRestrictedClass = $classRestriction !== null && $trip
        && ! $allLayoutSeats->contains(fn (array $s): bool => $seatClassKey($s) === $classRestriction
            && ! ($s['is_occupied'] ?? false)
            && ! ($enableReservation
                && \App\Models\SeatReservation::isSeatReserved($tripId, $s['id'])
                && ! \App\Models\SeatReservation::isSeatReservedBySession($tripId, $s['id'], $sessionId)));
@endphp


<div x-data="{
    // Opcional: $seatSelectorStatePath apunta al estado real del form (p.
    // ej. mountedActions.0.data.seat_ids en modales de acción, donde no existe
    // la propiedad data). Sin valor, se usa data.<fieldId> como antes.
    selected: @entangle($seatSelectorStatePath ?? 'data.' . $fieldId),
    required: {{ (int) $passengers_count }},
    tripId: {{ $tripId ?? 'null' }},
    enableReservation: {{ $enableReservation ? 'true' : 'false' }},
    reservationTimeout: {{ $reservationTimeout }},
    activityHandler: null,
    windowHandlers: null,
    reservationExpiresAt: null,
    countdownInterval: null,
    currentTime: new Date(),
    timerText: null, // Propiedad reactiva directa para el timer
    timerKey: 0, // Key para forzar actualización del DOM
    csrfToken: document.querySelector('meta[name=\'csrf-token\']')?.getAttribute('content'),
    componentKey: '{{ time() }}_{{ $fieldId }}_{{ rand() }}',
    seats: {{ $layoutData['seats'] ?? null ? json_encode($layoutData['seats']) : '{}' }},

    init() {

        // Limpiar cualquier intervalo anterior antes de iniciar
        this.stopCountdown();

        if (!Array.isArray(this.selected)) {
            this.selected = [];
        }

        // Si hay asientos seleccionados, iniciar timer global
        if (this.selected.length > 0) {
            this.startGlobalTimer();
        }

        // Sincronizar estado actual de reservas con el backend (solo para limpiar expiradas)
        if (this.enableReservation && this.tripId) {
            this.syncReservationStatus();
        }

        // Listeners de window y document de ESTE componente. Se quitan en
        // destroy(): si quedaran vivos tras un re-render, un selector ya
        // destruido liberaría su viaje viejo (que puede ser de otra venta).
        let isPageUnloading = false;

        this.windowHandlers = {
            // Marca la salida; Filament pide confirmación con unsavedChangesAlerts()
            beforeunload: () => {
                isPageUnloading = true;
            },
            // Liberar solo cuando la página realmente se descarga.
            // 'pagehide' y no 'unload': Chrome ya no ejecuta los listeners de unload.
            pagehide: () => {
                if (isPageUnloading) {
                    this.releaseReservations();
                }
            },
            // Expiración global: limpia la selección y libera solo el viaje de este selector
            seatReservationExpired: () => {
                this.selected = [];
                this.reservationExpiresAt = null;
                this.timerText = null;
                this.releaseReservations();
            },
            // Refresco de asientos por conflictos
            'refresh-seats': () => {
                this.$nextTick(() => {
                    this.syncReservationStatus();
                });
            },
        };

        Object.entries(this.windowHandlers).forEach(([eventName, handler]) => {
            window.addEventListener(eventName, handler);
        });

        // Renovar las reservas mientras el vendedor trabaja en la página
        this.activityHandler = () => this.renewOnActivity();
        ['input', 'change', 'click', 'keydown'].forEach((eventName) => {
            document.addEventListener(eventName, this.activityHandler, true);
        });
    },

    destroy() {

        // Limpiar todos los intervalos al destruir el componente
        this.stopCountdown();

        if (this.activityHandler) {
            ['input', 'change', 'click', 'keydown'].forEach((eventName) => {
                document.removeEventListener(eventName, this.activityHandler, true);
            });
            this.activityHandler = null;
        }

        if (this.windowHandlers) {
            Object.entries(this.windowHandlers).forEach(([eventName, handler]) => {
                window.removeEventListener(eventName, handler);
            });
            this.windowHandlers = null;
        }

        // Si no hay asientos seleccionados, detener timer global
        if (!this.selected || this.selected.length === 0) {
            this.stopGlobalTimer();
        }
    },

    // Timer global compartido entre todos los selectores
    startGlobalTimer() {
        // Detener timer global anterior si existe
        this.stopGlobalTimer();

        // Establecer tiempo de expiración global
        window.seatReservationGlobalExpiresAt = new Date(Date.now() + 5 * 60 * 1000);

        // Iniciar contador global
        window.seatReservationGlobalInterval = setInterval(() => {
            const now = new Date();
            const timeRemaining = window.seatReservationGlobalExpiresAt - now;

            if (timeRemaining <= 0) {
                this.handleGlobalReservationExpired();
                return;
            }

            const minutes = Math.floor(timeRemaining / 60000);
            const seconds = Math.floor((timeRemaining % 60000) / 1000);
            this.timerText = `${minutes}:${seconds.toString().padStart(2, '0')}`;
            this.timerKey++;
        }, 1000);
    },

    stopGlobalTimer() {
        if (window.seatReservationGlobalInterval) {
            clearInterval(window.seatReservationGlobalInterval);
            window.seatReservationGlobalInterval = null;
        }
    },

    handleGlobalReservationExpired() {

        // Detener timer global
        this.stopGlobalTimer();

        // Limpiar el tiempo de expiración
        this.reservationExpiresAt = null;
        this.timerText = null;

        // Esperar 10 segundos antes de limpiar
        setTimeout(async () => {
            // Notificar a todos los componentes que limpien sus asientos
            // y liberen las reservas de su viaje
            window.dispatchEvent(new CustomEvent('seatReservationExpired', {
                detail: { source: '{{ $fieldId }}' }
            }));

            // Llamar al método Livewire para mostrar notificación de Filament
            this.$wire.call('notifyReservationExpired').then(() => {
                // Notificación enviada
            }).catch((error) => {
                console.error('❌ Error al enviar notificación de Filament:', error);

                // Fallback a notificación del navegador
                if ('Notification' in window && Notification.permission === 'granted') {
                    new Notification('Reserva expirada', {
                        body: 'Los asientos han sido liberados.',
                        icon: '/favicon.ico'
                    });
                }
            });
        }, 10000); // 10 segundos
    },

    startCountdown() {

        if (this.countdownInterval) {
            clearInterval(this.countdownInterval);
        }

        this.countdownInterval = setInterval(() => {
            // Actualizar tiempo actual para forzar reactividad
            this.currentTime = new Date();

            // Incrementar timerKey para forzar actualización del DOM
            this.timerKey++;

            // Calcular y actualizar timerText directamente
            if (!this.selected || this.selected.length === 0 || !this.reservationExpiresAt) {
                this.timerText = null;
            } else {
                const diff = this.reservationExpiresAt - this.currentTime;
                if (diff <= 0) {
                    this.timerText = null;
                    this.handleReservationExpired();
                    return;
                } else {
                    const minutes = Math.floor(diff / 60000);
                    const seconds = Math.floor((diff % 60000) / 1000);
                    this.timerText = `${minutes}:${seconds.toString().padStart(2, '0')}`;
                    this.timerKey++;
                }
            }
        }, 1000);
    },

    async handleReservationExpired() {

        // Detener el contador
        this.stopCountdown();

        // Limpiar el tiempo de expiración para mostrar 00:00 o que desaparezca
        this.reservationExpiresAt = null;

        // Esperar 10 segundos antes de limpiar
        setTimeout(async () => {
            // Deseleccionar todos los asientos
            this.selected = [];

            // Limpiar tiempo de expiración
            this.reservationExpiresAt = null;
            this.timerText = null;

            // Liberar reservas en el backend
            try {
                await this.releaseReservations();
            } catch (error) {
                console.error('Error al liberar reservas:', error);
            }

            // Llamar al método Livewire para mostrar notificación de Filament
            this.$wire.call('notifyReservationExpired').then(() => {
                // Notificación enviada
            }).catch((error) => {
                console.error('❌ Error al enviar notificación de Filament:', error);

                // Fallback a notificación del navegador
                if ('Notification' in window && Notification.permission === 'granted') {
                    new Notification('Reserva expirada', {
                        body: 'Los asientos han sido liberados.',
                        icon: '/favicon.ico'
                    });
                }
            });
        }, 10000); // 10 segundos
    },

    stopCountdown() {

        if (this.countdownInterval) {
            clearInterval(this.countdownInterval);
            this.countdownInterval = null;
        }
    },

    resetTimerTo5Minutes() {
        // Reiniciar timer global
        this.startGlobalTimer();
    },

    updateReservationTime(newTime) {
        // Actualizar tiempo de expiración global
        window.seatReservationGlobalExpiresAt = new Date(newTime);
        this.reservationExpiresAt = new Date(newTime);
    },

    async toggleSeat(seatId) {

        if (!Array.isArray(this.selected)) {
            this.selected = [];
        }

        // Buscar asiento en todos los pisos
        let seat = null;
        for (const floorKey in this.seats) {
            const floorSeats = this.seats[floorKey];
            seat = floorSeats.find(s => s.id === seatId);
            if (seat) break;
        }

        if (!seat) {
            return;
        }

        const isCurrentlySelected = this.selected.includes(seatId);
        const isReserved = seat.reserved;
        const isOccupied = seat.occupied;

        // Si el asiento está ocupado o reservado por otro, no permitir ninguna interacción
        if ((isOccupied || isReserved) && !isCurrentlySelected) {
            // No hacer nada - el botón ya está deshabilitado visualmente
            return;
        }

        if (isCurrentlySelected) {
            // Deseleccionar asiento
            this.selected = this.selected.filter(id => id !== seatId);

            // Si no quedan asientos seleccionados en ningún componente, detener timer global
            const totalSelected = this.getTotalSelectedSeats();
            if (totalSelected === 0) {
                this.stopGlobalTimer();
            }
        } else {
            // Verificar si ya se alcanzó el límite de asientos requeridos
            if (this.selected.length >= this.required) {
                // Mostrar notificación al usuario
                if ('Notification' in window && Notification.permission === 'granted') {
                    new Notification('Límite de asientos', {
                        body: `Solo puedes seleccionar ${this.required} asiento(s). Ya has seleccionado ${this.selected.length}.`,
                        icon: '/favicon.ico'
                    });
                }

                return;
            }

            // Seleccionar asiento
            this.selected.push(seatId);

            // Iniciar/reiniciar timer global
            this.startGlobalTimer();
        }

        // Actualizar reservación en el backend (aquí se hace la verificación final)
        await this.updateReservation();
    },

    // Método para obtener el total de asientos seleccionados en todos los componentes
    getTotalSelectedSeats() {
        // Obtener todos los componentes de selección de asientos
        const seatSelectors = document.querySelectorAll('[x-data*=\'seat_selector\']');
        let total = 0;

        seatSelectors.forEach(selector => {
            const alpineData = selector.__x;
            if (alpineData && alpineData.selected) {
                total += alpineData.selected.length;
            }
        });

        return total;
    },

    isSelected(seatId) {
        return Array.isArray(this.selected) && this.selected.includes(seatId);
    },

    async updateReservation() {
        if (!this.enableReservation || !this.tripId) {
            return;
        }
        try {
            const response = await fetch('/api/seat-reservations/reserve', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': this.csrfToken
                },
                body: JSON.stringify({
                    trip_id: this.tripId,
                    seat_ids: this.selected
                })
            });

            // Parsear respuesta independientemente del código de estado
            const result = await response.json();

            if (response.ok && result.success) {
                if (result.expires_at) {
                    this.updateReservationTime(result.expires_at);
                }
            } else {
                // Error 409 o cualquier otro error: delegar a Filament
                // console.log('Error de reservación detectado, delegando a Filament:', result);

                // Llamar a método de Livewire/Filament para manejar el error
                this.$wire.call('handleSeatReservationConflict', {
                    message: result.message || 'Conflicto de reservación',
                    occupied_seats: result.occupied_seats || [],
                    reserved_by_others: result.reserved_by_others || [],
                    invalid_seats: result.invalid_seats || []
                }).then(() => {
                    // Filament se encargará de mostrar notificación y recargar el layout
                    // console.log('Filament manejó el conflicto de reservación');
                }).catch((error) => {
                    console.error('Error al llamar a Filament para manejar conflicto:', error);

                    // Fallback: mostrar notificación local
                    this.$wire.dispatch('notify', {
                        type: 'warning',
                        body: result.message || 'No se pudieron reservar los asientos seleccionados'
                    });
                });
            }
        } catch (error) {
            // Silenciar específicamente errores 409 que son manejados
            if (error.message && error.message.includes('409')) {
                console.log('Conflicto de reservación manejado correctamente');
                return;
            }

            console.error('Error al actualizar reservación:', error);

            // Mostrar notificación de error genérica
            this.$wire.dispatch('notify', {
                type: 'danger',
                body: 'Error de conexión al intentar reservar los asientos'
            });
        }
    },

    // Nuevo método para actualizar el estado de los asientos en el objeto seats
    updateSeatsStatus(seatIds, status, occupiedSeats = [], reservedSeats = []) {
        seatIds.forEach(seatId => {
            // Buscar el asiento en todos los pisos y actualizar su estado
            for (const floorKey in this.seats) {
                const floorSeats = this.seats[floorKey];
                const seat = floorSeats.find(s => s.id === seatId);
                if (seat) {
                    if (status === 'unavailable') {
                        // Determinar si está ocupado o reservado según las listas del backend
                        if (occupiedSeats.includes(seatId)) {
                            seat.occupied = true;
                            seat.reserved = false;
                        } else if (reservedSeats.includes(seatId)) {
                            seat.occupied = false;
                            seat.reserved = true;
                        } else {
                            // Por defecto, marcar como ocupado
                            seat.occupied = true;
                            seat.reserved = false;
                        }
                    }
                    break;
                }
            }
        });
    },

    async releaseReservations() {
        if (!this.enableReservation || !this.tripId) return;

        try {
            // keepalive: el pedido sobrevive al cierre de la página
            await fetch('/api/seat-reservations/release', {
                method: 'POST',
                keepalive: true,
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': this.csrfToken
                },
                body: JSON.stringify({
                    trip_ids: [this.tripId]
                })
            });
        } catch (error) {
            console.error('Error al liberar reservas:', error);
        }
    },

    // Renueva las reservas de este viaje ante actividad del vendedor, como
    // mucho una vez por minuto por viaje, y corrige la cuenta regresiva.
    async renewOnActivity() {
        if (!this.enableReservation || !this.tripId || !Array.isArray(this.selected) || this.selected.length === 0) {
            return;
        }

        window.seatReservationLastKeepAlive = window.seatReservationLastKeepAlive || {};
        const lastRenewal = window.seatReservationLastKeepAlive[this.tripId] || 0;
        if (Date.now() - lastRenewal < 60000) {
            return;
        }
        window.seatReservationLastKeepAlive[this.tripId] = Date.now();

        try {
            const response = await fetch('/api/seat-reservations/keep-alive', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': this.csrfToken
                },
                body: JSON.stringify({
                    trip_ids: [this.tripId]
                })
            });

            if (response.ok) {
                const result = await response.json();
                if (result.success && result.expires_at) {
                    this.updateReservationTime(result.expires_at);
                }
            }
        } catch (error) {
            console.error('Error al renovar reservas:', error);
        }
    },

    async syncReservationStatus() {
        try {
            const response = await fetch('/api/seat-reservations/status', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': this.csrfToken
                },
                body: JSON.stringify({
                    trip_id: this.tripId
                })
            });

            if (response.ok) {
                const data = await response.json();
                // NO actualizar el timer aquí - el timer se maneja localmente
                // Solo usamos esto para limpiar reservas expiradas en el backend
            } else {
                console.error('Error en syncReservationStatus:', response.status, response.statusText);
            }
        } catch (error) {
            console.error('Error al sincronizar estado de reservas:', error);
        }
    },

    get timeRemaining() {
        // Si no hay asientos seleccionados, no mostrar el timer
        if (!this.selected || this.selected.length === 0) {
            return null;
        }

        if (!this.reservationExpiresAt) {
            return null;
        }

        const diff = this.reservationExpiresAt - this.currentTime;

        if (diff <= 0) {
            return null;
        }

        const minutes = Math.floor(diff / 60000);
        const seconds = Math.floor((diff % 60000) / 1000);
        const result = `${minutes}:${seconds.toString().padStart(2, '0')}`;

        // Forzar actualización reactiva
        return result;
    },

    // Watcher para forzar actualización del DOM
    get timerDisplay() {
        return this.timeRemaining;
    }
}" class="seat-selector-container grid grid-cols-1 gap-4" :key="componentKey">
    @if (!$trip || !$layoutData)
        <div class="p-4 bg-gray-50 dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 w-full">
            <p class="text-sm text-gray-600 dark:text-gray-400">
                Primero debe buscar y seleccionar un viaje disponible.
            </p>
        </div>
    @else
        <div class="mb-0 p-4 bg-gray-50 dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 w-full">
            <div class="flex flex-wrap gap-4 w-full">
                <div class="flex items-center gap-2">
                    <div class="w-6 h-6 bg-gray-300 dark:bg-gray-600 rounded border border-gray-400"></div>
                    <span class="text-sm text-gray-700 dark:text-gray-300">Disponible</span>
                </div>
                <div class="flex items-center gap-2">
                    <div class="w-6 h-6 bg-primary-800 rounded border border-primary-900"></div>
                    <span class="text-sm text-gray-700 dark:text-gray-300">Seleccionado</span>
                </div>
                <div class="flex items-center gap-2">
                    <div class="w-6 h-6 bg-red-500 rounded border border-red-600"></div>
                    <span class="text-sm text-gray-700 dark:text-gray-300">Ocupado</span>
                </div>
                @if ($enableReservation)
                    <div class="flex items-center gap-2">
                        <div class="w-6 h-6 bg-orange-500 rounded border border-orange-600"></div>
                        <span class="text-sm text-gray-700 dark:text-gray-300">Reservado</span>
                    </div>
                @endif
            </div>
            @if ($classLegend->isNotEmpty())
                <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-gray-700 dark:text-gray-300">
                    @foreach ($classLegend as $legendItem)
                        <span class="inline-flex items-center gap-1.5">
                            <span class="inline-block h-1.5 w-4 rounded {{ $legendItem['color'] ? '' : 'bg-gray-400 dark:bg-gray-500' }}"
                                @if ($legendItem['color']) style="background-color: {{ $legendItem['color'] }}" @endif></span>
                            {{ $legendItem['name'] }}{{ $legendItem['price'] !== null ? ' ' . $money($legendItem['price']) : '' }}
                        </span>
                        @if (! $loop->last)
                            <span class="text-gray-400" aria-hidden="true">·</span>
                        @endif
                    @endforeach
                </div>
            @endif
            @if ($noSeatsOfRestrictedClass)
                <div class="mt-3 rounded-lg border border-amber-300 bg-amber-50 p-2.5 text-sm text-amber-800 dark:border-amber-700 dark:bg-amber-900/20 dark:text-amber-200">
                    No quedan asientos de {{ $classRestrictionName }} en este viaje.{{ $classRestrictionHint ? ' ' . $classRestrictionHint : '' }}
                </div>
            @endif
            @if ($requiredSeats > 0)
                <div class="mt-3 text-sm text-gray-600 dark:text-gray-400">
                    <span x-text="`Asientos seleccionados: ${(selected ?? []).length} de ${required}`"></span>
                </div>
            @endif
        </div>

        <h3 class="text-xl font-semibold text-primary-600 dark:text-primary-400 flex justify-between">
            <p>Seleccionar asientos</p>

            <p class="font-bold text-xl uppercase">
                {{ strpos($fieldId, 'return') !== false ? 'Vuelta ↓' : 'Ida ↑' }}
        </h3>
        </p>
        <!-- Contenedor de pisos con flexbox para cambiar orden -->
        <div class="flex flex-col-reverse md:flex-row-reverse md:justify-center items-end *:w-full gap-4">
            @foreach ($floors as $floorKey => $seats)
                @php
                    $floorNumber = str_replace('floor_', '', $floorKey);
                    $floorName =
                        $floorNumber == '1'
                            ? 'Planta baja'
                            : ($floorNumber == '2'
                                ? 'Planta alta'
                                : "Piso {$floorNumber}");
                @endphp

                <div class="mb-2 -mt-6">
                    <h3 class="text-lg font-semibold text-gray-800 dark:text-gray-200 mb-4">
                        {{ $floorName }} {{-- ({{ count($seats) }} asientos) --}}
                    </h3>

                    @php
                        // Obtener áreas especiales para este piso
                        $areas = $layoutData['areas'][$floorKey] ?? [];

                        // Organizar asientos por fila y columna
                        $seatsByRow = [];
                        $minRow = PHP_INT_MAX;
                        $maxRow = 0;
                        $maxColumn = 0;

                        foreach ($seats as $seat) {
                            $row = (int) ($seat['row'] ?? 0);
                            $column = (int) ($seat['column'] ?? 0);
                            if ($row > 0) {
                                $minRow = min($minRow, $row);
                                $maxRow = max($maxRow, $row);
                            }
                            $maxColumn = max($maxColumn, $column);

                            if (!isset($seatsByRow[$row])) {
                                $seatsByRow[$row] = [];
                            }
                            $seatsByRow[$row][$column] = $seat;
                        }

                        // Incluir filas de áreas en el cálculo de maxRow y minRow
                        foreach ($areas as $area) {
                            $areaRowStart = (int) ($area['row_start'] ?? 0);
                            $areaRowEnd = (int) ($area['row_end'] ?? $areaRowStart);
                            if ($areaRowStart > 0) {
                                $minRow = min($minRow, $areaRowStart);
                                $maxRow = max($maxRow, $areaRowEnd);
                            }
                            $areaColStart = (int) ($area['column_start'] ?? 0);
                            $areaColEnd = (int) ($area['column_end'] ?? $areaColStart);
                            $maxColumn = max($maxColumn, $areaColEnd);
                        }

                        // Normalizar: si las filas empiezan en 1 (o más), ajustar para que empiecen en 0 para el grid
                        $rowOffset = 0;
                        if ($minRow !== PHP_INT_MAX && $minRow > 0) {
                            $rowOffset = $minRow;
                            $adjustedSeatsByRow = [];
                            foreach ($seatsByRow as $row => $rowSeats) {
                                $adjustedRow = $row - $rowOffset;
                                $adjustedSeatsByRow[$adjustedRow] = $rowSeats;
                            }
                            $seatsByRow = $adjustedSeatsByRow;
                            $maxRow = $maxRow - $rowOffset;
                        } else {
                            $minRow = 0;
                        }

                        // Si no hay configuración de filas/columnas, usar layout simple por número
                        if ($maxRow === 0 && $maxColumn === 0 && count($seats) > 0) {
                            // Layout simple: mostrar asientos en filas de 4
                            $seatsPerRow = 4;
                            $currentRow = 0;
                            $currentCol = 0;
                            $rowOffset = 0; // Reset para layout simple

                            $seatsByRow = [];
                            foreach ($seats as $seat) {
                                if (!isset($seatsByRow[$currentRow])) {
                                    $seatsByRow[$currentRow] = [];
                                }
                                $seatsByRow[$currentRow][$currentCol] = $seat;
                                $currentCol++;
                                if ($currentCol >= $seatsPerRow) {
                                    $currentCol = 0;
                                    $currentRow++;
                                }
                            }
                            $maxRow = $currentRow;
                            $maxColumn = $seatsPerRow - 1;
                        }
                    @endphp

                    @php
                        // Asegurar que rowOffset esté definido para el loop
                        $rowOffset = $rowOffset ?? 0;
                    @endphp

                    <div
                        class="flex justify-center items-center bg-white dark:bg-gray-900 p-4 rounded-lg border border-gray-200 dark:border-gray-700 overflow-x-auto">
                        <div class="seat-grid inline-grid"
                            style="--grid-columns: {{ max($maxColumn + 1, 4) }}; grid-template-columns: repeat({{ max($maxColumn + 1, 4) }}, 45px); gap: 4px; width: fit-content;">
                            @for ($row = 0; $row <= $maxRow; $row++)
                                @php
                                    $rowSeats = $seatsByRow[$row] ?? [];
                                @endphp

                                @for ($col = 0; $col <= $maxColumn; $col++)
                                    @php
                                        $seat = $rowSeats[$col] ?? null;
                                        $isArea = false;
                                        $areaInfo = null;

                                        // Verificar si esta posición es un área especial (ajustar row para comparación)
                                        $actualRow = $row + $rowOffset;
                                        foreach ($areas as $area) {
                                            $areaRowStart = (int) ($area['row_start'] ?? 0);
                                            $areaRowEnd = (int) ($area['row_end'] ?? $areaRowStart);
                                            $areaColStart = (int) ($area['column_start'] ?? 0);
                                            $areaColEnd = (int) ($area['column_end'] ?? $areaColStart);

                                            if (
                                                $areaRowStart <= $actualRow &&
                                                $areaRowEnd >= $actualRow &&
                                                $areaColStart <= $col &&
                                                $areaColEnd >= $col
                                            ) {
                                                $isArea = true;
                                                $areaInfo = $area;
                                                break;
                                            }
                                        }
                                    @endphp

                                    @if ($seat)
                                        @php
                                            $seatId = $seat['id'];
                                            $seatNumber = $seat['seat_number'];
                                            $isOccupied = $seat['is_occupied'] ?? false;

                                            // Verificar si el asiento está reservado (para pre-reservaciones)
                                            $isReserved = false;
                                            $isReservedByCurrentUser = false;
                                            if ($enableReservation && $tripId) {
                                                $isReserved = \App\Models\SeatReservation::isSeatReserved(
                                                    $tripId,
                                                    $seatId,
                                                );

                                                // Verificar si está reservado por el usuario actual
                                                if ($isReserved) {
                                                    $isReservedByCurrentUser = \App\Models\SeatReservation::where(
                                                        'trip_id',
                                                        $tripId,
                                                    )
                                                        ->where('seat_id', $seatId)
                                                        ->where('user_session_id', $sessionId)
                                                        ->where('expires_at', '>', now())
                                                        ->exists();
                                                }
                                            }
                                        @endphp

                                        @php
                                            $seatClassName = $seat['seat_class_name'] ?? \App\Models\SeatClass::BASE_NAME;
                                            $seatClassPrice = $classPriceOf($seat);
                                            $isOtherClass = $classRestriction !== null && $seatClassKey($seat) !== $classRestriction;
                                            $isWithoutPrice = $showClassPrices && filled($seat['seat_class_id'] ?? null) && $seatClassPrice === null;
                                            $isClassBlocked = $isOtherClass || $isWithoutPrice;

                                            $tooltipText = 'Asiento ' . $seatNumber;
                                            if ($isReservedByCurrentUser) {
                                                $tooltipText = 'Tu asiento reservado';
                                            } elseif ($isReserved) {
                                                $tooltipText = 'Asiento reservado por otro usuario';
                                            } elseif ($isOccupied) {
                                                $tooltipText = 'Asiento ocupado';
                                            } elseif ($isOtherClass) {
                                                $tooltipText = 'Otra clase';
                                            } elseif ($isWithoutPrice) {
                                                $tooltipText = 'Sin precio para ' . $seatClassName;
                                            } elseif ($hasSeatClasses) {
                                                $tooltipText .= ' · ' . $seatClassName . ($seatClassPrice !== null ? ' · ' . $money($seatClassPrice) : '');
                                            }
                                        @endphp

                                        <button type="button" @click="toggleSeat({{ $seatId }})"
                                            :disabled="!isSelected({{ $seatId }}) && (@js($isOccupied) || @js($isClassBlocked) || (
                                                @js($isReserved) && !@js($isReservedByCurrentUser)
                                            ) || (selected ?? []).length >= required)"
                                            :class="{
                                                'bg-gray-300 dark:bg-gray-600 border-gray-400 hover:bg-gray-400 dark:hover:bg-gray-500':
                                                    !isSelected({{ $seatId }}) && !@js($isOccupied),
                                            
                                                'bg-primary-800 border-primary-900 text-white hover:bg-primary-900': isSelected(
                                                    {{ $seatId }}),
                                            
                                                'bg-red-500 border-red-600 cursor-not-allowed': @js($isOccupied),
                                            
                                                'bg-orange-500 border-orange-600 dark:bg-orange-600 dark:border-orange-600 cursor-not-allowed hover:bg-orange-600 dark:hover:bg-orange-400': @js($isReserved) &&
                                                    !@js($isReservedByCurrentUser),

                                                'opacity-40 cursor-not-allowed': !isSelected({{ $seatId }}) && @js($isClassBlocked) && !@js($isOccupied)
                                            }"
                                            class="seat-button rounded border-2 flex items-center justify-center text-xs font-semibold text-gray-800 dark:text-gray-200 transition-colors duration-200 disabled disabled:cursor-not-allowed"
                                            title="{{ $tooltipText }}"
                                            @if (filled($seat['seat_class_color'] ?? null)) style="box-shadow: inset 0 -5px 0 {{ $seat['seat_class_color'] }}" @endif>
                                            <span>{{ $seatNumber }}</span>
                                        </button>
                                    @elseif($isArea && $areaInfo)
                                        @php
                                            // Renderizar el área en cada celda que ocupa
                                            // Solo mostrar el label en la primera celda (esquina superior izquierda)
                                            $isFirstCellOfArea =
                                                $actualRow == (int) ($areaInfo['row_start'] ?? 0) &&
                                                $col == (int) ($areaInfo['column_start'] ?? 0);
                                            $areaType = $areaInfo['area_type'] ?? '';
                                            $isPasillo = $areaType === 'pasillo';
                                        @endphp
                                        @if ($isPasillo)
                                            {{-- Pasillo blanco --}}
                                            <div
                                                class="area-cell flex items-center justify-center p-1 bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded">
                                            </div>
                                        @else
                                            {{-- Otras áreas especiales (BAÑO, CAFETERA, etc.) --}}
                                            <div
                                                class="area-cell flex items-center justify-center p-1 bg-amber-100 dark:bg-amber-900/30 border border-amber-300 dark:border-amber-700 rounded text-xs font-semibold text-amber-800 dark:text-amber-200 text-center">
                                                @if ($isFirstCellOfArea)
                                                    {{ $areaInfo['label'] }}
                                                @endif
                                            </div>
                                        @endif
                                    @else
                                        <div class="empty-cell"></div>
                                    @endif
                                @endfor
                            @endfor
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div x-show="(selected ?? []).length < required"
            class="w-full mt-0 p-3 bg-yellow-50 dark:bg-yellow-900/20 border border-yellow-200 dark:border-yellow-800 rounded-lg">
            <p class="text-sm text-yellow-800 dark:text-yellow-200">
                Debe seleccionar <span x-text="required - (selected ?? []).length"></span> asiento(s) más.
            </p>
        </div>
    @endif
</div>


<style>
    .seat-selector-container {
        width: 100%;
    }

    .seat-selector-container [x-cloak] {
        display: none !important;
    }

    .seat-grid {
        width: fit-content;
        display: inline-grid;
    }

    .seat-button {
        width: 45px;
        height: 32px;
        min-width: 45px;
        max-width: 45px;
        font-size: 0.7rem;
        padding: 0.125rem;
        line-height: 1;
    }

    .empty-cell {
        width: 45px;
        height: 32px;
        min-width: 45px;
    }

    .area-cell {
        width: 45px;
        min-height: 32px;
        font-size: 0.65rem;
        padding: 0.25rem 0.125rem;
        line-height: 1.2;
    }

    @media (max-width: 768px) {
        .seat-grid {
            grid-template-columns: repeat(var(--grid-columns, 4), 40px) !important;
            width: max-content;
            margin-left: auto;
            margin-right: auto;
        }

        .seat-button {
            width: 40px;
            height: 28px;
            min-width: 40px;
            max-width: 40px;
            font-size: 0.65rem;
        }

        .empty-cell {
            width: 40px;
            height: 28px;
            min-width: 40px;
        }

        .area-cell {
            width: 40px;
            min-height: 28px;
            font-size: 0.6rem;
            padding: 0.2rem 0.1rem;
        }
    }
</style>
