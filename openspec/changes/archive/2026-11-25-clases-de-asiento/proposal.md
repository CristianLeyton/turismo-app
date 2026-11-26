# Proposal

## Why

La empresa quiere cobrar distinto según el piso del colectivo (planta alta y planta baja), y a futuro puede tener otras clases en otros pisos o mezcladas en un mismo piso. Hoy el precio fijo tiene un único "Precio del boleto" por período, así que no hay forma de cobrar distinto según el asiento. Ahora que cada boleto guarda su propio precio (`precio-por-boleto`), se puede agregar la clase sin tocar los totales ni las estadísticas de los vendedores.

## What Changes

- **Catálogo de clases de asiento**: lista editable de clases (por ejemplo "Planta alta", "Planta baja"). Además está siempre la clase base "Normal", que no se carga en el catálogo y cobra el precio de hoy.
- **Clase por asiento**: cada asiento puede tener una clase. El diseñador de asientos suma un modo "Clase" para pintar asiento por asiento, con un atajo para aplicar una clase a todo el piso. Un asiento sin clase es "Normal".
- **Precio completo por clase en cada período**: la grilla "Períodos de precio" suma una columna por clase del catálogo. "Precio del boleto" pasa a ser el precio de "Normal". Los períodos existentes quedan igual y siguen cobrando lo mismo.
- **Validación de precios por clase**: al guardar la configuración, toda clase asignada a un asiento activo tiene que tener precio en el período vigente y en los futuros. El diseñador tampoco deja guardar una clase sin precio con el precio fijo prendido. Si igual falta un precio (datos cargados por fuera), esos asientos no se pueden vender y el selector lo avisa.
- **Precio por tramo según su clase**: con el precio fijo, cada boleto cobra el precio de la clase de su asiento, más el seguro si viaja con un menor. Con los dos tramos en la misma clase el resultado es idéntico al de hoy.
- **Venta sin fecha**: el vendedor elige la clase de cada tramo pendiente al vender, entre las clases del colectivo.
- **El boleto guarda la clase**: el nombre y el precio de la clase al emitir quedan fijos en el boleto, aunque después se renombre la clase o cambie la grilla.
- **Cambio de asiento con clase**: reprogramar, asignar la fecha a un boleto pendiente y cambiar de asiento ofrecen por defecto solo asientos de la misma clase. El personal puede pasar a otra clase con un paso explícito que muestra la diferencia, y esa diferencia queda en el historial como una edición de precio. En el panel de clientes solo se ofrecen asientos de la misma clase. Los boletos vendidos antes de este cambio no tienen clase y se mueven como hoy.
- **Clase visible al vender**: el selector de asientos marca la clase de cada asiento (sin pisar los colores de libre, ocupado y seleccionado), con su precio en el tooltip y una leyenda de precios. En el paso Pasajeros, el precio muestra la clase.
- **Clase visible después de vender, solo en vistas internas**: en "Ver boleto", en una columna ocultable del listado de boletos y en la lista de pasajeros del viaje. El PDF del boleto no cambia.
- **BREAKING (base de datos)**: se borra la columna `seats.seat_type` (normal/especial/discapacitado), que ninguna pantalla usa. En producción los 350 asientos tienen `normal`, así que no se pierde información. Se quita también del formulario del recurso Asientos.

Fuera de alcance: reservas de clientes (el cambio siguiente, que va a tomar estas reglas), la reestructuración de Ventas y mostrar la clase en el PDF del boleto.

## Capabilities

### New Capabilities
- `seat-class`: catálogo de clases de asiento, la clase de cada asiento, la clase registrada en el boleto, las reglas de cambio de asiento entre clases y dónde se ve la clase.

### Modified Capabilities
- `ticket-fixed-price`: el precio sale de la clase del asiento de cada tramo, la fotografía de la venta incluye los precios por clase, y se agrega el caso de una clase sin precio.
- `ticket-leg-price`: con clases distintas, cada boleto lleva el precio de su clase en lugar de repartir el pasaje por mitades.
- `settings-page`: la grilla "Períodos de precio" suma un precio por clase, valida las clases en uso, y la migración conserva los períodos existentes.
- `ticket-sale`: el selector muestra la clase y el precio, Pasajeros muestra la clase y la venta sin fecha pide la clase de cada tramo pendiente.
- `bus-layout-editor`: nuevo modo para pintar la clase de los asientos.
- `client-tickets-panel`: al elegir fecha, el cliente solo ve asientos de la clase de su boleto.
- `trip-passenger-list`: la clase aparece al lado del asiento.

## Impact

- **Base de datos**: tabla nueva `seat_classes`; `seats.seat_class_id` nullable; `tickets.seat_class_id`, `tickets.seat_class_name` y `tickets.seat_class_price` nullable; se borra `seats.seat_type`. Las filas existentes de boletos y ventas no se modifican.
- **Configuración**: el JSON de `precio_fijo_periodos` suma la clave `clases` por período. Los períodos sin esa clave siguen siendo válidos.
- **Código**:
  - `FixedTicketPrice` (cálculo por tramo y fotografía).
  - `Setting::precioFijoPeriodos()` y la página de Parámetros.
  - `TicketForm` (selector, Pasajeros, venta sin fecha y emisión).
  - `seat-selector.blade.php`, `DesignBusLayout` y `BusLayoutService` (incluye sacar `seat_type`).
  - `TicketRescheduleService` y `ClientTicketAssignmentService`.
  - `Trip::` (armado del plano).
  - Infolist de "Ver boleto", tabla de boletos, `TripPdfService` y `TripExcelService`.
  - `SeatResource`, `CloneBusCommand` y los comandos `Setup*` / `*Layouts*` que escriben `seat_type`.
- **Deploy**: con modo mantenimiento (`php artisan down`), código, `migrate`, build, cachés y `php artisan up`, para que nadie opere entre el código nuevo y las columnas nuevas. Las ventas que estén abiertas en ese momento se emiten normalmente: la fotografía vieja (sin clases) se sigue leyendo y se compara por montos, no como texto.
- **Totales y estadísticas**: ninguna fila existente cambia de precio. Mientras ningún asiento tenga clase, todo cobra exactamente lo mismo que hoy.
