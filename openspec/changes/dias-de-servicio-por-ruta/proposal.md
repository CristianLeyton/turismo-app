# Propuesta

## Por qué

Don Esteban necesita un colectivo de refuerzo que solo sale algunas fechas (ida el 21 y el 28 de diciembre, vuelta el 23 y el 30), pero los días de la semana con servicio son generales: las rutas del refuerzo toman martes a sábado y habría que bloquear todas las demás fechas una por una. Además, sus rutas normales salen siempre los mismos días (ida martes y viernes, vuelta miércoles y sábado), así que hoy cargan una excepción "sin servicio" por casi cada fecha del mes y la lista se vuelve difícil de seguir. Es urgente: el refuerzo sale el 21/12 y sus rutas quedan desactivadas hasta que esto llegue a producción.

## Qué cambia

- Los días de la semana con servicio pasan a ser **de cada ruta**. En Parámetros > Calendario, la sección de días generales se reemplaza por una **lista fija con todas las rutas** (las inactivas, marcadas), cada una con sus días.
- Una ruta puede quedar **sin ningún día**: solo tiene servicio en las fechas habilitadas con una excepción "con servicio" que la incluya (el caso del refuerzo).
- Los días generales que estaban guardados pasan a ser los **días por defecto**, que ya no se editan: con ellos aparece cada ruta que nunca se configuró, y con ellos arranca una ruta nueva. Al actualizar, la pantalla muestra cada ruta con los mismos días que tenía, así que nada cambia hasta que alguien guarde algo distinto.
- Desaparece la regla "Elegí al menos un día con servicio".
- Las excepciones siguen mandando sobre los días de la ruta. Se ven **ordenadas por fecha**, cada una con un resumen en una línea (día, fecha, tipo y rutas), por ejemplo "Lun 21/12/2026 · Con servicio · El Charco - F. Varela (Refuerzo)", y se pueden plegar.
- Los calendarios, los selectores de horario y los controles del servidor (venta, reprogramación, panel de clientes y crear viaje) no cambian: ya evalúan por ruta desde `bloqueo-por-ruta`.
- Al terminar, la pestaña Calendario se revisa con `/impeccable` para que quede clara y fácil de usar.

Fuera de alcance: varias excepciones para la misma fecha, días por colectivo y una vista de calendario mensual.

## Capacidades

### Capacidades nuevas
- Ninguna.

### Capacidades modificadas
- `service-days`: la fecha con servicio depende de los días de cada ruta; la configuración muestra la lista de rutas con sus días en lugar de los días generales, que pasan a ser los días por defecto; se agrega el resumen de cada excepción.

## Impacto

- `App\Models\Setting`: clave nueva `service_days.route_weekdays` (JSON), sin migración. `service_days.weekdays` queda como días por defecto.
- `App\Support\ServiceDays`: los días de la semana se resuelven por ruta.
- `App\Filament\Pages\TicketSettings`: pestaña Calendario con la lista de rutas en lugar de los días generales, resumen y pliegue de las excepciones, guardado y lectura de la clave nueva.
- Tests: `ServiceDaysTest`, `TicketSettingsTest` (incluidos los tests actuales de los días generales) y casos de venta, panel de clientes y crear viaje.
- Deploy: solo código y cachés. Va primero a `don-esteban` y después a `desarrollo`, con la rama `dias-de-servicio-por-ruta` creada desde `b71ab39`.
