# Design

## Context

- El precio fijo vive en `FixedTicketPrice`. Hoy calcula `(boleto + seguro) × tramos` con el período vigente (`Setting::precioFijoPeriodos()`, JSON `{desde, boleto, seguro}`) y reparte con `split()`.
- La venta guarda al abrirse una fotografía `activo|base|seguro` (`fixed_price_snapshot`). `CreateTicket` la compara como texto al emitir y, si coincide, recalcula `forPassage()` por pasajero.
- Cada boleto ya tiene su precio, `price_mode` (`fijo`/`manual`) y `child_insurance` (ver `precio-por-boleto`). El total de la venta es `Sale::recalculateTotal()`, la suma de `tickets.price`.
- Todo cambio de asiento posterior pasa por `TicketRescheduleService::rescheduleForActor()`: reprogramar, asignar fecha a un pendiente y cambiar de asiento en el mismo viaje. El panel de clientes entra por `ClientTicketAssignmentService`, que llama al mismo núcleo con `clientId`.
- La reprogramación puede ir a un colectivo de refuerzo de la misma línea (`Bus::idsInSameLineAs`).
- El plano del selector lo arma `Trip` (aprox. línea 500) y lo dibuja `resources/views/tickets/seat-selector.blade.php`. Se reusa en la venta, en la reprogramación y en el panel de clientes.
- `seats.seat_type` no lo lee ninguna pantalla ni regla. En producción los 350 asientos tienen `normal`.

## Goals / Non-Goals

**Goals:**
- Mientras ningún asiento tenga clase, el sistema cobra y muestra exactamente lo mismo que hoy.
- Una sola fuente del precio de clase por tramo, usada por la venta, la emisión y el cambio de clase.
- Ninguna fila existente de `tickets` ni de `sales` se modifica en el deploy.

**Non-Goals:**
- Precio por clase con el precio fijo apagado: la clase es solo informativa.
- Tarifas distintas por ruta o por tramo.
- Que el cliente cambie de clase desde su panel.
- Reservas de clientes (el cambio siguiente).

## Decisions

### 1. "Normal" no es una fila del catálogo
`seat_classes` (id, name único, color, timestamps) solo guarda las clases extra. `seats.seat_class_id` null = "Normal", y su precio es el `boleto` del período.
- **Por qué:** los períodos actuales ya tienen `boleto`, así que no hay que reescribirlos. No hace falta un seeder de una fila "especial" que nadie puede borrar.
- **Alternativa descartada:** una fila `is_base`. Obliga a migrar los períodos y a proteger esa fila en todos los ABM.

### 2. Precios de clase dentro del JSON del período
Cada período pasa a ser `{desde, boleto, seguro, clases: {"<seat_class_id>": precio}}`. `clases` es opcional. `precioFijoPeriodos()` normaliza `clases` a `array<int,int>`, descarta ids que ya no existen en el catálogo y valores no enteros, y devuelve `[]` si no está.
- **Por qué:** se mantiene el patrón de un único setting JSON, y los períodos viejos siguen siendo válidos sin migración de datos.
- **Alternativa descartada:** una tabla `price_period_classes`. Es más normal, pero cambia todo el guardado "todo o nada" de Parámetros y la validación, para un dato de pocas filas.

### 3. Precio por tramo: `FixedTicketPrice::forLeg()`
- API nueva: `classPrice(?int $seatClassId, ?array $period): ?int`, que devuelve `boleto` para null y `clases[id]` o null si falta.
- `forLeg(?int $seatClassId, bool $withChild): ?int` calcula precio de la clase + seguro, con el período de hoy.
- `forPassage()` queda como suma de `forLeg()` por tramo.
- La venta deja de repartir con `split()` cuando el precio es fijo: cada boleto recibe directamente su `forLeg()`. Con la misma clase en los dos tramos, el resultado es idéntico al `split()` actual, porque los dos tramos son iguales y enteros. `split()` queda para el precio a mano, la edición por pasaje y el comando de reparto.

### 4. La fotografía de la venta es una lista de precios, no un texto a comparar
- `snapshot()` pasa a `activo|base|seguro|id:precio,id:precio`, con los ids ordenados.
- Al emitir, `CreateTicket` deja de comparar el texto entero y compara los valores leídos:
  1. `activo`, `boleto` y `seguro` MUST coincidir exactamente, como hoy. Un cambio del seguro rechaza aunque nadie viaje con un menor, y un cambio del boleto rechaza aunque la venta solo use asientos de clase.
  2. Además, el precio de cada clase que usa la venta (la de cada asiento elegido o la elegida para cada tramo pendiente) MUST coincidir. Las clases que la venta no usa no se comparan.
- `fromSnapshot()` acepta el formato viejo de 3 partes (sin clases) y lo lee como "sin precios de clase".
- **Por qué:** el comportamiento actual queda idéntico (solo se agrega la comparación de las clases usadas), y un cambio en una clase que la venta no usa no rechaza la emisión. El caso "cruzó de período con los mismos montos" sigue pasando, como hoy.
- **Deploy:** una venta abierta antes del deploy trae la fotografía vieja; como se compara por valores y no hay clases, se emite normalmente.

### 5. Clase registrada en el boleto
- Columnas nuevas nullable en `tickets`:
  - `seat_class_id`: FK con `nullOnDelete`.
  - `seat_class_name`: string(40), la fotografía del nombre.
  - `seat_class_price`: unsignedInteger, el precio de la clase sin seguro; solo si `price_mode = fijo`.
- "Tiene clase registrada" = `seat_class_name` no null. Los boletos anteriores quedan todo null.
- La clase se registra solo si el colectivo del tramo tiene al menos un asiento activo con clase al emitir (para un tramo pendiente, el colectivo de la venta). Ahí un asiento sin clase registra `seat_class_name = 'Normal'` e id null.
- En un colectivo sin clases, el boleto queda con las tres columnas en null, igual que los vendidos antes del cambio. Decisión del usuario (opción A): así los boletos vendidos entre el deploy y el momento de pintar las clases no se traban si después el colectivo queda pintado entero. A cambio, pueden pasar a una clase más cara sin pagar la diferencia, como los anteriores.
- "Normal" registrado (colectivo con clases) es lo que habilita la restricción de clase; null no la tiene.
- **Por qué guardar el precio:** el seguro ya se registra aparte, y el precio de clase permite mostrar y auditar la diferencia sin restar seguro de `price` (que puede haber sido editado).

### 6. Venta sin fecha: clase elegida por tramo pendiente
- El ítem del Repeater de pasajeros suma `outbound_seat_class` / `return_seat_class`. Solo son visibles y obligatorios si el tramo es pendiente y el colectivo de la venta tiene clases.
- Los valores son `'normal'` o el id de la clase. Las opciones salen de `Seat::where(bus_id)->where(is_active)`: las clases distintas, más "Normal" si hay asientos sin clase.
- La emisión revalida que la clase exista en ese colectivo.

### 7. Restricción y cambio de clase en el núcleo de reprogramación
- `TicketRescheduleService` resuelve la "clase objetivo" del boleto. Solo aplica si `price_mode = fijo` y hay clase registrada; si no, no hay restricción.
- `resolveSeat()` rechaza un asiento de otra clase, salvo que el pedido traiga `change_class = true`, y eso solo para el personal. Con `clientId` se ignora siempre.
- Con `change_class`, dentro de la misma transacción:
  1. calcula el precio nuevo (decisión 8);
  2. actualiza `price`, `seat_class_*` y, si se eligió otro, `payment_method_id` del boleto;
  3. llama a `Sale::recalculateTotal()`;
  4. crea dos `TicketEdit`, `FIELD_PRICE` y un `FIELD_SEAT_CLASS` nuevo, con el motivo de la reprogramación.
- El selector recibe la clase objetivo y marca los asientos de otra clase como "Otra clase". El form de reprogramación suma el toggle "Cambiar de clase", que muestra la línea de diferencia y el método de pago, precargado con el del boleto.
- **Por qué en el servicio:** es el único punto por el que pasan los tres flujos. El panel de clientes hereda la restricción sin código propio, y la validación del servidor protege de pedidos manipulados.
- **Método de pago:** un boleto tiene un solo método. Cambiarlo en este paso lo cambia para todo el boleto, igual que la edición actual. No se parte el pago.

### 8. Precio de la clase nueva al cambiar de clase
- Período vigente el día de la venta del boleto (`sale.sale_date`). Si ese período no existe o no tiene la clase, se usa el de hoy. Si tampoco, se rechaza.
- Precio nuevo = `classPrice(nueva) + (travels_with_child ? child_insurance registrado : 0)`.
- **Por qué:** sigue la regla existente de que el precio sale de la fecha de venta, no del día del cambio. Así un boleto viejo no paga el aumento de toda la grilla, solo la diferencia entre clases.

### 9. Diseñador: modo "Clase" sobre el borrador existente
- `DesignBusLayout` ya trabaja sobre `$this->seats` como borrador y guarda con `BusLayoutService`. Se agrega `seat_class_id` al array de cada asiento, el modo `class` con `paintSeatClassAt()` y `paintFloorClass()`, y se persiste en el mismo guardado.
- Las plantillas de diseño (`bus_layout_templates.layout`) no guardan clase: la clase es propia de cada colectivo. Aplicar una plantilla deja los asientos nuevos en "Normal".
- `setSeatTypeAt()` se elimina.
- Con el precio fijo prendido, el guardado se rechaza entero si queda asignada una clase sin precio en el período vigente o en uno futuro (decisión del usuario, opción A). La regla de "clase con precio vigente y futuro" es un solo método (por ejemplo `FixedTicketPrice::classesWithoutPrice(array $seatClassIds): list<int>`), que usan el diseñador y Parámetros (decisión 10). Así el orden de trabajo queda fijo: crear la clase, cargar su precio y recién después pintar.

### 10. Validación de clases en uso en Parámetros
- Al guardar con el precio fijo prendido, se calculan las clases en uso (`Seat::where(is_active)->whereNotNull(seat_class_id)->distinct()`).
- Para cada período con `desde >= desde del vigente`, cada clase en uso debe tener precio.
- Las columnas de la grilla se generan por clase del catálogo (`clases.{id}`) dentro del Repeater/TableRepeater actual.

### 11. Catálogo en el cluster Colectivos
- `SeatClassResource` en el cluster `Buses`, con una policy que exige `buses.update` para ver, crear, editar y borrar, el mismo permiso con el que hoy se usa el diseñador. No se agrega un permiso nuevo.
- Borrar una clase valida que no tenga asientos. Si solo tiene boletos, la FK `nullOnDelete` deja `seat_class_id` null y el nombre y el precio quedan.

## Risks / Trade-offs

- **[Colectivo de refuerzo sin la clase del boleto]** El selector queda sin asientos elegibles. → Aviso "No quedan asientos de X" y el personal usa "Cambiar de clase". El cliente tiene que elegir otro horario o llamar.
- **[Asientos de una clase sin precio]** Con el precio fijo prendido no se pueden producir desde el diseñador ni desde Parámetros. Solo podrían quedar por datos cargados por fuera, o si el precio fijo estaba apagado al pintar (en ese caso Parámetros exige los precios al prenderlo). → Red de seguridad: bloqueo en el selector y en la emisión.
- **[El cambio de clase modifica el total de un día ya cerrado]** Decisión del usuario (opción A): la diferencia cuenta en la fecha y el vendedor de la venta original, igual que el ajuste del seguro de hoy. Llevarla al día y al vendedor que hacen el cambio queda para la reestructuración de Ventas. → Queda en el historial con motivo y usuario, y la notificación lo dice.
- **[Snapshot con formato nuevo]** Un error de parseo podría rechazar ventas. → `fromSnapshot()` tolera las dos formas, con tests de ventas sin clases que emiten igual que hoy.
- **[Borrar `seat_type` mientras hay código que lo escribe]** Error de columna desconocida. → Se sacan todas las referencias (grep en `app/`, `database/seeders`, tests), y el deploy es primero el código y después la migración. El `down()` recrea la columna con default `normal`.
- **[Clase cambiada en un asiento con boletos]** El boleto queda con una clase registrada distinta de la de su asiento. → Es intencional: el boleto conserva lo que pagó. Las vistas muestran la clase registrada, no la del asiento.

## Migration Plan

1. Migraciones, todas aditivas salvo la última:
   - crear `seat_classes`;
   - agregar `seats.seat_class_id` (FK `nullOnDelete`);
   - agregar `tickets.seat_class_id`, `seat_class_name` y `seat_class_price`;
   - borrar `seats.seat_type`. Su `down()` la recrea como `string(20)` con default `normal`.
2. Sin backfill: asientos y boletos existentes quedan en null. El JSON de períodos no se toca.
3. Deploy, en un horario de poco movimiento y con el backup del paso 3.1 de `docs/deploy.md`:
   1. `php artisan down`;
   2. subir el código;
   3. `php artisan migrate --force`;
   4. `npm ci && npm run build`;
   5. `php artisan optimize:clear && php artisan optimize`;
   6. `php artisan up`.
   - **Por qué el modo mantenimiento:** entre `git pull` y `migrate`, el código nuevo ya busca las columnas y la tabla de clases que todavía no existen. Una venta, una reprogramación o un "Elegir fecha" en ese intervalo darían error. Las transacciones evitan datos a medias, pero el personal o el cliente verían el error. Con `down`, durante uno o dos minutos ven la página de mantenimiento y nadie queda con una operación a medio hacer.
   - No hay permisos nuevos, así que no hace falta `permissions:sync`.
4. Verificación después del deploy: comparar los totales de Ventas por vendedor y método de un día antes y después, que deben ser idénticos, y hacer una venta de prueba sin clases con el mismo precio que antes.
5. Rollback: revertir el código y `migrate:rollback` de las 4 migraciones. Si ya se vendieron boletos con clase, sus `price` quedan (son correctos); solo se pierde el nombre de la clase registrada.
