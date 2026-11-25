# Tareas

## 1. Reconocer la conversión de precio

- [x] 1.1 Agregar `TicketEdit::PRICE_SPLIT_REASON` con el texto actual del reparto y `TicketEdit::isPriceSplit(): bool` (campo `price` + motivo exacto). Hacer que `SplitTicketPrices::REASON` use esa constante. Verificar con `php artisan test --compact tests/Feature/SplitTicketPricesCommandTest.php`, sin cambios en sus resultados.
- [x] 1.2 Agregar a `SplitTicketPricesCommandTest` un caso que compruebe que las ediciones del comando cumplen `isPriceSplit()`, y que una edición de precio del usuario 1 con otro motivo, o sin motivo, no la cumple. Verificar que el test pasa.

## 2. Regla de visibilidad en el detalle

- [x] 2.1 Cambiar `TicketEdit::visibleFor()` para que devuelva una colección vacía cuando todas las ediciones visibles del boleto son conversiones, y todas (conversión incluida) cuando hay alguna otra. Verificar con tests nuevos en `TicketEditHistorySharedTest`: solo la conversión → "Ver boleto" sin historial; conversión + DNI → se ven las dos; conversión en la ida + nombre corregido desde la vuelta → la ida muestra las dos; boleto eliminado con solo la conversión → el detalle del Historial no la muestra.

## 3. Consulta indexada de ediciones visibles

- [x] 3.1 Reescribir `TicketEdit::visibleForOuterTicket()` en dos ramas, propia sin la conversión y compartida por pasajero y venta con `id <> tickets.id`, y `Ticket::scopeWithVisibleEdits()` con la tercera rama de conversión visible (design.md, decisiones 2 y 3), conservando el alias `visible_edits` y la firma del constraint. Verificar que pasan `php artisan test --compact tests/Feature/TicketEditHistorySharedTest.php` y `tests/Feature/TicketAuditResourceTest.php`.
- [x] 3.2 Agregar tests en `TicketAuditResourceTest`: un boleto con solo la conversión no aparece en el Historial ni en "Editados" ni en "Vendedores"; reprogramado + conversión aparece como "Reprogramado" sin "Editado"; un cambio de precio del Super Administrador con otro motivo aparece como "Editado"; "Campo cambiado: Precio" muestra el boleto con conversión + DNI y no el que tiene solo la conversión. Verificar que pasan.

## 4. Última actividad en una sola pasada

- [x] 4.1 Reemplazar `scopeWithLastVisibleEditAt()` por un cálculo de `last_activity_at` (eliminación, reprogramación, última edición real propia y compartida; con `CASE WHEN` portable) y ordenar la columna "Última actividad" por ese alias en lugar del `orderByRaw` actual. Ajustar `TicketAuditTable::ultimaActividad()`, `lastVisibleEditAt()`, `ultimaModificacion()` y `Ticket::getUltimaActividadAttribute()` para que no cuenten la conversión. Verificar con un test nuevo: corrección de DNI del 28/10 + conversión del 31/10 → "Última actividad" 28/10, y el orden desc/asc sigue funcionando con los tests existentes de `TicketEditHistorySharedTest`.
- [x] 4.2 Quitar de `TicketAuditTable::configure()` la carga de `edits.user` y el conteo de `edits` si nada del listado los usa. Verificar con `php artisan test --compact tests/Feature/TicketAuditResourceTest.php`.

## 5. Verificación de rendimiento e integración

- [x] 5.1 En la copia local de producción (MySQL), medir con tinker el conteo y la primera página del Historial ordenada por "Última actividad", sin filtros y con "Campo cambiado: Precio" en orden ascendente. Verificar que cada uno tarda menos de 3 s y anotar los tiempos en el resumen del cambio.
- [x] 5.2 Abrir el Historial en el navegador con la copia local: verificar que carga sin error, que los ~16.000 boletos con solo la conversión no aparecen y que "Ver boleto" de uno de ellos no muestra historial de ediciones.
- [x] 5.3 Correr `vendor/bin/pint --dirty --format agent` y los tests de Auditoría, historial y reparto (`--filter` sobre `TicketAudit|TicketEditHistory|SplitTicketPrices|TicketEdit`). Verificar que todo pasa y ofrecer correr la suite completa.

## Workflow follow-up

- Archivar el cambio con `/opsx:archive` cuando esté revisado y sincronizar las specs `ticket-edit-history` y `ticket-audit-performance`.
