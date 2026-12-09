# Proposal

## Why

Hoy el calendario de días de servicio es uno solo para todo el sistema: una excepción "sin servicio" bloquea todas las rutas ese día. Don Esteban necesita bloquear un sentido (por ejemplo, la ida) sin bloquear el otro (la vuelta) el mismo día, y lo necesita rápido en producción.

## What Changes

- Cada excepción por fecha suma un campo **Rutas** (selección múltiple). Vacío significa "todas las rutas", que es el comportamiento actual. Con rutas elegidas, la excepción solo aplica a esas rutas; las demás siguen la regla de los días de la semana.
- Los días de la semana con servicio siguen siendo globales. Sigue habiendo como máximo una excepción por fecha.
- Las excepciones ya guardadas no cambian: se leen como "todas las rutas".
- Los calendarios que conocen el tramo (origen y destino) bloquean una fecha solo si **todas** las rutas que hacen ese tramo están sin servicio ese día. El calendario de crear viaje usa la ruta elegida.
- Los selectores de horario dejan de ofrecer los horarios de una ruta sin servicio en la fecha elegida, salvo para quien tenga el permiso "Vender en días sin servicio".
- Las validaciones del servidor (emisión de venta, reprogramación, asignación de fecha del panel de clientes, crear viaje) evalúan la fecha contra la ruta del viaje u horario elegido.
- El mensaje de bloqueo y el aviso de quien tiene el permiso nombran la ruta cuando la excepción es solo para algunas rutas.

Fuera de alcance: días de la semana distintos por ruta, bloqueo por horario puntual y cambios en listados, filtros, fechas de pago o fecha de venta.

## Capabilities

### New Capabilities

Ninguna.

### Modified Capabilities

- `service-days`: la regla de "fecha con servicio" pasa a evaluarse por ruta; las excepciones pueden limitarse a algunas rutas; los selectores de fecha y de horario y la validación del servidor usan la ruta del tramo.

## Impact

- `app/Support/ServiceDays.php`: la evaluación recibe la ruta (o las rutas del tramo).
- `app/Models/Setting.php`: `serviceExceptions()` lee y normaliza `route_ids`.
- `app/Filament/Pages/TicketSettings.php`: campo Rutas en el repeater de excepciones y guardado.
- Formularios con calendario: `TicketForm` (ida y vuelta), `TicketRescheduleForm`, `ClientTicketAssignForm`, `TripResource`.
- Validaciones: `CreateTicket::assertServiceDay`, `TicketRescheduleService::assertServiceDay`, `ClientTicketAssignmentService`.
- Tests: `ServiceDaysTest`, `ServiceDaysSaleTest`, `ServiceDaysTripFormTest`, `TicketSettingsTest` y la reprogramación y el panel de clientes.
- Sin migraciones ni dependencias nuevas. Se trabaja en la rama `bloqueo-por-ruta` (desde 4623326) para mergearla a `don-esteban` y después a `desarrollo`, donde se esperan conflictos en `TicketForm`, `TicketSettings`, `CreateTicket`, `TicketRescheduleService` y `Setting`.
