# Design

## Context

- `App\Support\ServiceDays` es la única fuente de verdad del calendario: días de la semana (`Setting::serviceWeekdays()`) y excepciones (`Setting::serviceExceptions()`, JSON en `settings`). No conoce rutas.
- Cada `Route` va en un solo sentido (`isValidSegment` exige que el origen esté antes que el destino), así que la ida y la vuelta ya son rutas distintas.
- En la venta, la fecha se elige **antes** que el horario, y la ruta sale del horario. El calendario solo conoce colectivo (línea), origen y destino.
- Usan el calendario: `TicketForm` (ida y vuelta), `TicketRescheduleForm` (ida y vuelta), `ClientTicketAssignForm` y `TripResource`. Validan en el servidor: `CreateTicket::assertServiceDay`, `TicketRescheduleService::assertServiceDay`, `ClientTicketAssignmentService` y la regla de `TripResource`.

## Goals / Non-Goals

**Goals:**
- Que la regla por ruta viva en `ServiceDays` y que los formularios solo le pasen el tramo o la ruta.
- Que las excepciones ya guardadas y el código que no pasa ruta sigan funcionando igual.

**Non-Goals:**
- Configuración semanal por ruta.
- Cambios en `Route` o en el ABM de rutas.

## Decisions

### 1. `route_ids` dentro de cada excepción, en el mismo JSON

Cada excepción pasa a ser `{date, has_service, reason, route_ids: list<int>}`. Un `route_ids` vacío o ausente equivale a "todas las rutas". `Setting::serviceExceptions()` normaliza la clave ausente a `[]`.

- **Alternativa descartada:** una tabla `route_service_exceptions`. Requiere migración y un ABM nuevo, y no aporta nada para una lista corta de fechas. El JSON permite deployar sin migrar.
- **Se mantiene una excepción por fecha.** Las rutas que no figuran en la excepción ya siguen la regla del día de la semana, así que cualquier combinación por ruta se arma con una sola excepción (bloquear algunas o habilitar algunas). Dos excepciones de la misma fecha solo servirían para "forzar" rutas al valor que ya tienen.

### 2. API de `ServiceDays` por ruta, con la regla del tramo encima

- `hasService($date, ?int $routeId = null)`: con ruta, la excepción aplica si su `route_ids` está vacío o contiene la ruta. Sin ruta (`null`), solo aplican las excepciones sin rutas, que es el comportamiento actual para quien no pasa ruta.
- `hasServiceForAnyRoute($date, list<int> $routeIds)`: verdadero si al menos una de las rutas tiene servicio. Con lista vacía cae en `hasService($date)`.
- `routeIdsForSegment(?originId, ?destinationId, ?list<int> busIds)`: rutas no eliminadas que recorren el tramo (`isValidSegment`), filtradas por colectivos si se pasan. Sin origen o destino devuelve todas las rutas, lo que da la regla "al menos una ruta tiene servicio". Se cargan las paradas con eager loading para no hacer una consulta por ruta.
- `disabledDatesBetween($from, $to, ?list<int> $routeIds)`: las fechas sin excepción siguen la regla del día de la semana, que no depende de la ruta. Solo las fechas con excepción se evalúan por ruta, así que el costo no crece con el rango.
- `disabledTravelDatesForCurrentUser(?list<int> $routeIds)`, `blockReason($date, bool $allowBypass, ?list<int> $routeIds)` y `warning($date, ?list<int> $routeIds)` reciben las rutas opcionales. Sin rutas se comportan como hoy.
- **Mensaje:** si la excepción que bloquea tiene rutas elegidas, se agrega "para <nombres de las rutas bloqueadas del conjunto evaluado>". Ejemplo: "El 24/12/2026 es un día sin servicio para Salta - Tartagal (Mantenimiento). Elegí otra fecha."
- **Alternativa descartada:** calcular el tramo dentro de cada formulario. Duplicaría la regla en cinco lugares.

### 3. Qué rutas evalúa cada lugar

| Lugar | Calendario | Horarios | Servidor |
|---|---|---|---|
| Venta, ida | tramo origen a destino, colectivos de la línea | ruta de cada horario | ruta del viaje de ida |
| Venta, vuelta | tramo destino a origen, colectivos de la línea | ruta de cada horario | ruta del viaje de vuelta |
| Reprogramación | tramo del boleto (invertido en la vuelta de "ambos"), línea del colectivo si el boleto lo tiene | ruta de cada horario, con la fecha elegida | ruta de `schedule_id` / `return_schedule_id` |
| Panel de clientes | tramo del boleto, sin permiso | ruta de cada horario | ruta del `schedule_id` (se carga el horario antes de validar el día) |
| Crear viaje | `route_id` elegido | no aplica | `route_id` del formulario |

El aviso para quien tiene el permiso evalúa la ruta del horario ya elegido si lo hay, y si no, el tramo.

### 4. Calendarios que cambian con el tramo

`disabledDates` se calcula en el servidor y el picker no nativo de Filament lo lee al montarse. Si cambian origen, destino, colectivo o ruta, el picker tiene que volver a montarse con las fechas nuevas. Filament ya lo hace: el `wire:key` del DatePicker incluye un hash de las fechas deshabilitadas, así que cuando cambian se vuelve a montar. Por eso no se agrega un `->key()` propio. Hay que verificar en el navegador que el calendario se actualiza sin perder la fecha elegida.

### 5. Filtro de horarios

Los selectores de horario de la venta repiten la consulta en `options`, `placeholder`, `helperText` y `autoSelectedScheduleId`. Se agrega un filtro común, "ruta con servicio en la fecha, salvo permiso", y se aplica en esos lugares con el mismo criterio que hoy aplica `SaleCutoff`. La reprogramación pasa la fecha a `scheduleOptions`, que hoy no la recibe. El panel de clientes ya la recibe.

### 6. Configuración

Se agrega `Select::make('route_ids')->multiple()` al repeater de excepciones, con placeholder "Todas las rutas" y opciones de las rutas no eliminadas por nombre (las inactivas, marcadas). Al guardar se pasan a enteros, se quitan los repetidos y los que ya no existen, y se ordenan. Los detalles de la UI siguen la skill `filament-ui`.

## Risks / Trade-offs

- [Rollback a una versión sin este cambio] → El código viejo ignora `route_ids`, así que una excepción "sin servicio" para una ruta bloquearía **todas** las rutas. Mitigación: antes de volver atrás, revisar las excepciones con rutas en Parámetros > Calendario.
- [El calendario no se actualiza al cambiar el tramo] → Filament vuelve a montar el picker cuando cambian las fechas deshabilitadas. Se cubre con una prueba en el navegador además de los tests.
- [Una ruta eliminada que figura en una excepción] → Se ignora al evaluar. Si era la única ruta de la excepción, la excepción no aplica a ninguna ruta y desaparece del formulario al guardar.
- [Conflictos al mergear a `desarrollo`] → `desarrollo` cambió `TicketForm`, `TicketSettings`, `CreateTicket`, `TicketRescheduleService` y `Setting`. Se resuelven una vez en `desarrollo` y después se corre la suite completa.

## Migration Plan

1. Implementar y testear en `bloqueo-por-ruta` (desde 4623326).
2. Mergear a `don-esteban`, `npm run build` si cambió algún estilo, commitear el build como se hace siempre en esa rama y deployar. No hay migraciones.
3. En producción, cargar la excepción con la ruta de ida en Parámetros > Calendario.
4. Más adelante, mergear `bloqueo-por-ruta` a `desarrollo`, resolver los conflictos y correr la suite.
