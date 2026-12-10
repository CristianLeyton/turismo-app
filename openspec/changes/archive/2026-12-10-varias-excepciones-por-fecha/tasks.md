# Tareas

## 1. Evaluación con varias excepciones por fecha

- [x] 1.1 En `ServiceDays`, hacer que `exceptionsByDate()` devuelva una lista por fecha. Agregar `exceptionForRoute()`:
  - con ruta, devuelve la excepción que la incluye o la de todas las rutas;
  - sin ruta, solo la de todas las rutas;
  - si hay dos que la alcanzan, la última.

  Pasar la lista a `evaluate()`, `evaluateAny()` y `disabledDatesBetween()`. Agregar `exceptionsFor()` y ajustar `exceptionFor()` según el design (decisión 2). Actualizar los PHPDoc. Verificación: los tests existentes de `ServiceDaysTest` siguen pasando.
- [x] 1.2 Tests en `ServiceDaysTest`:
  - el mismo día, una ruta bloqueada y otra habilitada;
  - una ruta que no figura en ninguna excepción del día sigue sus días;
  - `disabledDatesBetween` de un tramo con una ruta bloqueada y otra habilitada deja la fecha habilitada;
  - `exceptionsFor()` devuelve todas las de la fecha;
  - con datos cargados a mano con superposición, gana la última.
- [x] 1.3 En `message()`, juntar las excepciones "sin servicio" que alcanzan a las rutas evaluadas: con una de todas las rutas, su motivo sin rutas; si no, las rutas bloqueadas y los motivos distintos unidos con " / ". Tests en `ServiceDaysTest` o en el test del aviso: las dos rutas del tramo bloqueadas en excepciones distintas, con motivos "Mantenimiento" y "Paro".

## 2. Validación en Parámetros > Calendario

- [x] 2.1 En `TicketSettings`, quitar `distinct()` y su mensaje de la fecha de `service_exceptions`. Agregar la regla de la fecha ("Una excepción para todas las rutas tiene que ser la única de su fecha. Elegí las rutas.") y la de `route_ids` ("{Ruta} ya está en otra excepción del dd/mm/aaaa." en singular, "{A} y {B} ya están…" en plural), las dos comparando contra las demás excepciones de la misma fecha (design, decisión 4).
- [x] 2.2 Reemplazar en `TicketSettingsTest` los dos tests de fecha repetida por:
  - dos excepciones del mismo día con rutas distintas y tipos distintos se guardan;
  - la misma ruta en dos excepciones del mismo día se rechaza con el mensaje de la ruta y no guarda;
  - "todas las rutas" con otra del mismo día se rechaza con el mensaje de la fecha y no guarda;
  - dos excepciones con la misma ruta en fechas distintas se guardan.
- [x] 2.3 Test en `TicketSettingsTest`: las próximas salidas de una ruta respetan las dos excepciones del mismo día (la bloqueada no sale, la habilitada sí).

## 3. Venta

- [x] 3.1 Test en `ServiceDaysSaleTest`: un vendedor sin el permiso ve habilitado el 22/12 en un tramo con la ida normal bloqueada y el refuerzo habilitado ese día, y el selector de horario ofrece solo el del refuerzo.

## 4. Cierre

- [x] 4.1 Correr `vendor/bin/pint --dirty --format agent` y los tests de `ServiceDaysTest`, `TicketSettingsTest` y `ServiceDaysSaleTest`. Correr también la suite completa con `--parallel`, que tiene que pasar salvo el test de reprogramación que depende de la fecha y ya falla en `don-esteban`.
- [x] 4.2 Probar en el navegador local, en Parámetros > Calendario: cargar dos excepciones del mismo día con rutas distintas y guardar; provocar los dos errores y verificar que los mensajes aparecen en la excepción correcta, también en el ancho del celular.

## Workflow follow-up

- Commit en `varias-excepciones-por-fecha`, merge a `don-esteban` (con `npm run build` y commit del build si cambian clases) y push. Deploy en Don Esteban: pull + `php artisan optimize:clear`.
- Merge a `desarrollo` y push.
- Archivar en `desarrollo` con `/opsx:archive varias-excepciones-por-fecha`.
