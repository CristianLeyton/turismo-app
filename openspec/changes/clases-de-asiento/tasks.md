# Tasks

## 1. Modelo de datos y catálogo

- [x] 1.1 Crear con `php artisan make:model SeatClass -mf` el modelo, la migración `seat_classes` (name único de 40, color) y la factory, con la relación `seats()`. Verificar con `php artisan migrate` y un test de modelo.
- [x] 1.2 Crear la migración que agrega `seats.seat_class_id` (FK `nullOnDelete`) y `tickets.seat_class_id` (FK `nullOnDelete`), `seat_class_name` (string 40) y `seat_class_price` (unsignedInteger), todas nullable, más las relaciones `Seat::seatClass()` y `Ticket::seatClass()` y los fillable y casts. Verificar con un test de que asientos y boletos existentes quedan en null y ningún `price` ni `total_amount` cambia.
- [x] 1.3 Crear `SeatClassResource` en el cluster Colectivos (`php artisan make:filament-resource`, siguiendo la skill `filament-ui`) con nombre, color, validación de único ("Ya existe una clase con ese nombre."), el nombre reservado "Normal", el bloqueo de borrado con asientos ("La clase está asignada a N asientos...") y una policy con `buses.update`. Verificar con un test de Filament: crear, nombre repetido sin distinguir mayúsculas, "Normal", borrar con asientos, borrar con solo boletos (conservan nombre y precio) y Vendedor sin acceso.

## 2. Quitar `seat_type`

- [x] 2.1 Sacar `seat_type` de `Seat`, `SeatResource` (form y tabla), `BusLayoutService`, `Trip` (armado del plano), `DesignBusLayout` (incluido `setSeatTypeAt()`), `CloneBusCommand`, los comandos `Setup*` / `*Layouts*`, `SeatLayoutSeeder` y los tests que lo mencionan. Verificar con `grep -rn seat_type app database/seeders tests resources` sin resultados y `BusLayoutTemplatesTest` en verde.
- [x] 2.2 Crear la migración que borra `seats.seat_type`, con un `down()` que la recrea como `string(20)` default `normal` y el comentario original. Verificar con `migrate` y `migrate:rollback` locales, y con un test de que aplicar una plantilla guardada con `"seat_type": "normal"` funciona igual.

## 3. Clase de los asientos en el diseñador

- [x] 3.1 En `DesignBusLayout` y `BusLayoutService`: agregar `seat_class_id` al borrador de cada asiento, el modo "Clase" con selector (catálogo + "Normal"), `paintSeatClassAt()`, "Aplicar a todo el piso" y el guardado en el mismo "Guardar". Las plantillas siguen sin clase. Verificar con tests de Livewire: pintar, volver a Normal, todo el piso sin tocar el otro, salir sin guardar, y un asiento con boleto vendido que cambia de clase sin cambiar el boleto.
- [x] 3.2 Mostrar el color de la clase en el plano del diseñador en todos los modos, y el aviso con enlace al catálogo cuando está vacío. Verificar con un test que ve el enlace con el catálogo vacío.
- [x] 3.3 Al guardar el layout con el precio fijo prendido, rechazar el guardado completo si queda asignada a un asiento activo una clase sin precio en el período vigente o en uno futuro, con "{clase} no tiene precio cargado. Cargalo en Parámetros antes de asignarla a asientos.", conservando el borrador. Usar la misma regla que la validación de Parámetros (4.3), en un solo método compartido. Verificar con tests de los 4 escenarios de "Clase sin precio al guardar".

## 4. Precio por clase en la configuración

- [x] 4.1 En `Setting::precioFijoPeriodos()`: leer `clases` opcional como `array<int,int>`, descartando ids inexistentes y valores no enteros. Agregar a `FixedTicketPrice` `classPrice()` y `forLeg()`, y reescribir `forPassage()` como suma de tramos. Verificar con `FixedTicketPriceTest`: período sin `clases` igual a hoy, clase con precio, clase sin precio → null, id borrado ignorado, ida y vuelta en clases distintas y con menor.
- [x] 4.2 En la página de Parámetros: una columna por clase del catálogo en "Períodos de precio" (`clases.{id}`, prefijo `$`, entero 1–999.999), guardada dentro del JSON, y que deje de guardar el precio de clases borradas. Verificar con `SettingsPageTest` (o el test de precio fijo de la página): columnas con y sin catálogo, guardar y releer, centavos rechazados, clase borrada.
- [x] 4.3 Validar al guardar que cada clase asignada a un asiento activo tenga precio en el período vigente y en los futuros, sin exigirlo en los pasados. Verificar con tests de los 4 escenarios de "Precio obligatorio para las clases en uso".
- [x] 4.4 Verificar con un test que los períodos guardados antes del cambio (sin `clases`) se leen, se muestran y cobran exactamente igual.

## 5. Venta con clases

- [x] 5.1 Cambiar `snapshot()` al formato con clases y hacer que `fromSnapshot()` acepte los dos formatos. En `CreateTicket`, reemplazar la comparación de texto por la comparación de valores: `activo`, `boleto` y `seguro` exactos como hoy, más el precio de las clases que usa la venta. Verificar con `TicketFixedPriceSaleTest`: todos los escenarios actuales de rechazo siguen igual, cambia el seguro sin menores (rechaza), cambia el precio de una clase usada (rechaza), cambia una clase no usada (emite) y una fotografía en formato viejo sin clases emite.
- [x] 5.2 En la emisión con precio fijo, asignar a cada boleto `forLeg()` según la clase de su asiento o la elegida para su tramo pendiente, y registrar `seat_class_id`, `seat_class_name` y `seat_class_price` solo si el colectivo del tramo tiene clases (el de la venta para un tramo pendiente); si no tiene, las tres quedan null. Con precio a mano, registrar solo el nombre y repartir con `split()` como hoy. Verificar con tests: solo ida en "Planta baja", ida y vuelta en clases distintas con menor, misma clase igual a hoy, precio a mano, "Normal" registrado por nombre, colectivo sin clases (todo null) y una vuelta pendiente vendida sin clases que después elige cualquier asiento de un colectivo pintado.
- [x] 5.3 Bloquear asientos de una clase sin precio en el plano ("Sin precio para X") y rechazar la emisión que los incluya ("Falta el precio de X..."). Con precio a mano, sin bloqueo. Verificar con tests de los 3 escenarios de "Asientos de una clase sin precio".
- [x] 5.4 Selector (`seat-selector.blade.php` y el armado del plano en `Trip`): marca de color por clase, que no reemplaza los colores de estado, tooltip "Asiento N · Clase · $precio" y leyenda de clases del colectivo (con precio solo si el precio fijo está prendido). Un colectivo sin clases se ve igual. Verificar con tests de render (leyenda, tooltip, precio fijo apagado, sin clases) y una revisión en el navegador.
- [x] 5.5 Paso Pasajeros: el precio muestra "Clase · $X" cuando no es Normal, y el desglose de ida y vuelta nombra la clase de cada tramo. El precio se recalcula al cambiar los asientos. Verificar con tests de Livewire de los escenarios de `ticket-sale` y `ticket-leg-price`.
- [x] 5.6 Venta sin fecha: campo obligatorio "Clase de la ida/vuelta" por pasajero para cada tramo pendiente, solo si el colectivo tiene clases, con opciones del colectivo, y revalidación al emitir ("La clase elegida no existe en este colectivo."). Verificar con `SellWithoutDateTest` ampliado: con clases, sin elegir, clase ajena manipulada y colectivo sin clases.

## 6. Cambio de asiento entre clases

- [x] 6.1 En `TicketRescheduleService`: resolver la clase objetivo (solo `fijo` con clase registrada), rechazar en `resolveSeat()` un asiento de otra clase sin `change_class`, ignorar `change_class` con `clientId`, y registrar la clase nueva cuando el boleto ya tenía una. Verificar con tests: misma clase sin cambio de precio, otra clase rechazada, boleto anterior a las clases libre, boleto manual libre que registra la clase nueva.
- [x] 6.2 Cambio de clase del personal: precio nuevo con el período de la fecha de venta (respaldo: el de hoy; si no hay, "Falta el precio de X..."), conservando el seguro registrado, cambio opcional del método de pago, `Sale::recalculateTotal()` y entradas `FIELD_PRICE` + `FIELD_SEAT_CLASS` nuevas en el historial. Verificar con tests de los escenarios de "Cambio de clase por el personal", "Precio de la clase nueva" y "Cambio de clase en el historial", incluido que el otro tramo no cambia y que Ventas refleja la diferencia en la fecha de la venta.
- [x] 6.3 Form de reprogramación (`TicketRescheduleForm`): el selector marca "Otra clase", el aviso "No quedan asientos de X en este viaje.", el toggle "Cambiar de clase" con la línea de diferencia y el método de pago precargado. Verificar con tests de Livewire de `RescheduleTicket`, también para asignar fecha a un pendiente.
- [x] 6.4 Panel de clientes (`ClientTicketAssignForm`): solo asientos de la clase del boleto y el aviso "No quedan asientos de X en este viaje. Elegí otro horario o comunicate con boletería.". Verificar con `ClientPanelTicketsTest` ampliado: clase propia, sin asientos, pedido manipulado con otra clase y boleto anterior libre.
- [x] 6.5 Agregar `FIELD_SEAT_CLASS` a `TicketEdit` con su etiqueta "Clase", y verificar que se muestra en el historial y en los filtros de Auditoría sin contarse como edición del pasajero (`TicketAuditResourceTest`, `TicketEditHistorySharedTest`).

## 7. Clase en las vistas internas

- [x] 7.1 "Ver boleto" (`infolist-sale-details` o la vista del asiento): "14 · Planta baja", sin "Normal" y sin clase para los boletos anteriores. Verificar con un test de `ViewTicket`.
- [x] 7.2 Listado de boletos: columna "Clase" con el nombre registrado, oculta por defecto (`toggleable(isToggledHiddenByDefault: true)`), así el listado se ve igual que hoy. Verificar con un test de tabla de Filament.
- [x] 7.3 Lista de pasajeros del viaje (modal, `TripPdfService` y `TripExcelService`): "14 · Planta baja" en la columna Asiento, sin columnas nuevas. Verificar con los tests del modal, del PDF y del Excel del viaje.
- [x] 7.4 Verificar con `TicketPdfConsistencyTest` y `PendingTicketPdfTest` que el PDF del boleto no muestra la clase y sigue entrando en media hoja.

## 8. Verificación integral

- [x] 8.1 Correr `vendor/bin/pint --dirty --format agent` y la suite completa (`php artisan test --compact`) en verde.
- [x] 8.2 Comparar localmente, antes y después de las migraciones, los totales de Ventas por vendedor, fecha y método, y el total de "Mis ventas" de cada vendedor: deben ser idénticos.
- [x] 8.3 Probar en el navegador una venta completa con dos clases (ida y vuelta en clases distintas, con menor), una venta sin fecha con clase, una reprogramación con cambio de clase y "Elegir fecha" en el panel de clientes, y comparar los precios con los esperados.
- [x] 8.4 Agregar a `docs/deploy.md` (sección 7, avisos para el próximo deploy) los pasos de este cambio: horario de poco movimiento, backup, `php artisan down`, código, `migrate --force`, build, cachés, `php artisan up` y verificación de totales, y anotarlos en la memoria de pendientes. Verificar leyendo la sección agregada.

## Workflow follow-up

- Archivar el cambio con `openspec archive clases-de-asiento --yes` cuando esté implementado y revisado.
- Después, actualizar `reservas-boletos-clientes` para que tome el precio por boleto y las reglas de clases.
