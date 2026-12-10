# Design

## Context

- Las excepciones se guardan como una lista JSON en `service_days.exceptions` (`Setting::serviceExceptions()`), con elementos `{date, has_service, reason, route_ids}`. La lista ya admite fechas repetidas: el límite de una por fecha lo ponen `distinct()` en el `DatePicker` del repeater y `ServiceDays::exceptionsByDate()`, que indexa por fecha y se queda con la última.
- `ServiceDays::evaluate()` recibe una sola excepción y decide si alcanza a la ruta. Usan ese camino `hasService`, `hasServiceForAnyRoute`, `disabledDatesBetween` y, a través de ellos, todos los calendarios, la validación del servidor y el filtro de horarios (`TicketForm::withServiceOn`, que ya evalúa ruta por ruta).
- Las próximas salidas de la pestaña Calendario (`TicketSettings::routeExceptionsByDate`) ya filtran las excepciones por ruta antes de indexarlas por fecha.

## Goals / Non-Goals

**Goals:**
- Que a cada ruta la alcance como máximo una excepción por fecha, garantizado por la validación, para que la evaluación siga siendo "manda la excepción que la alcanza".
- No migrar datos ni cambiar el formato guardado.

**Non-Goals:**
- Prioridades entre excepciones superpuestas (por ejemplo, que una de ruta pise a una de todas las rutas). Se evita con la validación, no se resuelve en la evaluación.
- Cambiar el resumen de cada excepción o agruparlas por fecha en la pantalla.

## Decisions

### 1. Validación en vez de reglas de prioridad

Se prohíbe la superposición: una ruta en una sola excepción por fecha, y una excepción "todas las rutas" sola en su fecha.

Alternativa descartada: permitir superposiciones con una prioridad, como "la de ruta gana a la general" o "la última gana". Es más flexible, pero el administrador no ve en la pantalla cuál manda, y un "sin servicio para todas" con un "con servicio para el refuerzo" se puede cargar igual eligiendo las rutas normales en lugar de "todas". Con la prohibición, lo que se ve es lo que rige.

### 2. `ServiceDays`: excepciones por fecha como lista

- `exceptionsByDate()` pasa a devolver `array<string, list<exception>>`.
- Nuevo helper privado `exceptionForRoute(list $exceptions, ?int $routeId): ?array`:
  - con ruta, devuelve la excepción que la incluye o la de todas las rutas;
  - sin ruta, solo la de todas las rutas;
  - si por datos cargados a mano hubiera dos que la alcanzan, gana la última, igual que hoy.
- `evaluate()` recibe la lista de la fecha y usa ese helper. `evaluateAny` y `disabledDatesBetween` pasan la lista.
- `exceptionFor($date)` es pública y la usan tests. Se mantiene con la firma actual y devuelve la excepción para todas las rutas o, si no hay, la primera de la fecha. Se agrega `exceptionsFor($date): list` para quien necesite todas.

### 3. Aviso con varias excepciones

`message()` junta las excepciones "sin servicio" de la fecha que alcanzan a las rutas evaluadas:
- si hay una para todas las rutas, usa su motivo y no nombra rutas, como hoy;
- si no, nombra las rutas bloqueadas que están entre las evaluadas y une los motivos distintos con " / ". Por ejemplo: "El 24/12/2026 es un día sin servicio para Salta - Tartagal, Salta - Tartagal (noche) (Mantenimiento / Paro)."

### 4. Validación en la pestaña Calendario

- Se quita `distinct()` del `DatePicker` `date` y se mantienen `required`, `minDate` y `live`.
- **Regla en `date`** (closure rule): falla si la excepción, u otra de la misma fecha, no tiene rutas y hay más de una excepción esa fecha. Mensaje: "Una excepción para todas las rutas tiene que ser la única de su fecha. Elegí las rutas." Se marca en todas las excepciones de esa fecha, para que se vea en cuál está el choque.
- **Regla en `route_ids`** (closure rule): falla si alguna de sus rutas figura en otra excepción de la misma fecha. Mensaje: "{Ruta} ya está en otra excepción del dd/mm/aaaa." Si son varias, se nombran juntas: "{A} y {B} ya están en otra excepción del dd/mm/aaaa."
- Las dos reglas leen la lista completa con `$get('data.service_exceptions', isAbsolute: true)` y ubican el elemento propio por la clave del repeater, que sale del atributo validado (`data.service_exceptions.{key}.date`). Así comparan contra las demás, no contra sí mismas.
- Para que el aviso aparezca con la pantalla abierta y no recién al guardar, `route_ids` ya es `live()`. Las reglas corren al guardar, igual que el `distinct` actual.

### 5. Próximas salidas

`routeExceptionsByDate()` filtra por ruta antes de indexar. Con la validación, a cada ruta la alcanza como máximo una excepción por fecha, así que no cambia. Se agrega un test con dos excepciones del mismo día para fijarlo.

## Risks / Trade-offs

- [Datos inválidos cargados antes de la validación, o a mano en la base] → La evaluación es determinista (gana la última) y la pantalla los muestra con error al guardar, así que se corrigen al editar. Hoy no existen: la validación anterior impedía fechas repetidas.
- [El usuario espera que "todas las rutas" + una excepción de ruta funcione como "todas menos el refuerzo"] → El mensaje de error le indica que elija las rutas. Es un paso más, pero lo que queda cargado es explícito.
- [Más de una excepción por fecha alarga la lista] → Se acepta. Las excepciones siguen ordenadas por fecha, así que las del mismo día quedan juntas.

## Migration Plan

Solo código. Primero se deploya en `don-esteban` (pull + `optimize:clear`, sin migraciones ni `npm run build` si no cambian clases Tailwind) y después se mergea a `desarrollo`. Para volver atrás, se revierte el commit. Si ya se cargaron dos excepciones en una misma fecha, el código anterior se queda con la última de esa fecha, así que conviene borrarlas antes de revertir.
