# Tasks

## 1. Regla por ruta en el núcleo

- [x] 1.1 `Setting::serviceExceptions()` lee `route_ids` (lista de enteros, `[]` si falta) y actualiza el PHPDoc de la forma. Verificar con un test en `ServiceDaysTest` que una excepción guardada sin `route_ids` se lee con `route_ids = []`.
- [x] 1.2 En `ServiceDays`: `hasService($date, ?int $routeId)` y `hasServiceForAnyRoute($date, array $routeIds)`, con la regla "sin rutas = todas" y "sin ruta evaluada = solo las excepciones globales". Verificar con tests en `ServiceDaysTest`: bloqueo de una ruta y no de la otra, habilitar una ruta un domingo, excepción global y que `hasService($date)` sin ruta dé lo mismo que hoy.
- [x] 1.3 En `ServiceDays`: `routeIdsForSegment(?origin, ?destination, ?busIds)`, con paradas cargadas por eager loading y todas las rutas cuando falta origen o destino. Verificar con tests: dos rutas opuestas, filtro por colectivo y tramo sin elegir.
- [x] 1.4 `disabledDatesBetween`, `disabledTravelDates` y `disabledTravelDatesForCurrentUser` aceptan `?array $routeIds` y solo las fechas con excepción se evalúan por ruta. Verificar con tests: el rango con un sentido bloqueado y dos rutas en el mismo tramo con solo una bloqueada.
- [x] 1.5 `blockReason` y `warning` aceptan rutas y el mensaje nombra las rutas bloqueadas cuando la excepción tiene rutas. Verificar con tests del texto: global sin ruta, una ruta y con motivo.
- [x] 1.6 Correr `php artisan test --compact tests/Feature/ServiceDaysTest.php` y verificar que pasan los tests nuevos y los existentes.

## 2. Configuración en Parámetros > Calendario

- [x] 2.1 Agregar `route_ids` (select múltiple, placeholder "Todas las rutas", rutas no eliminadas con las inactivas marcadas) al repeater de excepciones en `TicketSettings`, cargarlo en `getFormData` y guardarlo normalizado: enteros, sin repetidos, solo rutas existentes y ordenados. Seguir la skill `filament-ui`. Verificar con tests en `TicketSettingsTest`: se guarda una excepción con una ruta, se carga sin rutas una excepción vieja y se rechaza la fecha repetida aunque tenga rutas distintas.
- [x] 2.2 Correr `php artisan test --compact tests/Feature/TicketSettingsTest.php` y verificar que pasa.

## 3. Venta (TicketForm y CreateTicket)

- [x] 3.1 Los calendarios de ida y vuelta pasan a `ServiceDays` las rutas del tramo (ida: origen a destino; vuelta: destino a origen; colectivos de la línea). El picker se vuelve a montar solo: Filament incluye las fechas deshabilitadas en su `wire:key`. La regla de validación y el aviso usan esas rutas, o la ruta del horario elegido si ya hay uno. Verificar con tests en `ServiceDaysSaleTest`: la ida está bloqueada y la vuelta habilitada el mismo día, y el paso 1 no avanza con la ida bloqueada.
- [x] 3.2 Filtro común de horarios ("ruta con servicio en la fecha, salvo permiso"), aplicado en `options`, `placeholder` y `helperText` de `schedule_id` y `return_schedule_id`, y en `autoSelectedScheduleId`. Verificar con tests: dos rutas en el mismo tramo con una bloqueada (solo se ofrece la otra) y que con el permiso se ofrecen las dos.
- [x] 3.3 `CreateTicket::assertServiceDay` evalúa la ruta del viaje (`$trip->route_id`). Verificar con tests: la emisión con la ida en la ruta bloqueada se rechaza nombrando la ruta, y la vuelta en la ruta con servicio el mismo día se emite.
- [x] 3.4 Correr `php artisan test --compact tests/Feature/ServiceDaysSaleTest.php` y verificar que pasa.

## 4. Reprogramación

- [x] 4.1 `TicketRescheduleForm`: los calendarios de ida y vuelta usan el tramo del boleto (invertido en la vuelta de "ambos") y la línea del colectivo si el boleto la tiene, con el aviso por ruta. `scheduleOptions` recibe la fecha y filtra las rutas sin servicio salvo permiso. Verificar con un test en `RescheduleTicketPageTest`: no se ofrecen horarios de la ruta bloqueada.
- [x] 4.2 `TicketRescheduleService::assertServiceDay` evalúa la ruta del horario (`schedule_id` y `return_schedule_id`, y en el tramo de vuelta el `schedule_id` del propio boleto). Verificar con tests en `TicketRescheduleServiceTest`: se rechaza en la ruta bloqueada y se acepta en la otra ruta el mismo día.
- [x] 4.3 Correr `php artisan test --compact tests/Feature/TicketRescheduleServiceTest.php tests/Feature/RescheduleTicketPageTest.php` y verificar que pasan.

## 5. Panel de clientes

- [x] 5.1 `ClientTicketAssignForm`: el calendario usa las rutas del tramo del boleto (sin permiso) y `scheduleOptions` excluye las rutas sin servicio en la fecha. Verificar con un test en `ClientPanelTicketsTest`.
- [x] 5.2 `ClientTicketAssignmentService`: carga el horario antes de validar el día y evalúa su ruta, con `allowBypass: false`. Verificar con un test: un cliente que asigna un horario de la ruta bloqueada es rechazado.
- [x] 5.3 Correr `php artisan test --compact tests/Feature/ClientPanelTicketsTest.php` y verificar que pasa.

## 6. Crear viaje

- [x] 6.1 En `TripResource`, el calendario, el aviso y la regla de `trip_date` usan el `route_id` elegido. Verificar con un test en `ServiceDaysTripFormTest`: la ruta bloqueada rechaza la fecha y la ruta opuesta la acepta.
- [x] 6.2 Correr `php artisan test --compact tests/Feature/ServiceDaysTripFormTest.php` y verificar que pasa.

## 7. Integración

- [x] 7.1 Correr `vendor/bin/pint --dirty --format agent` y verificar que no quedan cambios de formato pendientes.
- [x] 7.2 Correr la suite completa con `php artisan test --compact --parallel` y verificar que pasa.
- [x] 7.3 Prueba en el navegador: cargar una excepción para la ruta de ida, vender ida y vuelta de ese tramo y verificar que el calendario de ida bloquea el día y el de vuelta no, y que cambiar origen o destino actualiza las fechas deshabilitadas.

## Workflow follow-up

- Mergear `bloqueo-por-ruta` a `don-esteban`, hacer `npm run build` si cambiaron estilos, commitear el build y deployar.
- Más adelante, mergear `bloqueo-por-ruta` a `desarrollo`, resolver conflictos (TicketForm, TicketSettings, CreateTicket, TicketRescheduleService, Setting) y correr la suite.
- Archivar el cambio con `/opsx:archive` cuando esté en producción.
