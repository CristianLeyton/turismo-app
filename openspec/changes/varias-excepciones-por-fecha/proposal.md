# Proposal

## Why

Hoy cada fecha admite una sola excepción, con un solo tipo ("con servicio" o "sin servicio"). Por eso no se puede, el mismo día, habilitar una ruta y bloquear otra.

Casos reales de Don Esteban que no se pueden cargar:
- Un martes no sale la ida normal, pero sí el refuerzo.
- Un feriado bloquea las rutas normales, pero sale el refuerzo.

Al configurar diciembre el límite chocó con el 23 y el 30, y se resolvió con un atajo: dar días propios a las rutas normales. La razón que justificaba el límite ("cualquier combinación por ruta se arma con una sola excepción") solo vale si ese día todas las rutas cambian en el mismo sentido.

## What Changes

- Una fecha puede tener varias excepciones, cada una con su tipo, sus rutas y su motivo.
- La validación cambia: ya no rechaza dos excepciones de la misma fecha. En su lugar:
  - una misma ruta MUST NOT figurar en más de una excepción de esa fecha;
  - una excepción sin rutas elegidas (todas las rutas) MUST ser la única de su fecha.
- Con esas reglas, a cada ruta la alcanza como máximo una excepción por fecha. El servicio de una ruta en una fecha se decide como hoy: manda la excepción que la alcanza o, si no hay, su día de la semana.
- El aviso "día sin servicio" de la venta nombra las rutas bloqueadas y el motivo de las excepciones "sin servicio" que alcanzan a las rutas evaluadas, aunque estén en excepciones distintas.
- No cambia el formato guardado: las excepciones ya guardadas siguen valiendo sin migración.

Fuera de alcance: agrupar las excepciones por fecha en la pantalla, una vista de calendario mensual y días por colectivo.

## Capabilities

### New Capabilities
<!-- Ninguna. -->

### Modified Capabilities
- `service-days`: la regla "cada fecha MUST tener como máximo una excepción" pasa a ser "una ruta, como máximo una excepción por fecha, y una excepción para todas las rutas es la única de su fecha". Cambia el escenario "Fecha repetida" y se agregan escenarios para habilitar y bloquear rutas distintas el mismo día.

## Impact

- `app/Support/ServiceDays.php`: las excepciones se indexan por fecha como lista. `evaluate`, `exceptionFor`, `disabledDatesBetween` y `message` buscan la excepción que alcanza a cada ruta.
- `app/Filament/Pages/TicketSettings.php`: en el repeater `service_exceptions` se reemplaza `distinct()` de la fecha por las dos reglas nuevas, con mensajes en español. Las próximas salidas (`routeExceptionsByDate`) ya filtran por ruta y siguen sirviendo.
- Tests: `ServiceDaysTest`, `TicketSettingsTest` (los dos tests de fecha repetida cambian) y los de venta que usan excepciones.
- Deploy: solo código, sin migración ni cambios de configuración. Va primero a `don-esteban` y después a `desarrollo`, desde la rama `varias-excepciones-por-fecha` creada en 3183faf (base común de las dos).
