# Propuesta

## Por qué

El Historial de boletos tarda minutos en cargar y muchas veces termina en error, porque el servidor corta la respuesta por tiempo. Hay dos causas que se suman:

- **La consulta no usa índices.** Para saber si un boleto tiene ediciones visibles (las propias y las del pasajero hechas desde su ida o su vuelta), se combinan las dos condiciones con un `OR`. Eso obliga a recorrer toda la tabla de ediciones por cada boleto. La misma subconsulta se repite en el filtro base, en el conteo de la paginación, en la columna de última edición y tres veces en el orden por "Última actividad".
- **La conversión de precio por boleto multiplicó las ediciones.** El reparto de precios (`SplitTicketPrices`) registró 15.760 ediciones de "Precio" con el motivo del reparto automático. La tabla pasó de unas 80 ediciones a unas 15.800, así que la consulta lenta se volvió inusable. Además, unos 16.000 boletos aparecen como "Editados" solo por esa conversión, y eso tapa las ediciones reales.

Con la copia local de producción (unos 39.000 boletos), contar los boletos del Historial y traer una página tardó más de 170 segundos sin terminar.

## Qué cambia

- La edición de precio que dejó la conversión de precio por boleto se muestra solo cuando el boleto tiene además alguna otra edición real, propia o compartida desde su ida o su vuelta. Si no la tiene, la conversión no existe para el historial:
  - no hace aparecer el boleto en el Historial ni lo marca como "Editado";
  - no se ve en el detalle del Historial ni en "Ver boleto", aunque el boleto aparezca por estar eliminado o reprogramado;
  - no la encuentran los filtros de ediciones ("Campo cambiado", "Editado por", "Fecha de edición").
- La conversión se reconoce solo por su motivo exacto (el texto del reparto automático), no por el usuario: el usuario 1 también hace ediciones reales.
- La fecha de la conversión no cuenta para "Última actividad", ni siquiera cuando la conversión se muestra.
- El Historial carga en un tiempo normal con el volumen actual de boletos y ediciones: la consulta busca las ediciones visibles usando índices y calcula "Última actividad" una sola vez por boleto.
- No se borra ni se modifica ninguna edición guardada. Las ediciones de la conversión siguen en la base tal como están.

## Capacidades

### Capacidades nuevas
- `ticket-audit-performance`: tiempo de carga del Historial de boletos (listado, conteo, orden y filtros) con decenas de miles de boletos y ediciones.

### Capacidades modificadas
- `ticket-edit-history`: se agrega cuándo se muestra la edición de la conversión de precio en el historial de un boleto, en la Auditoría (listado, estado "Editado" y filtros de ediciones) y en "Última actividad".

## Impacto

- `app/Models/TicketEdit.php`: `visibleFor()` y `visibleForOuterTicket()` (regla de visibilidad de la conversión y consulta con índices) y una constante con el motivo del reparto.
- `app/Models/Ticket.php`: scopes `withVisibleEdits()` y `withLastVisibleEditAt()`, `visibleEdits()` y el accessor `ultima_actividad`.
- `app/Console/Commands/SplitTicketPrices.php`: usa la constante del motivo desde `TicketEdit`. El comportamiento no cambia.
- `app/Filament/Resources/TicketAudit/TicketAuditResource.php` y `Classes/TicketAuditTable.php`: filtro base, carga anticipada, columna y orden de "Última actividad", y filtros de ediciones.
- "Ver boleto" (`TicketInfolist`) y el detalle del Historial (`ticket-audit-detail.blade.php`) muestran la regla nueva sin cambios propios, porque usan `visibleEdits()`.
- Puede hacer falta una migración con un índice compuesto si las mediciones lo piden (se define en el diseño).
- Tests: `tests/Feature` del historial de ediciones y de la Auditoría.
