# Diseño

## Contexto

- Desde `bloqueo-por-ruta`, `App\Support\ServiceDays` evalúa el servicio por ruta: `evaluate()` recibe la excepción de la fecha, los días generales (`Setting::serviceWeekdays()`) y una ruta. Si la excepción no aplica a la ruta, decide el día de la semana. Todos los puntos de uso (calendarios, selectores de horario, venta, reprogramación, panel de clientes y crear viaje) pasan por `hasService`, `hasServiceForAnyRoute`, `disabledDatesBetween`, `blockReason` y `warning`.
- Los días generales (`service_days.weekdays`) y las excepciones (`service_days.exceptions`) se guardan como JSON en `settings` y se editan en la pestaña Calendario de `TicketSettings`: un `CheckboxList` obligatorio y un `Repeater`. El guardado ordena las excepciones por fecha y, al terminar, `save()` vuelve a llenar el formulario con `getFormData()`.
- `routeIdsForSegment()` solo devuelve rutas activas, así que las rutas del refuerzo, hoy desactivadas en producción, no afectan los calendarios hasta reactivarlas.
- La rama sale de `b71ab39`, donde la spec principal todavía no tiene sincronizado `bloqueo-por-ruta` (se archivó en `desarrollo`). El delta se escribió contra la versión sincronizada, que es la que va a encontrar el archivo en `desarrollo`.

## Objetivos / No objetivos

**Objetivos:**
- Un solo nivel de días de la semana, el de cada ruta, con la opción de ningún día para el refuerzo.
- Que las rutas normales de Don Esteban se expresen con su patrón semanal y la lista de excepciones se achique.
- Que las excepciones se puedan recorrer de un vistazo.
- Desplegar sin migraciones, sin cambiar el servicio de ninguna ruta hasta que alguien guarde, y sin tocar los puntos de uso de `ServiceDays`.

**No objetivos:**
- Varias excepciones para la misma fecha.
- Días por colectivo.
- Una vista de calendario mensual.
- Cambiar los días de los viajes o boletos ya vendidos.

## Decisiones

### 1. Días por ruta en una clave nueva; los generales quedan como días por defecto

`service_days.route_weekdays` se guarda como JSON en `settings`, con la forma `[{route_id: int, weekdays: list<int>}]`.

- `Setting::ROUTE_WEEKDAYS` y `Setting::routeWeekdays(): array<int, list<int>>`, indexado por ruta, con los días normalizados (enteros 1 a 7, sin repetir, ordenados) y las entradas inválidas descartadas. Sin la clave, `[]`.
- `service_days.weekdays` no se borra ni se vuelve a escribir: pasa a ser la fuente de los **días por defecto** (`Setting::serviceWeekdays()`, que ya devuelve lunes a sábado si nunca se guardó). Así el deploy no convierte datos y una ruta nueva arranca con esos días, como pidió el usuario.
- Alternativas descartadas:
  - Una columna en `routes`: necesita migración y reparte el calendario en dos pantallas.
  - Copiar los días generales a cada ruta en una migración: no hace falta, porque la lista ya muestra los días por defecto en las rutas no configuradas.

### 2. Resolución de los días en `ServiceDays`

`evaluate()` pasa a recibir el mapa de días por ruta: una ruta configurada usa sus días (aunque estén vacíos); una ruta no configurada y la evaluación sin ruta usan los días por defecto. Los métodos que recorren fechas (`disabledDatesBetween`) leen el mapa una sola vez, como ya hacen con las excepciones.

- Helper privado `weekdaysFor(?int $routeId, array $defaultWeekdays, array $routeWeekdays): list<int>`.
- No cambia ninguna firma pública ni ningún punto de uso.
- `message()` no cambia: un día de la semana sin servicio en la ruta no tiene motivo, igual que hoy.

### 3. Lista fija de rutas en la pestaña Calendario

La sección "Días de servicio" reemplaza el `CheckboxList` de los días generales por un campo por ruta:

- Un `CheckboxList::make("route_weekdays.{$routeId}")` por cada ruta no eliminada, ordenadas por nombre, con la ruta como label ("(inactiva)" al final si corresponde), los siete días en una fila y sin `required()`. Las opciones salen de `exceptionRouteOptions()`, que ya lista esas rutas así.
- `getFormData()` llena cada ruta con sus días guardados o, si no tiene, con los días por defecto.
- `save()`, solo con el permiso de calendario, guarda los días de todas las rutas listadas (las eliminadas desaparecen porque no se listan) y no toca `service_days.weekdays`.
- `TAB_FIELDS['Calendario']` pasa de `service_weekdays` a `route_weekdays`. `fieldBelongsToTab()` ya busca los errores por prefijo (`data.route_weekdays.`), así que el badge de la pestaña funciona con los campos anidados.
- Se quitan la validación y el mensaje "Elegí al menos un día con servicio.".
- helperText de la sección: "Sin días elegidos, la ruta solo sale en las fechas habilitadas con una excepción."
- Sin rutas cargadas, la sección muestra "Todavía no hay rutas." en lugar de la lista.

### 4. Resumen y pliegue de las excepciones

- `->collapsible()`, `->collapsed(fn (Schema $item) => ...)` que pliega solo las que ya tienen fecha al cargar (las nuevas quedan abiertas para completarlas), e `->itemLabel()` con el formato "Lun 21/12/2026 · Con servicio · El Charco - F. Varela (Refuerzo)". Con varias rutas, los nombres van separados por coma; sin rutas, "Todas las rutas"; sin fecha todavía, "Nueva excepción".
- El día de la semana se abrevia en español con un mapa propio (Lun, Mar, Mié, Jue, Vie, Sáb, Dom) para no depender del locale del servidor.
- Fecha, tipo y rutas llevan `->live()` para que el resumen se actualice mientras se edita.
- El orden por fecha ya existe al cargar y después de guardar; los items nuevos se agregan al final hasta guardar.

### 5. Revisión con `/impeccable`

Con la funcionalidad completa y probada, se revisó la pestaña Calendario con `/impeccable` (22/40: en el celular el resumen se cortaba y la lista de días ocupaba unos 3.300 px). Se acordó con el usuario aplicar todos los ajustes:

- Los días de cada ruta pasan a `ToggleButtons` múltiples y agrupados (Lu, Ma, Mi, Ju, Vi, Sá, Do) de igual ancho, que entran en una fila en el celular. Reemplaza al `CheckboxList` del punto 3.
- En escritorio las rutas van de a dos por fila (`columns(['default' => 1, 'lg' => 2])`), así cada refuerzo queda al lado de su ruta por el orden alfabético.
- Debajo de cada ruta, un texto en vivo calculado con lo que está en pantalla (sin guardar) muestra sus próximas 4 salidas con las excepciones aplicadas ("Próximas salidas: Mar 15/12, Vie 18/12, Mar 22/12 y Mar 29/12."). Una ruta sin días dice en qué fechas sale por excepción ("Sale solo por excepción: 21/12 y 28/12.") o que no sale ("Sin días ni excepciones con servicio: no sale."). Reemplaza al helperText general del punto 3.
- El resumen de la excepción no se trunca (`truncateItemLabel(false)`), une las rutas con "y" al final y agrega el motivo si tiene.
- El tipo se llama "¿Hay servicio?" y no trae valor elegido, para que "Sin servicio" con todas las rutas no quede por descuido. Sin rutas elegidas, un aviso dice si se bloquean o se habilitan todas.
- Borrar una excepción pide confirmación.
- La pestaña queda en dos secciones, "Días con servicio de cada ruta" y "Excepciones por fecha", cada una con su descripción de una oración y su hint en el encabezado (un `Icon` con tooltip en `afterHeader`), en lugar de colgar el hint del permiso de la primera ruta.

### 6. Ramas y deploy

La rama `dias-de-servicio-por-ruta` sale de `b71ab39`, que ya está en `don-esteban` y en `desarrollo`. Se mergea primero a `don-esteban` (build compilado y commiteado si cambia) y después a `desarrollo`. El deploy es `git pull` más `optimize:clear` y `optimize`, sin migraciones.

## Riesgos / Concesiones

- **Plegado de items con `collapsed(fn)`:** Filament evalúa la condición al renderizar y Alpine la toma como estado inicial de cada item. Si al completar la fecha de un item nuevo el item se pliega solo, se cambia a plegar todo con `->collapsed()`. Se verifica en el navegador.
- **`->live()` en los campos:** cada cambio hace un pedido al servidor. Son pocos campos, así que se acepta.
- **Primer guardado:** al guardar la pestaña por primera vez, todas las rutas quedan configuradas con los días que muestran (los por defecto, si nadie los cambió). Desde ahí, cambiar los días por defecto ya no las afectaría, pero los días por defecto no se pueden editar desde la pantalla, así que no hay sorpresa.
- **Muchas rutas:** con decenas de rutas la lista se alarga. Es un punto para la revisión con `/impeccable`, por ejemplo agrupar por línea o plegar la sección.
- **Una excepción por fecha:** el 23 y el 30 de diciembre ya tienen una excepción "sin servicio" para la ida normal, y la vuelta del refuerzo necesita "con servicio" esos días. Se resuelve configurando los días de las rutas normales, que vuelven innecesaria esa excepción; por eso, en Don Esteban, configurarlos es parte del deploy y no es opcional. Si aparece un caso que no se pueda expresar así, se evalúa permitir varias excepciones por fecha en otro cambio.
- **Volver atrás:** el código anterior ignora la clave nueva y vuelve a los días generales para todas las rutas. Antes de revertir, hay que cargar de nuevo las excepciones que hagan falta.
