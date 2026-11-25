# Diseño

## Contexto

El motivo del cambio está en proposal.md (sección "Por qué"). Estado actual relevante:

- `TicketEdit::visibleForOuterTicket()` arma una subconsulta correlacionada con `tickets`: `visible_edits.ticket_id = tickets.id OR (campo de pasajero AND mismo pasajero y venta)`. Por el `OR`, MySQL no usa `ticket_edits_ticket_id_created_at_index`: el EXPLAIN muestra `type: ALL` sobre `ticket_edits` (~15.500 filas) por cada boleto (~38.700).
- La subconsulta se usa en `TicketAuditResource::getEloquentQuery()` (filtro base y conteo), en `Ticket::scopeWithVisibleEdits()` (filtro "Editados", "Realizado por: Vendedores" y filtros de ediciones), en `Ticket::scopeWithLastVisibleEditAt()` (columna) y tres veces en el `orderByRaw` de "Última actividad".
- `TicketEdit::visibleFor($ticket)` arma en PHP la misma regla para "Ver boleto" (`TicketInfolist`) y el detalle del Historial (`ticket-audit-detail.blade.php`), a través de `Ticket::visibleEdits()`.
- La conversión se guardó con `field = 'price'`, `user_id = 1` y `reason = SplitTicketPrices::REASON`. El usuario 1 también tiene ediciones de precio reales (con otro motivo o sin motivo).
- Los tests corren en SQLite y producción en MySQL 8.4: todo SQL nuevo tiene que funcionar en los dos.

Medición previa en la copia local de producción, con la consulta reescrita como se propone abajo: el conteo tarda 0,33 s y la primera página ordenada 0,36 s (antes: más de 170 s sin terminar). Hoy entran 3.392 boletos, la mayoría eliminados.

## Objetivos / No objetivos

**Objetivos:**
- Que una sola definición de "conversión de precio" y de "edición visible" sirva para el listado, los filtros, la columna y el detalle.
- Que la búsqueda de ediciones visibles use índices en sus dos ramas (propia y compartida).

**No objetivos:**
- Borrar, mover o marcar las ediciones guardadas de la conversión.
- Cambiar el comando `SplitTicketPrices`: sigue registrando la conversión igual que hoy.
- Guardar "Última actividad" en una columna de `tickets`: con las consultas indexadas no hace falta.
- Cambiar el diseño visual del Historial o de "Ver boleto".

## Decisiones

### 1. Reconocer la conversión por campo y motivo exacto
Se mueve el texto a `TicketEdit::PRICE_SPLIT_REASON` y `SplitTicketPrices::REASON` pasa a apuntar ahí, para que no haya dos copias. Una edición es conversión si `field = 'price'` y `reason` es exactamente ese texto. Se agrega `TicketEdit::isPriceSplit(): bool` para el lado PHP.

- *Alternativa descartada:* reconocerla por `user_id = 1`. El usuario 1 también edita precios a mano (hay 2 casos en producción).
- *Alternativa descartada:* una columna nueva para marcarla. Pide una migración y rellenar 15.760 filas para algo que ya se distingue por el motivo. El usuario eligió el motivo exacto.
- *Detalle SQL:* `reason` puede ser NULL. La condición "no es conversión" se escribe `NOT (field = 'price' AND COALESCE(reason, '') = ?)`. Con `reason <> ?` a secas una fila con motivo NULL quedaría afuera. `<=>` no sirve porque no existe en SQLite.

### 2. Dos ramas indexadas en lugar de un OR
La subconsulta de ediciones visibles se separa en dos `EXISTS` (o dos `MAX`) unidos por fuera:

- **Rama propia:** `ticket_edits` con `ticket_id = tickets.id` y sin la conversión. Usa el índice `(ticket_id, created_at)`.
- **Rama compartida:** `tickets` como `edited_tickets` con el mismo `passenger_id` y `sale_id`, y `id <> tickets.id`, unido con sus `ticket_edits` de campos del pasajero. Usa los índices `tickets_passenger_id_foreign` y `(ticket_id, created_at)`. Esta rama nunca incluye la conversión, porque "Precio" no es un campo del pasajero.

Hay un cambio respecto de hoy: la rama compartida excluye el propio boleto (`id <> tickets.id`) porque esas ediciones ya las cubre la rama propia. El resultado es el mismo.

Con esto, "tiene ediciones reales visibles" = rama propia OR rama compartida. Y por la regla del cambio, "tiene ediciones visibles" es lo mismo que "tiene ediciones reales visibles": la conversión sola nunca hace visible a un boleto.

- *Alternativa descartada:* `UNION` dentro de una sola subconsulta. Es más difícil de componer con el constraint de los filtros y no mejora lo medido.
- *Alternativa descartada:* un índice compuesto `tickets(passenger_id, sale_id)`. Con 0,36 s medidos no hace falta y nos ahorramos una migración. Se reconsidera solo si la verificación final no cumple los 3 s.

### 3. Filtros de ediciones con la conversión visible
`Ticket::scopeWithVisibleEdits(?Closure $constraint)` mantiene su firma y el alias `visible_edits`, para que `TicketAuditTable::editSearchFilter()` no cambie. Por dentro, el boleto cumple si:

- existe una edición real propia que cumple el constraint, **o**
- existe una edición compartida que cumple el constraint, **o**
- existe una conversión propia que cumple el constraint **y** el boleto tiene ediciones reales visibles (las dos primeras ramas, sin constraint).

El constraint se aplica a cada rama sobre el mismo alias `visible_edits`, así sigue cumpliéndose que "todas las condiciones van sobre la misma edición".

### 4. "Última actividad" calculada una vez, sin la conversión
`scopeWithLastVisibleEditAt()` pasa a agregar `last_activity_at`: la mayor de `deleted_at`, la última reprogramación, la última edición real propia y la última compartida. Se calcula con `CASE WHEN` (portable entre MySQL y SQLite, igual que hoy) sobre subconsultas ya indexadas. El orden de la columna pasa a ser `orderBy('last_activity_at', $direction)` por alias, que MySQL y SQLite aceptan. La paginación de Laravel quita columnas y orden al contar, así que el conteo no carga ese cálculo.

`TicketAuditTable::ultimaActividad()` y `lastVisibleEditAt()` leen el valor precalculado cuando viene en la fila y, si no, lo calculan desde `visibleEdits()` sin la conversión. `TicketAuditDetailSchema::estado()` sigue preguntando por `lastVisibleEditAt()`, que ya excluye la conversión.

- *Alternativa descartada:* `GREATEST()`. No existe en SQLite, y los tests correrían por otro camino que producción.

### 5. Regla de visibilidad en PHP para el detalle
`TicketEdit::visibleFor($ticket)` sigue trayendo propias + compartidas y, si entre ellas no hay ninguna que no sea conversión, devuelve una colección vacía. Si hay alguna, devuelve todas, conversión incluida. Así "Ver boleto", el detalle del Historial y `TicketEditHistory` aplican la regla sin cambios propios.

### 6. Limpieza de la tabla
`TicketAuditTable::configure()` deja de cargar `edits.user` y de contar `edits`: el listado no los usa (el detalle carga sus ediciones con `visibleFor()`). Se mantienen `dateChanges.user` y `dateChanges.client`, que usan el estado y el detalle. `Ticket::getUltimaActividadAttribute()` y `TicketAuditTable::ultimaModificacion()` cuentan `edits` (con la conversión): se alinean con la regla nueva para no dejar dos definiciones de "última actividad".

## Riesgos / Compromisos

- [Que alguien edite el texto del motivo del reparto] → La constante es la única fuente y un test compara las filas del comando con `TicketEdit::PRICE_SPLIT_REASON`. Un texto distinto en la base haría visibles esas conversiones, pero no rompería nada.
- [Diferencias entre SQLite y MySQL en la consulta nueva] → Solo se usan `EXISTS`, `MAX`, `COALESCE`, `CASE` y orden por alias, que funcionan en los dos. La verificación de tiempos se hace sobre MySQL con la copia de producción.
- [El filtro base sigue recorriendo `tickets` entero por el OR de "eliminado o reprogramado o editado"] → Cada rama cuesta poco gracias a los índices (0,33 s medidos con 39.000 boletos). Si el volumen crece mucho, se puede pasar a `whereIn` sobre la unión de IDs sin cambiar las specs.
- [Tests que hoy esperan que la conversión cuente] → Se revisan `SplitTicketPricesCommandTest`, `TicketAuditResourceTest` y `TicketEditHistorySharedTest`, y se ajustan solo los casos que cambian por la regla nueva.

## Plan de despliegue

- Sin migraciones ni cambios de datos: es solo código. Despliegue normal más `php artisan optimize` según el procedimiento habitual.
- Rollback: volver al commit anterior. No queda ningún dato modificado.
