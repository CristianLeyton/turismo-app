## 1. Cálculo del pasaje y regla de reparto

- [x] 1.1 Agregar a `FixedTicketPrice` `forPassage()` (precio del pasaje) y `split()` (regla única: vuelta = mitad en pesos enteros hacia abajo, ida = resto), y adaptar `fromSnapshot()` para que devuelva el precio del pasaje. Verificar con tests en `FixedTicketPriceTest`: 156000 → 78000/78000, 15001 → 7501/7500, 100,01 → 50,01/50,00, pesos enteros nunca dejan centavos, solo ida sin reparto, y que la suma siempre da el pasaje.
- [x] 1.2 Reemplazar `outboundPricingAttributes()` por `pricingAttributes()` (modo y seguro para cualquier tramo). Verificar con `FixedTicketPriceTest` y `TicketPriceModeTest` adaptados.

## 2. Emisión de la venta con precio por boleto

- [x] 2.1 En `CreateTicket`, repartir el precio de cada pasajero con `split()` entre la ida y la vuelta (con fecha o pendiente) y aplicar `pricingAttributes()` y el método de pago a los dos boletos. Verificar con `TicketFixedPriceSaleTest`, `SellWithoutDateTest` y `TicketPriceModeTest` actualizados a los escenarios de las specs `ticket-fixed-price` y `ticket-sale` (ida y vuelta, tramos sin fecha, a mano y con precio fijo, total de la venta).
- [x] 2.2 Mostrar el desglose "Ida $X · Vuelta $Y" bajo el precio de cada pasajero en el paso Pasajeros (`TicketForm`) y en el resumen (`tickets/summary.blade.php`), solo en ida y vuelta. Verificar con un test de Livewire que ve el desglose en ida y vuelta y no en solo ida.
- [x] 2.3 Verificar que el rechazo por cambio de configuración sigue funcionando con el reparto (tests existentes de `TicketFixedPriceSaleTest` en verde).

## 3. Edición por pasaje

- [x] 3.1 Agregar `Ticket::passageTickets()` (boletos vigentes del mismo `sale_id` y `passenger_id`). Verificar con un test unitario o de feature con ida y vuelta, con un tramo borrado y solo ida.
- [x] 3.2 En `EditTicketForm`/`EditTicket`, quitar `isReturnLegWithSharedPrice()`: "Precio" muestra la suma del pasaje y "Método de pago" se edita desde los dos tramos. Al guardar, repartir el precio con `split()`, aplicar el método a los dos boletos, pasar a "manual" si el precio cambió de verdad, registrar una entrada de historial por boleto cambiado y llamar a `recalculateTotal()`. Verificar con `TicketEditTest` actualizado: editar desde la vuelta, otro tramo borrado, pasaje viejo sin repartir, métodos distintos, mismo precio sin cambio de modo.
- [x] 3.3 Mostrar debajo de "Precio" y "Método de pago" el aviso "Se aplica a todo el pasaje: también cambia en el boleto de vuelta/ida N° X." y nombrar los boletos cambiados en la notificación de guardado. Verificar con un test que ve el aviso en ida y vuelta y no en solo ida.
- [x] 3.4 Cambiar `fixedPriceAdjustment()` para que ajuste el seguro en el boleto editado con su propio modo y seguro, quitar el rechazo de "vuelta sin ida activa" y registrar el ajuste en el historial del boleto editado. Verificar con `TicketFixedPriceEditTest` y `LegacyFixedPriceTicketsTest` actualizados (menor en la vuelta, pasaje viejo sin repartir, manual, apagado).
- [x] 3.5 Verificar que `TicketEditHistorySharedTest` sigue en verde: los cambios de precio y método propios de cada boleto no se muestran en el otro.

## 4. Precio en las vistas

- [x] 4.1 PDF (`tickets/pdf/passenger-tickets.blade.php`): cada tramo muestra su `price`, en el renglón "Precio boleto: $X (Ida y vuelta: $Y)", con el total solo cuando hay dos tramos vigentes. Verificar con `TicketPdfConsistencyTest`/`PendingTicketPdfTest` actualizados (ida y vuelta, otro tramo borrado, solo ida).
- [x] 4.2 "Ver boleto" (`infolist-sale-details`) y detalle de Auditoría (`ticket-audit-detail`): precio propio del boleto, sin "Precio del boleto de ida". Verificar con `TicketAuditResourceTest` y un test de "Ver boleto" de una vuelta.
- [x] 4.3 Panel de clientes (`MyTickets`): la vuelta muestra su precio en lugar de "—". Verificar con `ClientPanelTicketsTest` actualizado.
- [x] 4.4 Eliminar `display_price`, `pricedLeg()`, `isPricedManually()` y los usos de `outboundLeg()` que solo servían para el precio, y reemplazarlos por el precio propio. Verificar con una búsqueda en el código (sin referencias) y los tests de los grupos 2 a 4 en verde.
- [x] 4.5 Verificar con `SalesResourceTest`, `SalesUserTicketsTest` y `MySalesPageTest` que, con una venta repartida, el total de ventas, el desglose por método y el saldo son los mismos que con la misma venta sin repartir.

## 5. Eliminación de un boleto

- [x] 5.1 En el `DeleteAction` de `ViewTicket`, mostrar "Este boleto vale $X. Al eliminarlo se descuenta de las ventas de {vendedor}." y, solo con `tickets.reschedule` y `tickets.vender_sin_fecha`, la sugerencia de fecha abierta y el botón "Reprogramar boleto" que lleva a la reprogramación sin eliminar. Verificar con `TicketDeleteReasonTest` ampliado: con los dos permisos, sin `tickets.vender_sin_fecha`, y que el botón no elimina el boleto.
- [x] 5.2 Verificar con un test que eliminar la vuelta baja las ventas del vendedor en su precio y que restaurarla las vuelve a subir.

## 6. Reparto de pasajes vendidos antes del cambio

- [x] 6.1 Crear la migración que agrega `tickets.price_before_split` (decimal 10,2, nullable) sin tocar filas. Verificar con `php artisan migrate` y un test que confirma que ningún precio cambia.
- [x] 6.2 Crear el comando `tickets:repartir-precios {--simular}` (con `php artisan make:command`): verificar el usuario 1, armar los candidatos con las exclusiones (tramo borrado, venta borrada, métodos distintos, vuelta con precio, grupos con más de una ida o vuelta, ya repartidos), tomar las fotografías de totales, repartir con `split()`, copiar modo y seguro, guardar `price_before_split` y crear las entradas de historial con `user_id = 1` y el motivo fijo. Todo en una transacción con rollback si cambia un total; con `--simular`, rollback siempre. Verificar con un test nuevo `SplitTicketPricesCommandTest`: par repartible, cada exclusión, diferencia de totales forzada (rollback), simulación sin escrituras, sin usuario 1 y segunda ejecución sin cambios.
- [x] 6.3 Documentar en `docs/deploy.md` los pasos: `migrate`, `tickets:repartir-precios --simular` en cada empresa, revisar el informe y ejecutar sin `--simular`. Verificar leyendo la sección agregada.

## 7. Verificación integral

- [x] 7.1 Correr `vendor/bin/pint --dirty --format agent` y la suite completa (`php artisan test --compact`), con `php artisan icons:cache` antes si tarda. Verificar que todo queda en verde.
- [ ] 7.2 Probar en el navegador: venta de ida y vuelta a mano y con precio fijo, edición desde la vuelta, PDF, panel de clientes, modal de eliminación y `tickets:repartir-precios --simular` sobre una copia de datos reales. Verificar que los totales de Ventas no cambian antes y después del reparto.

## Workflow follow-up

- Archivar el cambio y sincronizar las specs `ticket-leg-price`, `ticket-fixed-price` y `ticket-sale`.
- Revisar `reservas-boletos-clientes` con el precio por boleto antes de implementarlo.
- Siguiente cambio: clases de asiento con precio por clase.
