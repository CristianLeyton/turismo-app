# seat-class Specification

## Purpose
Define las clases de asiento: cómo se arma el catálogo, cómo cada asiento toma una clase, qué clase queda registrada en el boleto, cómo se cambia de asiento entre clases y dónde se ve la clase.

## Requirements

### Requirement: Catálogo de clases de asiento
La sección Colectivos SHALL ofrecer un listado "Clases de asiento" donde se crean, renombran y borran clases. Cada clase MUST tener un nombre único de 2 a 40 caracteres y un color. La clase base "Normal" MUST existir siempre, fuera del catálogo: no se puede renombrar ni borrar, y no se puede crear otra clase con ese nombre.

#### Scenario: Crear una clase
- **WHEN** un usuario con el permiso crea la clase "Planta baja" con un color
- **THEN** la clase aparece en el listado y se puede asignar a asientos

#### Scenario: Nombre repetido
- **GIVEN** existe la clase "Planta baja"
- **WHEN** se intenta crear otra clase "planta baja"
- **THEN** se rechaza con "Ya existe una clase con ese nombre." y no se crea

#### Scenario: Nombre reservado
- **WHEN** se intenta crear una clase llamada "Normal"
- **THEN** se rechaza con "Normal es la clase base y ya existe." y no se crea

### Requirement: Permiso para administrar las clases
Solo un usuario con el permiso de editar colectivos MUST poder ver el listado "Clases de asiento", crear, renombrar y borrar clases, y asignarlas a los asientos.

#### Scenario: Sin el permiso
- **WHEN** un Vendedor con los permisos por defecto busca el listado "Clases de asiento"
- **THEN** no lo ve y no puede abrirlo por URL

### Requirement: Borrar una clase en uso
Una clase asignada a algún asiento MUST NOT poder borrarse. Hay que sacarla antes de los asientos. Borrar una clase que solo figura en boletos ya vendidos MUST estar permitido: esos boletos conservan el nombre y el precio registrados.

#### Scenario: Clase asignada a asientos
- **GIVEN** la clase "Planta baja" asignada a 20 asientos
- **WHEN** un usuario intenta borrarla
- **THEN** se rechaza con "La clase está asignada a 20 asientos. Sacala de los asientos antes de borrarla."

#### Scenario: Clase solo en boletos vendidos
- **GIVEN** la clase "Cama" sin asientos asignados y con boletos vendidos que la registran
- **WHEN** un usuario la borra
- **THEN** la clase deja de existir y esos boletos siguen mostrando "Cama" con su precio

### Requirement: Clase de cada asiento
Cada asiento SHALL tener una clase del catálogo o ninguna. Un asiento sin clase es "Normal". Los asientos existentes MUST quedar sin clase al actualizar el sistema, así que siguen cobrando lo mismo que antes.

#### Scenario: Actualización del sistema
- **GIVEN** colectivos con asientos antes de la actualización
- **WHEN** se actualiza el sistema
- **THEN** todos los asientos quedan como "Normal" y la venta cobra los mismos precios que antes

### Requirement: Clase registrada en el boleto
Al emitir en un colectivo que tiene clases, cada boleto con asiento SHALL registrar el nombre de la clase de su asiento ("Normal" si no tiene) y, con el precio fijo, el precio de esa clase en el período vigente. Un boleto pendiente MUST registrar la clase elegida al vender. Un boleto emitido en un colectivo sin clases MUST quedar sin clase registrada, igual que los vendidos antes de este cambio. Renombrar o borrar la clase, o cambiar la grilla, MUST NOT cambiar lo registrado.

#### Scenario: Boleto en planta baja
- **GIVEN** el precio fijo prendido y un período con "Planta baja" a 18000
- **WHEN** se vende un boleto en un asiento "Planta baja"
- **THEN** el boleto registra la clase "Planta baja" con precio 18000

#### Scenario: Colectivo sin clases
- **GIVEN** un colectivo sin ningún asiento con clase
- **WHEN** se vende un boleto en ese colectivo
- **THEN** el boleto queda sin clase registrada

#### Scenario: Colectivo pintado después de la venta
- **GIVEN** una vuelta sin fecha vendida en un colectivo sin clases, que después se pinta entero con "Planta alta" y "Planta baja"
- **WHEN** el cliente o el personal le asigna fecha
- **THEN** puede elegir cualquier asiento libre y el boleto conserva su precio

#### Scenario: Clase renombrada después
- **GIVEN** un boleto que registró "Planta baja"
- **WHEN** un usuario renombra la clase a "Piso inferior"
- **THEN** el boleto sigue mostrando "Planta baja"

#### Scenario: Venta con precio a mano
- **GIVEN** el precio fijo apagado
- **WHEN** se vende un boleto en un asiento "Planta baja" con precio 15000 cargado a mano
- **THEN** el boleto registra la clase "Planta baja" sin precio de clase y vale 15000

### Requirement: Boletos vendidos antes de las clases
Los boletos emitidos antes de este cambio SHALL quedar sin clase registrada. La actualización MUST NOT modificar ningún dato de los boletos ni de las ventas existentes. Un boleto sin clase registrada MUST poder moverse a cualquier asiento, sin diferencia de precio, como hasta ahora.

#### Scenario: Boleto anterior en un colectivo pintado
- **GIVEN** un boleto vendido antes del cambio a 16000 y un colectivo cuyos asientos ahora son "Planta alta" y "Planta baja"
- **WHEN** se lo reprograma a un asiento "Planta baja"
- **THEN** el boleto sigue valiendo 16000 y sigue sin clase registrada

### Requirement: Cambio de asiento dentro de la misma clase
Al reprogramar, asignar la fecha de un boleto pendiente o cambiar de asiento, para un boleto "fijo" con clase registrada el selector SHALL ofrecer por defecto solo los asientos de esa clase. Los asientos de otras clases MUST verse como no disponibles, con el tooltip "Otra clase". Con la misma clase el precio no cambia.

#### Scenario: Reprogramar dentro de la clase
- **GIVEN** un boleto "fijo" registrado en "Planta alta"
- **WHEN** el personal lo reprograma
- **THEN** el selector solo deja elegir asientos "Planta alta" y el boleto conserva su precio

#### Scenario: Asignar fecha a un pendiente
- **GIVEN** un boleto pendiente "fijo" registrado en "Planta baja"
- **WHEN** el personal le asigna fecha y asiento
- **THEN** solo puede elegir asientos "Planta baja"

#### Scenario: Viaje sin asientos de esa clase
- **GIVEN** un boleto "fijo" en "Planta alta" y un viaje destino sin asientos "Planta alta" libres
- **WHEN** el personal abre el selector de ese viaje
- **THEN** ve el aviso "No quedan asientos de Planta alta en este viaje." y la opción de cambiar de clase

### Requirement: Cambio de clase por el personal
El personal que puede reprogramar SHALL poder elegir un asiento de otra clase con la opción "Cambiar de clase". Antes de confirmar MUST ver la diferencia, por ejemplo "Planta alta $14.000 → Planta baja $18.000 (+$4.000)", y el método de pago del boleto. Si lo cambia, el método nuevo MUST aplicarse a todo el pasaje: a la ida y a la vuelta vigentes del pasajero en la venta, aunque uno de los dos tramos no cambie de clase. Al confirmar, el boleto pasa a la clase y al precio nuevos.

#### Scenario: Pasar a una clase más cara
- **GIVEN** un boleto "fijo" en "Planta alta" de 14000, sin menor, vendido cuando "Planta baja" valía 18000
- **WHEN** el personal lo reprograma a un asiento "Planta baja" con "Cambiar de clase" y confirma
- **THEN** el boleto pasa a valer 18000 y registra la clase "Planta baja" con precio 18000

#### Scenario: Pasar a una clase más barata
- **GIVEN** un boleto "fijo" en "Planta baja" de 18000, con "Planta alta" a 14000 en el período de su venta
- **WHEN** el personal lo pasa a "Planta alta" y confirma
- **THEN** el boleto pasa a valer 14000

#### Scenario: Con menor
- **GIVEN** un boleto "fijo" en "Planta alta" de 20000 con menor y seguro registrado 6000
- **WHEN** el personal lo pasa a "Planta baja" (18000) y confirma
- **THEN** el boleto pasa a valer 24000 y el seguro registrado sigue en 6000

#### Scenario: El otro tramo no cambia
- **GIVEN** una ida y vuelta "fijo" con la ida y la vuelta en "Planta alta" a 14000
- **WHEN** el personal pasa solo la vuelta a "Planta baja" (18000)
- **THEN** la vuelta pasa a valer 18000 y la ida sigue en 14000

#### Scenario: Método nuevo en un ida y vuelta
- **GIVEN** una ida y vuelta "fijo" con la ida y la vuelta en "Planta alta" a 14000, las dos en Efectivo
- **WHEN** el personal pasa solo la vuelta a "Planta baja" (18000) con "Cambiar de clase", elige Transferencia y confirma
- **THEN** la vuelta vale 18000 en Transferencia, la ida sigue en 14000 y pasa a Transferencia, y el historial de la ida registra "Método de pago" de Efectivo a Transferencia con el motivo del cambio de clase

#### Scenario: Aviso del método en un ida y vuelta
- **GIVEN** la vuelta N° 502 de un ida y vuelta cuya ida es el boleto N° 501
- **WHEN** el personal la reprograma y activa "Cambiar de clase"
- **THEN** debajo de "Método de pago" aparece "Se aplica a todo el pasaje: también cambia en el boleto de ida N° 501."

#### Scenario: Otro tramo eliminado
- **GIVEN** una vuelta "fijo" en "Planta alta" en Efectivo cuya ida está eliminada
- **WHEN** el personal la pasa a "Planta baja" con "Cambiar de clase", elige Transferencia y confirma
- **THEN** solo la vuelta pasa a Transferencia y la ida eliminada no cambia

#### Scenario: Método sin cambiar en un pasaje anterior con métodos distintos
- **GIVEN** un pasaje anterior con la ida en Transferencia y la vuelta en Efectivo, los dos "fijo" en "Planta alta"
- **WHEN** el personal pasa la vuelta a "Planta baja" con "Cambiar de clase" sin tocar el método de pago y confirma
- **THEN** la ida sigue en Transferencia y la vuelta en Efectivo

### Requirement: Precio de la clase nueva
El precio de la clase nueva SHALL salir del período vigente el día de la venta del boleto. Si ese período ya no existe o no tiene precio para esa clase, MUST usarse el período vigente hoy. Si tampoco lo tiene, el cambio de clase MUST rechazarse con "Falta el precio de {clase}. Pedile a un administrador que lo cargue."

#### Scenario: Grilla cambiada desde la venta
- **GIVEN** un boleto "fijo" en "Planta alta" vendido el 25/11/2026, cuando "Planta baja" valía 18000, y hoy "Planta baja" vale 20000
- **WHEN** el personal lo pasa a "Planta baja"
- **THEN** el boleto pasa a valer 18000

#### Scenario: Clase sin precio
- **GIVEN** un boleto "fijo" en "Planta alta" y la clase "Cama" sin precio en ningún período
- **WHEN** el personal intenta pasarlo a un asiento "Cama"
- **THEN** se rechaza con "Falta el precio de Cama. Pedile a un administrador que lo cargue." y el boleto no cambia

### Requirement: Cambio de clase en el historial
El cambio de clase SHALL quedar en el "Historial de ediciones" del boleto como cambio de "Precio", y de "Clase" con el nombre anterior y el nuevo. La venta MUST actualizar su total con la diferencia. Las ventas, totales y estadísticas de los vendedores MUST reflejar el precio nuevo en la fecha y en el vendedor de la venta original, igual que el ajuste del seguro al editar el menor.

#### Scenario: Rastro del cambio
- **GIVEN** un boleto "fijo" en "Planta alta" de 14000 en una venta de 14000
- **WHEN** el personal lo pasa a "Planta baja" (18000)
- **THEN** el historial registra "Precio" de 14000 a 18000 y "Clase" de "Planta alta" a "Planta baja", y la venta pasa a sumar 18000

### Requirement: Boletos sin restricción de clase
Los boletos registrados como "manual", los que no tienen clase registrada (vendidos antes de este cambio o en un colectivo sin clases) y los vendidos con el precio fijo apagado SHALL poder moverse a cualquier asiento sin restricción de clase y sin cambiar de precio solos. El boleto MUST registrar la clase del asiento nuevo solo si ya tenía una clase registrada.

#### Scenario: Boleto manual
- **GIVEN** un boleto "manual" en "Planta alta" de 15000
- **WHEN** el personal lo reprograma a un asiento "Planta baja"
- **THEN** el boleto sigue valiendo 15000 y registra la clase "Planta baja"

### Requirement: Clase en las vistas internas
La clase registrada del boleto SHALL verse en "Ver boleto", al lado del asiento, y en una columna "Clase" del listado de boletos, oculta por defecto, que se puede mostrar desde el selector de columnas. Al lado del asiento, "Normal" MUST NOT mostrarse. Los boletos sin clase registrada MUST verse como hoy, sin clase, también en la columna. El PDF del boleto MUST NOT mostrar la clase.

#### Scenario: Ver boleto con clase
- **GIVEN** un boleto en el asiento 14 registrado en "Planta baja"
- **WHEN** el personal abre "Ver boleto"
- **THEN** ve el asiento como "14 · Planta baja"

#### Scenario: Boleto anterior
- **GIVEN** un boleto vendido antes de las clases
- **WHEN** el personal abre "Ver boleto"
- **THEN** ve el asiento como hoy, sin clase

#### Scenario: PDF del boleto
- **GIVEN** un boleto registrado en "Planta baja"
- **WHEN** se genera su PDF
- **THEN** el PDF no muestra la clase

### Requirement: Quitar el tipo de asiento
El campo "Tipo de asiento" (normal, especial, deshabilitado) MUST dejar de existir en el formulario de asientos y en el sistema. Su único valor en uso es "normal", así que quitarlo MUST NOT cambiar ningún asiento, boleto ni plantilla de diseño guardada.

#### Scenario: Formulario de asiento
- **WHEN** un usuario abre la edición de un asiento
- **THEN** no ve el campo "Tipo de asiento"

#### Scenario: Plantilla guardada con el tipo
- **GIVEN** una plantilla de diseño guardada antes del cambio, con el tipo "normal" en sus asientos
- **WHEN** se aplica a un colectivo
- **THEN** se aplica igual que antes
