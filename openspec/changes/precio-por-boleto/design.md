# Design

## Context

Ver proposal.md (Why). Estado actual relevante:

- `tickets.price` es `decimal(10,2)`. En un ida y vuelta la ida lleva el total y la vuelta 0 (migración `2026_09_07_000000_set_return_trip_tickets_price_to_zero`). La vuelta se identifica solo por `is_return_leg` (spec `ticket-leg-display`). El par se encuentra por `sale_id` + `passenger_id`.
- Reglas que buscan el precio en la ida: `Ticket::getDisplayPriceAttribute`, `pricedLeg()`, `outboundLeg()`, `isPricedManually()`; `EditTicket::isReturnLegWithSharedPrice()` (oculta precio y método en la vuelta); `EditTicket::fixedPriceAdjustment()` (ajusta el seguro en la ida); `FixedTicketPrice::forPassenger()`/`compute()` (el "×2") y `outboundPricingAttributes()` (modo y seguro solo en la ida).
- Totales: `SalesResource::ticketsBaseSubquery` suma `tickets.price` con `sales.sale_date` y filtra por `tickets.payment_method`. `SalesUserTickets` lista cada boleto con su `price`. `Sale::recalculateTotal()` guarda `sales.total_amount`.
- `tickets.price_mode` y `tickets.child_insurance` existen desde `2026_11_24_020035` (solo en la ida). Los boletos anteriores tienen `price_mode` null.
- `ticket_edits.user_id` es obligatorio y referencia `users`. El usuario 1 es el Super Administrador del seeder, que se oculta en Usuarios y en el filtro de vendedores.
- El método de pago de la vuelta hoy no se puede editar, así que existen pares viejos con métodos distintos.

## Goals / Non-Goals

**Goals:**
- Una sola fuente de verdad: `tickets.price` es lo que vale ese boleto, sin reglas de "buscá en la ida".
- El cálculo del precio y la regla de reparto viven en un solo lugar, y el cálculo recibe el pasaje completo.
- El reparto de datos viejos es verificable, se puede simular, se puede repetir y se puede revertir.

**Non-Goals:**
- No se toca cómo Ventas calcula sus totales: ya suma `tickets.price`, y lo que tiene que pasar es que esa suma no cambie.
- No se agrega un modelo de "pasaje" ni una tabla nueva. El pasaje sigue siendo el par por `sale_id` + `passenger_id`.
- No se implementa la tarifa de ida y vuelta con descuento. Solo se deja el cálculo preparado para recibirla.

## Decisions

### 1. Cálculo por pasaje, reparto en una función pura
`FixedTicketPrice` pasa a exponer:
- `forPassage(bool $withChild, bool $isRoundTrip): int|float`: el precio del pasaje (hoy `(base + seguro?) × tramos`).
- `split(float $passagePrice, int $legs): array{0: float, 1?: float}`: la regla única. Trabaja en centavos enteros: `vuelta = intdiv(intdiv(c, 2), 100) × 100` (la mitad en pesos enteros, hacia abajo), `ida = c - vuelta`. Un pasaje en pesos enteros nunca deja centavos: Ventas, el detalle del vendedor, sus exportaciones y el historial muestran pesos enteros, y con 50 centavos por tramo dos boletos de $7.501 sumarían a la vista $15.002 contra un total de $15.001.

La venta, la edición y el comando de reparto usan `split()`. **Alternativa descartada**: calcular cada tramo por separado (`base + seguro` por boleto). Da el mismo número hoy, pero deja de servir el día que la tarifa de ida y vuelta no sea la suma de dos idas, y ese día habría que tocar todos los llamadores.

### 2. La fotografía de la venta no cambia de forma
El snapshot `activo|base|seguro` sigue detectando cambios de configuración. `fromSnapshot()` sigue devolviendo el precio del pasaje (lo que muestra el campo), y el desglose del paso Pasajeros y del resumen sale de `split()` sobre ese monto. Así la regla "Rechazo si cambió el precio durante la venta" no cambia.

### 3. Emisión
En `CreateTicket`, el precio del pasajero (calculado o a mano) se reparte con `split()`. La ida y la vuelta (con fecha o pendiente) reciben su parte y los mismos `price_mode`, `child_insurance` y `payment_method`. `outboundPricingAttributes()` pasa a llamarse `pricingAttributes()` y se aplica a los dos boletos.

### 4. Edición por pasaje
- Nuevo `Ticket::passageTickets()`: los boletos vigentes del mismo `sale_id` + `passenger_id` (uno o dos).
- El formulario muestra "Precio" con la suma de esos boletos y "Método de pago" en los dos tramos. Se elimina `isReturnLegWithSharedPrice()`.
- Al guardar, si el precio del pasaje cambió: `split()` sobre los boletos vigentes, `price_mode = manual` en todos ellos y una entrada de historial "Precio" por cada boleto que cambió. Si cambió el método: se asigna a todos y se registra una entrada de historial por boleto. Todo va en la transacción de guardado que ya existe, seguida de `recalculateTotal()`.
- El bloqueo por precio fijo (`isPriceLockedByFixedPrice`) se evalúa con el `price_mode` del boleto editado. Los dos boletos del pasaje tienen siempre el mismo modo, así que da igual cuál se edite.
- **Alternativa descartada**: editar cada tramo por separado. Fue rechazada en la exploración porque no es coherente con la venta y rompe la regla de reparto.

### 5. Ajuste del seguro en el boleto editado
`fixedPriceAdjustment()` deja de usar `pricedLeg()`: el `target` es el boleto editado, con su propio `price_mode`/`child_insurance`. Si no tiene modo, se usa la grilla por fecha de venta (`insuranceDelta`). Desaparece el caso `false` (ida no encontrada) y su aviso.

### 6. Vistas
- PDF (`passenger-tickets.blade.php`): cada tramo muestra `$ticket->price`. En la hoja de ida y vuelta, el mismo renglón agrega el total del pasaje: "Precio boleto: $X (Ida y vuelta: $Y)", solo si hay dos tramos vigentes.
- Link público: es el mismo PDF (spec `ticket-share-page`), así que no hace falta trabajo extra.
- Panel de clientes (`MyTickets`): la columna "Precio" deja de mostrar "—" en la vuelta.
- "Ver boleto" (`infolist-sale-details`) y Auditoría (`ticket-audit-detail`): `price` directo, sin la aclaración "Precio del boleto de ida".
- Se eliminan `display_price`, `pricedLeg()` e `isPricedManually()` cuando ya no queden usos. `outboundLeg()` se conserva solo si otra cosa lo necesita (por ejemplo, el PDF de la hoja de ida y vuelta).

### 7. Modal de eliminación
El `DeleteAction` de `ViewTicket` agrega una descripción con el monto y el nombre del vendedor (`sale.user`). Con `tickets.reschedule` y `tickets.vender_sin_fecha`, suma el texto y una acción extra del modal (`extraModalFooterActions`) que lleva a `TicketResource::getUrl('reschedule', ...)` sin ejecutar la eliminación. La contraseña y el motivo siguen igual.

### 8. Reparto de datos viejos: migración más comando
- La migración solo agrega `tickets.price_before_split decimal(10,2) nullable`. No toca filas.
- El comando `tickets:repartir-precios {--simular}`:
  1. Verifica que exista el usuario 1; si no, sale con error.
  2. Arma los candidatos: pares (`sale_id`, `passenger_id`) con exactamente una ida y una vuelta, ambas sin `deleted_at`, de ventas sin `deleted_at`, con `vuelta.price = 0`, `ida.price > 0`, el mismo `payment_method` y `price_before_split` null en los dos. Los grupos con más de una ida o vuelta se excluyen e informan.
  3. Fotografía "antes": suma de `price` vigente por `sale_id` y por (`sales.user_id`, `DATE(sales.sale_date)`, `payment_method`).
  4. En una transacción: por cada par, guarda `price_before_split`, aplica `split()`, copia `price_mode`/`child_insurance` de la ida a la vuelta y crea dos `ticket_edits` (`field = price`, `user_id = 1`, motivo fijo).
  5. Fotografía "después" dentro de la misma transacción. Si difiere, `rollBack()` y se informan las claves que cambiaron. Con `--simular` siempre se hace `rollBack()` y se informa como si se hubiera aplicado.
- Usa `DB::transaction` y el query builder para las fotografías porque son agregados (excepción justificada a "evitar DB::"). Las escrituras pasan por Eloquent para respetar los casts.
- Es repetible porque `price_before_split` no nulo o `vuelta.price != 0` excluye el par.
- **Alternativa descartada**: hacer el reparto dentro de la migración. Fue elegido así en la exploración para poder ver el informe de cada empresa antes de escribir.

### 9. `sales.total_amount`
El reparto no cambia la suma por venta, así que `total_amount` sigue siendo válido. El comando lo verifica de todas formas como parte de la fotografía por venta (compara contra la suma vigente, no contra la columna).

## Risks / Trade-offs

- [Un dato viejo inesperado mueve un total] → Fotografías antes y después en la misma transacción, con rollback total. Además está `--simular` y la exclusión conservadora (métodos distintos, tramo borrado, vuelta con precio, grupos raros).
- [Entre `migrate` y el comando conviven pasajes repartidos y sin repartir] → El código nuevo no depende del reparto: un par sin repartir es "ida = total, vuelta = 0", un dato válido. Durante esa ventana la vuelta muestra $0 en lugar del total.
- [El staff borra vueltas para liberar asientos, y ahora eso baja sus ventas] → Aviso con el monto en el modal y acceso directo a "Dejar con fecha abierta" (para quien tiene los permisos).
- [Pares que quedan sin repartir para siempre] → Se informan en la simulación. Una edición del precio o del método del pasaje los normaliza.
- [Una transacción grande en empresas con muchos boletos] → El volumen actual es de miles de filas. Si una empresa tarda demasiado, el comando acepta repetirse y se puede acotar por rango de ventas en una iteración posterior (no hace falta ahora).
- [Entradas de historial a nombre del Super Administrador] → El motivo fijo aclara que fue automático. El usuario no aparece en los filtros que lo excluyen hoy.
- [Tests y specs que asumen la vuelta en 0] → Se actualizan en este cambio (ver tasks).

## Migration Plan

1. Deploy del código con `php artisan migrate` (solo agrega la columna).
2. `php artisan tickets:repartir-precios --simular` en cada empresa. Revisar el informe (repartibles, excluidos por motivo y verificación de totales).
3. `php artisan tickets:repartir-precios`.
4. Para revertir un boleto: `price = price_before_split` en los boletos con la columna no nula, y la vuelta vuelve a 0 desde su propio valor original. Se puede hacer con un comando inverso si hiciera falta (no se incluye salvo que se pida).
5. Documentar los pasos en `docs/deploy.md`.

## Open Questions

- Texto exacto de la etiqueta "Pasaje ida y vuelta" en el PDF y su ubicación dentro de la sección PAGO. Se ajusta al revisarlo en el navegador.
