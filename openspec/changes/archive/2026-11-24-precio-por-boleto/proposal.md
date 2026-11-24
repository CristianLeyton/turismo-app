# Proposal

## Why

Hoy el precio de un ida y vuelta vive entero en el boleto de ida y la vuelta vale 0. Para mostrar o editar el precio, cada pantalla tiene que buscar el boleto hermano (`display_price`, `pricedLeg()`, `outboundLeg()`, el "×2" del precio fijo, el modo y el seguro guardados solo en la ida). Las clases de asiento que vienen después necesitan que cada tramo tenga su precio según su asiento, y la futura reestructuración de Ventas necesita que una venta sea simplemente la suma de sus boletos. Este cambio pasa a "dos boletos que se venden juntos, cada uno con su precio" antes de construir encima, sin que cambie ningún total ni estadística de ventas.

## What Changes

- **BREAKING (datos)**: en las ventas nuevas de ida y vuelta, el precio del pasaje se reparte entre la ida y la vuelta: la mitad en pesos enteros (redondeada hacia abajo) en la vuelta y el resto en la ida, así no aparecen centavos. La vuelta deja de valer 0.
- El precio se sigue calculando desde el pasaje completo (una sola función y una sola regla de reparto), para que una futura tarifa de ida y vuelta con descuento se pueda repartir igual.
- En la venta, con el precio a mano, el vendedor sigue cargando un solo monto por pasajero, que el sistema reparte. Con el precio fijo, el pasaje vale lo mismo que hoy y se reparte igual.
- El modo de precio y el seguro para menores se registran en los dos boletos del pasaje, no solo en la ida.
- Agregar o quitar el menor ajusta el seguro en el boleto que se edita, no en la ida. Desaparece el rechazo por "vuelta sin boleto de ida activo".
- Editar el precio a mano se hace por pasaje: se carga el total y se reparte entre los boletos vigentes del pasaje. Editar el método de pago también cambia los dos boletos. Debajo de los dos campos aparece un aviso que nombra el otro boleto.
- Si al editar el precio cambia de verdad, el pasaje pasa a modo "manual" (cierra el caso de un precio puesto a mano que después queda bloqueado como "fijo").
- Lo que ve el pasajero (PDF, link público, panel de clientes) muestra el precio del tramo y, en ida y vuelta, el total del pasaje. Los listados internos (Mis ventas, detalle de Ventas, Auditoría) muestran el precio del tramo.
- Eliminar un boleto descuenta su precio de las ventas. El modal avisa el monto y el vendedor afectado y, solo con los permisos de reprogramar y de vender sin fecha, sugiere "Dejar con fecha abierta" con un acceso directo a "Reprogramar boleto".
- **BREAKING (datos)**: un comando `tickets:repartir-precios` reparte los pasajes vendidos antes del cambio, con un modo `--simular` que informa sin escribir. No toca los pares con un tramo eliminado ni los que tienen métodos de pago distintos. Verifica dentro de la misma transacción que no cambie ningún total (por venta y por vendedor, día y método) y deshace todo si cambia un centavo. Guarda el precio original de cada boleto tocado y deja una entrada en su historial de ediciones a nombre del usuario 1.
- Se eliminan `display_price` y las reglas que buscan el precio en el boleto de ida.

## Capabilities

### New Capabilities
- `ticket-leg-price`: precio propio de cada boleto. Cubre el reparto del pasaje, la edición por pasaje del precio y del método de pago, el paso a modo manual, qué precio se muestra en cada lugar, el efecto de eliminar un tramo, la invariancia de los totales de ventas y el reparto de los pasajes vendidos antes del cambio.

### Modified Capabilities
- `ticket-fixed-price`: el cálculo da el precio de cada tramo (no el del pasaje en la ida). El modo y el seguro se registran en los dos boletos. El ajuste del seguro va al boleto editado y queda en su propio historial. Se quita el rechazo por vuelta sin ida activa. Los escenarios con "la vuelta vale 0" pasan a mostrar el reparto. El requisito que impedía modificar boletos existentes se acota a la actualización que registró el modo.
- `ticket-sale`: el boleto de vuelta lleva su parte del precio (deja de valer 0), también cuando la vuelta se vende sin fecha. El precio cargado a mano por pasajero es el del pasaje y se reparte entre sus boletos.

## Impact

- **Modelo y cálculo**: `App\Models\Ticket` (`display_price`, `pricedLeg()`, `outboundLeg()`, `isPricedManually()`), `App\Support\FixedTicketPrice` (`forPassenger`, `compute`, `outboundPricingAttributes`, `fromSnapshot`).
- **Venta**: `CreateTicket` (`applyFixedPrice`, creación de la ida y la vuelta, `$outboundPricing`), `TicketForm::fixedPriceLabel` y el paso Pasajeros, `tickets/summary.blade.php`.
- **Edición**: `EditTicket` (`fixedPriceAdjustment`, `isPriceLockedByFixedPrice`, `isReturnLegWithSharedPrice`, guardado de precio y método), `EditTicketForm`.
- **Eliminación**: `ViewTicket` (`DeleteAction` con motivo y contraseña).
- **Vistas**: `tickets/pdf/passenger-tickets.blade.php`, `tickets/infolist-sale-details.blade.php`, `ticket-audit/ticket-audit-detail.blade.php`, `Client/Pages/MyTickets.php`, `livewire/sales-user-tickets.blade.php`.
- **Base de datos**: migración que solo agrega `tickets.price_before_split` (nullable). Comando artisan nuevo para el reparto. Entradas nuevas en `ticket_edits` con `user_id = 1`.
- **Sin cambios esperados**: los totales de `SalesResource` (resumen, desglose por método, saldo, PDF y Excel) y de "Mis ventas", que ya suman `tickets.price` por la fecha de la venta.
- **Deploy**: `php artisan migrate`, después `php artisan tickets:repartir-precios --simular` en cada empresa, revisar el informe y recién ahí `php artisan tickets:repartir-precios`. Se documenta en `docs/deploy.md`.
- **Cambios relacionados**: `reservas-boletos-clientes` (sin implementar) se planificó con el precio en la ida y habrá que revisarlo después.
- **Fuera de alcance**: clases de asiento, tarifa de ida y vuelta con descuento, devoluciones y pagos partidos (reestructuración de Ventas).
