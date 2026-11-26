# Spec Delta

## MODIFIED Requirements

### Requirement: Cálculo del precio en la venta
Con el precio fijo prendido, cada boleto SHALL valer el precio de la clase de su asiento en el período vigente (el precio del boleto si es "Normal"), más el seguro para menores si el pasajero viaja con un menor. El precio del pasaje MUST ser la suma de sus boletos. Las mascotas MUST NOT sumar al precio. El campo "Precio" MUST actualizarse al marcar o desmarcar el menor, al elegir solo ida o ida y vuelta y al cambiar los asientos elegidos.

#### Scenario: Solo ida sin menor
- **GIVEN** precio del boleto 5000 y seguro 800
- **WHEN** se vende solo ida a un adulto sin menor
- **THEN** el boleto vale 5000

#### Scenario: Solo ida con menor
- **GIVEN** precio del boleto 5000 y seguro 800
- **WHEN** se vende solo ida a un adulto con menor
- **THEN** el boleto vale 5800

#### Scenario: Ida y vuelta con menor
- **GIVEN** precio del boleto 5000 y seguro 800
- **WHEN** se vende ida y vuelta a un adulto con menor
- **THEN** el pasaje vale 11600: el boleto de ida vale 5800 y el de vuelta vale 5800

#### Scenario: Con mascota
- **GIVEN** precio del boleto 5000 y seguro 800
- **WHEN** se vende solo ida a un adulto con mascota y sin menor
- **THEN** el boleto vale 5000

#### Scenario: Actualización al marcar el menor
- **GIVEN** precio del boleto 5000 y seguro 800 y una venta solo ida
- **WHEN** el vendedor marca "¿Viaja con un menor?" en un pasajero
- **THEN** el campo "Precio" de ese pasajero pasa de 5000 a 5800 antes de emitir

#### Scenario: Asiento de otra clase
- **GIVEN** un período con boleto 16000, "Planta alta" 14000, "Planta baja" 18000 y seguro 6000
- **WHEN** se vende solo ida a un adulto sin menor en un asiento "Planta baja"
- **THEN** el boleto vale 18000

#### Scenario: Ida y vuelta en clases distintas
- **GIVEN** el mismo período
- **WHEN** se vende ida en "Planta alta" y vuelta en "Planta baja" a un adulto con menor
- **THEN** el boleto de ida vale 20000, el de vuelta vale 24000 y el pasaje vale 44000

#### Scenario: Cambiar el asiento elegido
- **GIVEN** el mismo período y una venta solo ida con un asiento "Planta alta" elegido
- **WHEN** el vendedor vuelve al selector y cambia a un asiento "Planta baja"
- **THEN** el campo "Precio" de ese pasajero pasa de 14000 a 18000 antes de emitir

### Requirement: Precio fijo en ventas con tramos sin fecha
En una venta con algún tramo sin fecha, cada boleto pendiente SHALL valer el precio de la clase elegida para ese tramo al vender, más el seguro si viaja con un menor. Si el colectivo no tiene clases, el tramo pendiente es "Normal" y vale el precio del boleto, como hasta ahora.

#### Scenario: Vuelta sin fecha
- **GIVEN** precio del boleto 5000 y seguro 800, y un colectivo sin clases
- **WHEN** se vende ida con fecha y vuelta sin fecha a un adulto sin menor
- **THEN** el boleto de ida vale 5000 y el boleto pendiente de vuelta vale 5000

#### Scenario: Ambos tramos sin fecha
- **GIVEN** precio del boleto 5000 y seguro 800, y un colectivo sin clases
- **WHEN** se vende ida y vuelta sin fechas a un adulto con menor
- **THEN** el boleto de ida vale 5800 y el de vuelta vale 5800

#### Scenario: Vuelta sin fecha en otra clase
- **GIVEN** un período con "Planta alta" 14000 y "Planta baja" 18000
- **WHEN** se vende ida en un asiento "Planta alta" y vuelta sin fecha eligiendo "Planta baja", a un adulto sin menor
- **THEN** el boleto de ida vale 14000 y el boleto pendiente de vuelta vale 18000

### Requirement: Rechazo si cambió el precio durante la venta
Si al emitir el precio calculado de algún pasajero no coincide con el que mostraba la venta, o el precio fijo se prendió o se apagó desde que se armó la venta, la emisión SHALL rechazarse sin crear ningún boleto y MUST avisar "Cambió la configuración de precios. Revisá los precios de la venta y volvé a emitir." Esto incluye una venta que se armó un día y se emite otro con distinto período vigente, cualquier cambio del precio del boleto o del seguro (aunque ningún pasajero los use, como hasta ahora) y un cambio en el precio de una clase que use la venta. Un cambio en el precio de una clase que la venta no usa MUST NOT rechazarla. Al revisar, la venta MUST mostrar los precios recalculados.

#### Scenario: Cambió el precio del boleto
- **GIVEN** una venta armada con precio del boleto 5000
- **WHEN** un administrador cambia el precio del período vigente a 6000 y el vendedor emite
- **THEN** no se crea ningún boleto, aparece el aviso y el campo "Precio" pasa a mostrar 6000

#### Scenario: Se prendió el precio fijo
- **GIVEN** una venta armada con el precio fijo apagado y un precio cargado a mano
- **WHEN** un administrador prende el precio fijo y el vendedor emite
- **THEN** no se crea ningún boleto y aparece el aviso

#### Scenario: Se apagó el precio fijo
- **GIVEN** una venta armada con el precio fijo prendido
- **WHEN** un administrador lo apaga y el vendedor emite
- **THEN** no se crea ningún boleto, aparece el aviso y el campo "Precio" vuelve a poder editarse

#### Scenario: La venta cruzó a otro período
- **GIVEN** un período desde el 20/11/2026 con boleto 70000 y otro desde el 02/12/2026 con boleto 160000
- **WHEN** una venta se arma el 01/12/2026 a las 23:55 y se emite el 02/12/2026 a las 00:05
- **THEN** no se crea ningún boleto, aparece el aviso y el campo "Precio" pasa a mostrar 160000

#### Scenario: La venta cruzó el día sin cambiar de período
- **GIVEN** un único período desde el 20/11/2026 con boleto 70000
- **WHEN** una venta se arma el 25/11/2026 a las 23:55 y se emite el 26/11/2026 a las 00:05
- **THEN** la venta se emite con el boleto a 70000

#### Scenario: Cambió el precio de una clase
- **GIVEN** una venta armada con un asiento "Planta baja" a 18000
- **WHEN** un administrador cambia "Planta baja" a 19000 en el período vigente y el vendedor emite
- **THEN** no se crea ningún boleto, aparece el aviso y el campo "Precio" pasa a mostrar 19000

#### Scenario: Cambió el seguro sin menores en la venta
- **GIVEN** una venta armada con seguro 800 y ningún pasajero con menor
- **WHEN** un administrador cambia el seguro del período vigente a 1000 y el vendedor emite
- **THEN** no se crea ningún boleto y aparece el aviso, como hasta ahora

#### Scenario: Venta abierta durante la actualización
- **GIVEN** una venta armada antes de la actualización del sistema, sin cambios de precios
- **WHEN** el vendedor emite después de la actualización
- **THEN** la venta se emite normalmente

#### Scenario: Cambió el precio de una clase que la venta no usa
- **GIVEN** una venta armada solo con asientos "Planta alta"
- **WHEN** un administrador cambia el precio de "Planta baja" y el vendedor emite
- **THEN** la venta se emite normalmente, porque ningún precio de la venta cambió

### Requirement: Precio vigente según la fecha de venta
Con el precio fijo prendido, los montos del boleto, de cada clase y del seguro de una venta SHALL salir del período de precio vigente el día de la emisión: el período más reciente cuyo "Desde" es ese día o anterior. Después del último período MUST seguir rigiendo su monto. La fecha del viaje, que un tramo no tenga fecha y la reprogramación dentro de la misma clase MUST NOT influir en el precio.

#### Scenario: Venta dentro de un período
- **GIVEN** un período desde el 20/11/2026 con boleto 70000 y seguro 5000, y otro desde el 02/12/2026 con boleto 160000 y seguro 8000
- **WHEN** el 25/11/2026 se vende solo ida a un adulto sin menor
- **THEN** el boleto vale 70000

#### Scenario: Primer día del período siguiente
- **GIVEN** los mismos períodos
- **WHEN** el 02/12/2026 se vende solo ida a un adulto con menor
- **THEN** el boleto vale 168000

#### Scenario: Después del último período
- **GIVEN** los mismos períodos
- **WHEN** el 15/03/2027 se vende solo ida a un adulto sin menor
- **THEN** el boleto vale 160000

#### Scenario: Viaje en otro período
- **GIVEN** los mismos períodos
- **WHEN** el 25/11/2026 se vende solo ida a un adulto sin menor para un viaje del 20/12/2026
- **THEN** el boleto vale 70000

#### Scenario: Ida y vuelta con tramo sin fecha
- **GIVEN** los mismos períodos
- **WHEN** el 25/11/2026 se vende ida con fecha y vuelta sin fecha a un adulto sin menor
- **THEN** el boleto de ida vale 70000 y el de vuelta vale 70000

#### Scenario: Reprogramación a otro período
- **GIVEN** un boleto vendido el 25/11/2026 a 70000 para el 28/11/2026
- **WHEN** se lo reprograma al 20/12/2026 en un asiento de la misma clase
- **THEN** el boleto sigue valiendo 70000

#### Scenario: Precio de una clase según el período
- **GIVEN** un período desde el 20/11/2026 con "Planta baja" 18000 y otro desde el 02/12/2026 con "Planta baja" 20000
- **WHEN** el 02/12/2026 se vende solo ida en un asiento "Planta baja" a un adulto sin menor
- **THEN** el boleto vale 20000

## ADDED Requirements

### Requirement: Asientos de una clase sin precio
Con el precio fijo prendido, si una clase no tiene precio en el período vigente, sus asientos SHALL verse en el selector como no disponibles con el tooltip "Sin precio para {clase}", y la emisión MUST rechazar una venta que los incluya, sin crear ningún boleto, con "Falta el precio de {clase}. Pedile a un administrador que lo cargue." Los asientos de las demás clases se venden normalmente.

#### Scenario: Clase pintada después de cargar los precios
- **GIVEN** el precio fijo prendido y la clase "Cama" asignada a asientos sin precio en el período vigente
- **WHEN** el vendedor abre el selector de ese viaje
- **THEN** los asientos "Cama" se ven con "Sin precio para Cama" y no se pueden elegir, y los demás sí

#### Scenario: Pedido manipulado
- **GIVEN** el precio fijo prendido y la clase "Cama" sin precio en el período vigente
- **WHEN** se emite una venta con un asiento "Cama"
- **THEN** no se crea ningún boleto y aparece "Falta el precio de Cama. Pedile a un administrador que lo cargue."

#### Scenario: Precio fijo apagado
- **GIVEN** el precio fijo apagado y la clase "Cama" sin precio
- **WHEN** el vendedor elige un asiento "Cama" y carga el precio a mano
- **THEN** la venta se emite normalmente
