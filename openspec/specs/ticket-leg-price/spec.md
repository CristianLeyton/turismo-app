# ticket-leg-price Specification

## Purpose

Cada boleto guarda su propio precio: un ida y vuelta son dos boletos que se venden juntos y el pasaje se reparte entre ellos con una única regla, sin que cambie ningún total de ventas ni las estadísticas de los vendedores.

## Requirements

### Requirement: Cada boleto tiene su propio precio
Cada boleto SHALL tener su propio precio: lo que vale ese tramo. Un ida y vuelta son dos boletos que se venden juntos y el precio del pasaje es la suma de los precios de sus boletos vigentes. El total de una venta MUST ser la suma de los precios de sus boletos vigentes, sin reglas especiales para la vuelta.

#### Scenario: Venta de ida y vuelta
- **WHEN** se emite una venta de ida y vuelta de 1 pasajero cuyo pasaje vale 156000
- **THEN** la ida vale 78000, la vuelta vale 78000 y la venta suma 156000

#### Scenario: Venta solo ida
- **WHEN** se emite una venta solo ida de 1 pasajero a 70000
- **THEN** el boleto vale 70000 y la venta suma 70000

### Requirement: Reparto del pasaje entre ida y vuelta
Cuando un pasaje de ida y vuelta tiene un único precio total (cargado a mano, editado como pasaje o vendido antes de este cambio), SHALL repartirse con una única regla: la vuelta lleva la mitad en pesos enteros (redondeada hacia abajo) y la ida el resto. Así un pasaje en pesos enteros nunca deja centavos y cada boleto se ve igual en las pantallas que muestran pesos enteros. La suma de los dos boletos MUST ser siempre igual al precio del pasaje. La regla MUST ser la misma en la venta, la edición y el reparto de pasajes anteriores. Con el precio fijo, cada boleto lleva el precio de su clase, según la capacidad `ticket-fixed-price`, y no se reparte.

#### Scenario: Monto par
- **WHEN** un pasaje de ida y vuelta vale 156000
- **THEN** la ida vale 78000 y la vuelta 78000

#### Scenario: Monto impar
- **WHEN** un pasaje de ida y vuelta vale 15001
- **THEN** la ida vale 7501 y la vuelta 7500, sin centavos

#### Scenario: Monto con centavos
- **WHEN** un pasaje de ida y vuelta vale 100,01
- **THEN** la ida vale 50,01 y la vuelta 50, y los centavos quedan en la ida

#### Scenario: Vuelta sin fecha
- **WHEN** se vende ida con fecha y vuelta sin fecha a un pasaje de 140000
- **THEN** la ida vale 70000 y el boleto pendiente de vuelta vale 70000

#### Scenario: Precio fijo con clases distintas
- **GIVEN** el precio fijo prendido con "Planta alta" 14000 y "Planta baja" 18000
- **WHEN** se vende ida en "Planta alta" y vuelta en "Planta baja" a un adulto sin menor
- **THEN** la ida vale 14000 y la vuelta 18000, no 16000 cada una

### Requirement: Precio a mano por pasaje en la venta
Con el precio fijo apagado, el vendedor SHALL cargar un solo precio por pasajero, que es el precio de su pasaje. En una venta de ida y vuelta, el sistema MUST repartir ese monto entre los boletos de ida y vuelta del pasajero. El campo y su validación (entre 0 y 999999) MUST seguir siendo los de hoy.

#### Scenario: Ida y vuelta a mano
- **GIVEN** el precio fijo apagado
- **WHEN** el vendedor carga 130000 como precio de un pasajero en una venta de ida y vuelta y emite
- **THEN** la ida vale 65000 y la vuelta 65000

#### Scenario: Solo ida a mano
- **GIVEN** el precio fijo apagado
- **WHEN** el vendedor carga 1500 como precio de un pasajero en una venta solo ida y emite
- **THEN** el boleto vale 1500

### Requirement: Desglose del pasaje en la venta
En una venta de ida y vuelta, el paso Pasajeros y el resumen de la venta SHALL mostrar el precio del pasaje de cada pasajero y, debajo, cuánto va a valer cada tramo. Si el tramo tiene una clase distinta de "Normal", el desglose MUST nombrarla.

#### Scenario: Desglose con precio fijo
- **GIVEN** el precio fijo prendido con boleto 70000 y seguro 8000
- **WHEN** el vendedor arma una venta de ida y vuelta para un adulto con menor
- **THEN** el pasajero muestra el precio 156000 con el desglose "Ida $78.000 · Vuelta $78.000"

#### Scenario: Solo ida
- **WHEN** el vendedor arma una venta solo ida
- **THEN** el pasajero muestra su precio sin desglose

#### Scenario: Desglose con clases
- **GIVEN** el precio fijo prendido con "Planta alta" 14000 y "Planta baja" 18000
- **WHEN** el vendedor arma una ida en "Planta alta" y vuelta en "Planta baja" para un adulto sin menor
- **THEN** el pasajero muestra el precio 32000 con el desglose "Ida Planta alta $14.000 · Vuelta Planta baja $18.000"

### Requirement: Edición del precio por pasaje
Cuando el precio de un boleto se puede editar a mano, la edición SHALL mostrar el precio del pasaje (la suma de los boletos vigentes del mismo pasajero en la misma venta) y MUST repartir el monto guardado entre esos boletos con la regla de reparto. Se puede editar desde la ida o desde la vuelta. Si el otro tramo está eliminado, el precio del pasaje es el del boleto editado. Si el pasajero tiene en la venta boletos que no forman una ida y una vuelta (más de dos, o dos idas), cada boleto se edita solo y MUST NOT repartirse precio ni método de pago entre ellos.

#### Scenario: Editar desde la vuelta
- **GIVEN** un pasaje a mano con la ida a 65000 y la vuelta a 65000
- **WHEN** se edita la vuelta, se carga 140000 como precio y se guarda
- **THEN** la ida pasa a valer 70000 y la vuelta 70000

#### Scenario: Otro tramo eliminado
- **GIVEN** un pasaje a mano con la ida eliminada y la vuelta vigente a 65000
- **WHEN** se edita la vuelta y se carga 60000
- **THEN** la vuelta pasa a valer 60000 y la ida eliminada no cambia

#### Scenario: Pasaje anterior sin repartir
- **GIVEN** un pasaje a mano que quedó con la ida a 156000 y la vuelta a 0
- **WHEN** se edita la ida y se carga 150000
- **THEN** la ida pasa a valer 75000 y la vuelta 75000

#### Scenario: Boletos del pasajero que no forman un pasaje
- **GIVEN** un pasajero con dos boletos de ida en la misma venta, a 50000 cada uno
- **WHEN** se edita uno y se carga 60000
- **THEN** ese boleto pasa a valer 60000 y el otro sigue en 50000

### Requirement: Nombre del campo de precio en un ida y vuelta
En la edición de un boleto que forma un pasaje con otro tramo vigente, el campo de precio SHALL llamarse "Precio del pasaje (ida y vuelta)". Con un solo boleto en el pasaje (solo ida, el otro tramo eliminado, o boletos que no forman una ida y una vuelta) MUST llamarse "Precio".

#### Scenario: Editar la vuelta de un ida y vuelta
- **GIVEN** un ida y vuelta con la ida N° 501 y la vuelta N° 502
- **WHEN** se abre la edición del boleto N° 502
- **THEN** el campo de precio se llama "Precio del pasaje (ida y vuelta)"

#### Scenario: Solo ida
- **WHEN** se abre la edición de un boleto solo ida
- **THEN** el campo de precio se llama "Precio"

#### Scenario: Otro tramo eliminado
- **GIVEN** un ida y vuelta con la ida eliminada y la vuelta vigente
- **WHEN** se abre la edición de la vuelta
- **THEN** el campo de precio se llama "Precio"

### Requirement: Reparto en vivo del precio del pasaje
En un ida y vuelta, debajo del campo de precio la edición SHALL mostrar cuánto queda en cada boleto, con el formato "Ida N° X: $… · Vuelta N° Y: $…", y MUST actualizarlo mientras se escribe. Si el monto escrito es distinto del precio del pasaje, MUST mostrarlo repartido con la regla de reparto. Si el campo no se puede editar o tiene el mismo monto que el pasaje, MUST mostrar los precios actuales. Vacío o con un valor inválido, el reparto MUST NOT mostrarse.

#### Scenario: Monto nuevo
- **GIVEN** un ida y vuelta a mano con la ida N° 501 y la vuelta N° 502 a 70000 cada una
- **WHEN** se edita la ida y se escribe 130001 en el precio, sin guardar
- **THEN** debajo del campo se ve "Ida N° 501: $65.001 · Vuelta N° 502: $65.000"

#### Scenario: Campo bloqueado por el precio fijo
- **GIVEN** el precio fijo prendido, un pasaje "fijo" con la ida N° 501 a 78000 y la vuelta N° 502 a 70000
- **WHEN** un usuario sin "Editar precio fijo" abre la edición de la vuelta
- **THEN** el campo muestra 148000 sin poder editarse y debajo se ve "Ida N° 501: $78.000 · Vuelta N° 502: $70.000"

#### Scenario: Mismo monto en un pasaje anterior sin repartir
- **GIVEN** un pasaje a mano que quedó con la ida N° 501 a 156000 y la vuelta N° 502 a 0
- **WHEN** se abre la edición de la ida sin tocar el precio
- **THEN** debajo del campo se ve "Ida N° 501: $156.000 · Vuelta N° 502: $0"

#### Scenario: Campo vacío
- **GIVEN** un ida y vuelta a mano
- **WHEN** se borra el precio del campo
- **THEN** el reparto no se muestra

#### Scenario: Solo ida
- **WHEN** se abre la edición de un boleto solo ida
- **THEN** debajo del campo de precio no se muestra ningún reparto

### Requirement: Método de pago por pasaje
Cambiar el método de pago al editar un boleto SHALL cambiarlo en todos los boletos vigentes del mismo pasajero en la misma venta. Se puede editar desde la ida o desde la vuelta.

#### Scenario: Cambio desde la ida
- **GIVEN** un ida y vuelta pagado en Efectivo
- **WHEN** se edita la ida y se cambia el método a Transferencia
- **THEN** la ida y la vuelta quedan en Transferencia

#### Scenario: Pasaje anterior con métodos distintos
- **GIVEN** un ida y vuelta anterior con la ida en Transferencia y la vuelta en Efectivo
- **WHEN** se edita la vuelta y se elige Transferencia
- **THEN** los dos boletos quedan en Transferencia

#### Scenario: Precio nuevo en un pasaje anterior con métodos distintos
- **GIVEN** un ida y vuelta anterior con la ida a 100000 en Efectivo y la vuelta a 0 en Transferencia, a mano
- **WHEN** se edita la vuelta, se carga 120000 y no se toca el método de pago
- **THEN** la ida y la vuelta valen 60000 y quedan las dos en Efectivo, el método del tramo que tenía el dinero, para que el reparto no pase dinero de un método a otro en Ventas

### Requirement: Aviso de edición por pasaje
En un boleto con otro tramo vigente en el pasaje, el campo "Método de pago" de la edición SHALL mostrar debajo el aviso "Se aplica a todo el pasaje: también cambia en el boleto de vuelta N° X." (o "de ida", según el tramo). El campo de precio MUST NOT mostrar ese aviso, porque su reparto ya nombra los dos boletos. La notificación de guardado MUST nombrar los boletos que cambiaron.

#### Scenario: Editar la ida
- **GIVEN** un ida y vuelta con la ida N° 501 y la vuelta N° 502
- **WHEN** se abre la edición del boleto N° 501
- **THEN** debajo de "Método de pago" aparece "Se aplica a todo el pasaje: también cambia en el boleto de vuelta N° 502."
- **AND** debajo de "Precio del pasaje (ida y vuelta)" no aparece ese aviso

#### Scenario: Con el permiso "Editar precio fijo"
- **GIVEN** el precio fijo prendido y un pasaje "fijo" con la ida N° 501 y la vuelta N° 502
- **WHEN** un usuario con "Editar precio fijo" abre la edición del boleto N° 502
- **THEN** debajo del campo de precio aparecen "Precio fijo. Si lo cambiás, el pasaje pasa a precio manual." y el reparto, pero no "Se aplica a todo el pasaje"

#### Scenario: Solo ida
- **WHEN** se abre la edición de un boleto solo ida
- **THEN** los campos no muestran el aviso

### Requirement: Historial de la edición por pasaje
Un cambio de precio o de método de pago hecho por pasaje SHALL quedar en el "Historial de ediciones" de cada boleto que cambió, con su valor anterior, su valor nuevo y el motivo de la edición.

#### Scenario: Cambio de precio desde la vuelta
- **GIVEN** un pasaje a mano con la ida y la vuelta a 65000
- **WHEN** se edita la vuelta con el motivo "Error de carga" y se carga 140000
- **THEN** el historial de cada boleto registra "Precio" de 65000 a 70000 con el motivo "Error de carga"

### Requirement: El precio editado a mano pasa a modo manual
Si al editar se guarda un precio del pasaje distinto del que tenía, los boletos vigentes del pasaje SHALL quedar registrados como "manual". Con el precio fijo apagado, agregar o quitar el menor en un boleto que no es "manual" MUST dejar también los boletos vigentes del pasaje como "manual", porque su precio ya no sigue el seguro. Guardar el mismo precio, o cambiar el menor con el precio fijo prendido, MUST NOT cambiar el modo.

#### Scenario: Precio cambiado con el precio fijo apagado
- **GIVEN** un pasaje vendido como "fijo" a 78000 por tramo y el precio fijo apagado
- **WHEN** se edita y se carga 140000 como precio del pasaje
- **THEN** los dos boletos quedan como "manual" con 70000 cada uno

#### Scenario: Precio cambiado con el permiso "Editar precio fijo"
- **GIVEN** el precio fijo prendido y un pasaje solo ida "fijo" de 70000 con seguro registrado 5000
- **WHEN** un usuario con "Editar precio fijo" carga 65000 como precio y guarda
- **THEN** el boleto queda como "manual" con 65000 y conserva el seguro registrado 5000

#### Scenario: Se vuelve a prender el precio fijo
- **GIVEN** ese pasaje, ya "manual"
- **WHEN** se prende el precio fijo y se edita uno de sus boletos
- **THEN** el precio se puede editar a mano y agregar el menor no lo cambia solo

#### Scenario: Mismo precio
- **GIVEN** un pasaje "fijo" a 78000 por tramo y el precio fijo apagado
- **WHEN** se edita, se deja 156000 como precio y se cambia el teléfono
- **THEN** los boletos siguen como "fijo"

#### Scenario: Menor cambiado con el precio fijo apagado
- **GIVEN** el precio fijo apagado y un ida y vuelta "fijo" con la ida y la vuelta a 70000, sin menor
- **WHEN** se edita la vuelta, se agrega el menor sin tocar el precio y se guarda
- **THEN** los dos boletos siguen valiendo 70000 y quedan registrados como "manual"

#### Scenario: Menor cambiado con el precio fijo prendido
- **GIVEN** el precio fijo prendido y un boleto solo ida "fijo" de 5000 sin menor, con seguro registrado 800
- **WHEN** se edita el boleto y se agrega el menor
- **THEN** el boleto pasa a valer 5800 y sigue registrado como "fijo"

### Requirement: Precio en lo que ve el pasajero
El PDF del boleto, el link público y el panel de clientes SHALL mostrar en cada tramo su propio precio. En un ida y vuelta MUST mostrar además el total del pasaje: en el PDF, en el mismo renglón del precio ("Precio boleto: $X (Ida y vuelta: $Y)"); en el panel de clientes, como "Pasaje ida y vuelta". Si el otro tramo está eliminado, se muestra solo el precio del tramo.

#### Scenario: PDF de un ida y vuelta
- **GIVEN** un pasaje con la ida y la vuelta a 78000
- **WHEN** se descarga el PDF del boleto
- **THEN** cada tramo muestra en un solo renglón "Precio boleto: $78.000,00 (Ida y vuelta: $156.000,00)"

#### Scenario: Panel de clientes
- **GIVEN** un pasaje con la ida y la vuelta a 78000
- **WHEN** el pasajero ve sus boletos en el panel de clientes
- **THEN** la vuelta muestra su precio de 78000, no un guion

#### Scenario: Solo ida
- **WHEN** se descarga el PDF de un boleto solo ida de 70000
- **THEN** muestra "Precio: $70.000,00" sin total de pasaje

### Requirement: Precio en las vistas internas
"Ver boleto", el detalle de la Auditoría, "Mis ventas" y el detalle del vendedor en Ventas SHALL mostrar en cada boleto su propio precio, de modo que la suma de lo que se lista coincida con los totales. MUST NOT mostrar en la vuelta el precio de la ida. En "Ver boleto" de un ida y vuelta con los dos tramos vigentes, debajo del precio MUST mostrarse además el total del pasaje ("Ida y vuelta: $X"); en solo ida o con el otro tramo eliminado, no.

#### Scenario: Ver boleto de una vuelta
- **GIVEN** un pasaje con la ida y la vuelta a 78000
- **WHEN** se abre "Ver boleto" de la vuelta
- **THEN** el precio es 78000, debajo dice "Ida y vuelta: $156.000" y no aparece la aclaración "Precio del boleto de ida"

#### Scenario: Mis ventas
- **GIVEN** un vendedor con un ida y vuelta de 156000 repartido
- **WHEN** abre "Mis ventas"
- **THEN** la ida y la vuelta muestran 78000 cada una y el total de ventas es 156000

### Requirement: Eliminar un boleto descuenta su precio
Eliminar un boleto SHALL descontar su precio del total de su venta y de las ventas de su vendedor, sea ida o vuelta. El otro tramo del pasaje MUST conservar su precio. Restaurar el boleto MUST volver a sumarlo.

#### Scenario: Eliminar la vuelta
- **GIVEN** un pasaje con la ida y la vuelta a 78000 vendido por Juan
- **WHEN** se elimina la vuelta
- **THEN** las ventas de Juan bajan 78000 y la ida sigue valiendo 78000

#### Scenario: Restaurar
- **GIVEN** esa vuelta eliminada
- **WHEN** se restaura
- **THEN** las ventas de Juan vuelven a subir 78000

### Requirement: Aviso del monto al eliminar un boleto
El modal de eliminación de un boleto SHALL avisar "Este boleto vale $X. Al eliminarlo se descuenta de las ventas de {vendedor}." antes de pedir el motivo. Si el usuario tiene los permisos de reprogramar boletos y de vender sin fecha, el aviso MUST sumar "Si el pasajero no viaja pero no se le devuelve el dinero, usá Reprogramar boleto > Dejar con fecha abierta." y un botón "Reprogramar boleto" que lleva a la reprogramación de ese boleto sin eliminarlo.

#### Scenario: Con los dos permisos
- **GIVEN** un usuario con `tickets.reschedule` y `tickets.vender_sin_fecha` y un boleto de 78000 vendido por Juan
- **WHEN** abre "Eliminar" en ese boleto
- **THEN** ve el monto, el vendedor, la sugerencia de fecha abierta y el botón "Reprogramar boleto"

#### Scenario: Acceso directo
- **GIVEN** ese modal abierto
- **WHEN** toca "Reprogramar boleto"
- **THEN** llega a la reprogramación del boleto y el boleto sigue vigente

#### Scenario: Sin permiso de vender sin fecha
- **GIVEN** un usuario con `tickets.reschedule` pero sin `tickets.vender_sin_fecha`
- **WHEN** abre "Eliminar" en un boleto
- **THEN** ve el monto y el vendedor, sin la sugerencia ni el botón

### Requirement: Reparto de pasajes vendidos antes del cambio
Un comando SHALL repartir los pasajes de ida y vuelta vendidos antes del cambio con la regla de reparto, copiando a la vuelta el modo de precio y el seguro de la ida. MUST dejar sin tocar los pares con un tramo eliminado, los que tienen métodos de pago distintos, los que tienen una vuelta con precio distinto de 0 y los de ventas eliminadas.

#### Scenario: Par repartible
- **GIVEN** un pasaje anterior con la ida a 156000 "fijo" con seguro 8000 y la vuelta a 0, ambos vigentes y en Efectivo
- **WHEN** se ejecuta el reparto
- **THEN** la ida y la vuelta valen 78000, y las dos quedan "fijo" con seguro 8000

#### Scenario: Tramo eliminado
- **GIVEN** un pasaje anterior con la ida eliminada y la vuelta vigente a 0
- **WHEN** se ejecuta el reparto
- **THEN** ningún boleto de ese pasaje cambia

#### Scenario: Métodos distintos
- **GIVEN** un pasaje anterior con la ida a 156000 en Transferencia y la vuelta a 0 en Efectivo
- **WHEN** se ejecuta el reparto
- **THEN** ningún boleto de ese pasaje cambia

#### Scenario: Vuelta con precio
- **GIVEN** un pasaje anterior con la ida a 100000 y la vuelta a 50000
- **WHEN** se ejecuta el reparto
- **THEN** ningún boleto de ese pasaje cambia

### Requirement: El reparto no cambia ningún total
Al terminar el reparto, la suma de precios de los boletos vigentes SHALL ser idéntica a la de antes por venta y por vendedor, día de venta y método de pago. Si alguna difiere en un centavo, el reparto MUST deshacerse por completo, sin dejar ningún boleto modificado, y avisar qué totales cambiaron.

#### Scenario: Totales iguales
- **WHEN** el reparto termina y todos los totales coinciden
- **THEN** los cambios quedan guardados

#### Scenario: Diferencia detectada
- **GIVEN** un dato que haría cambiar el total de un vendedor en un día
- **WHEN** se ejecuta el reparto
- **THEN** no queda ningún boleto modificado y el comando informa el total que cambió

### Requirement: Simulación del reparto
El comando SHALL ofrecer un modo de simulación que no escribe nada e informa cuántos pasajes se repartirían, cuántos se excluyen por cada motivo y si los totales se mantienen.

#### Scenario: Simular
- **WHEN** se ejecuta el reparto en modo simulación
- **THEN** el informe muestra los pasajes a repartir, los excluidos por tramo eliminado, por métodos distintos y por vuelta con precio, y el resultado de la verificación de totales, sin modificar ningún boleto

### Requirement: Marcar como manuales los boletos sin modo
El reparto SHALL ofrecer una opción para marcar como "manual" todos los boletos sin modo de precio, incluidos los eliminados. Es para una empresa que nunca usó el precio fijo. MUST NOT cambiar ningún precio ni seguro, y MUST correr en la misma transacción y con la misma verificación de totales que el reparto. Si el reparto se deshace, ningún boleto queda marcado. Sin la opción, ningún modo cambia.

#### Scenario: Boletos sin modo
- **GIVEN** un boleto solo ida a 50000 sin modo y un pasaje anterior con la ida a 100000 y la vuelta a 0, los dos sin modo
- **WHEN** se ejecuta el reparto con la opción de marcar manuales
- **THEN** el solo ida sigue en 50000 y queda "manual", y la ida y la vuelta valen 50000 y quedan "manual"

#### Scenario: Boletos con modo
- **GIVEN** un boleto "fijo" y otro "manual"
- **WHEN** se ejecuta el reparto con la opción de marcar manuales
- **THEN** los dos conservan su modo

#### Scenario: Boleto eliminado sin modo
- **GIVEN** un boleto eliminado sin modo
- **WHEN** se ejecuta el reparto con la opción de marcar manuales
- **THEN** el boleto queda "manual" y sigue eliminado

#### Scenario: Pasaje excluido del reparto
- **GIVEN** un pasaje anterior sin modo con la ida en Transferencia y la vuelta a 0 en Efectivo
- **WHEN** se ejecuta el reparto con la opción de marcar manuales
- **THEN** los precios no cambian y los dos boletos quedan "manual"

#### Scenario: Sin la opción
- **GIVEN** un boleto solo ida sin modo
- **WHEN** se ejecuta el reparto sin la opción
- **THEN** el boleto sigue sin modo

#### Scenario: Diferencia de totales
- **GIVEN** un dato que haría cambiar el total de un vendedor en un día
- **WHEN** se ejecuta el reparto con la opción de marcar manuales
- **THEN** ningún boleto queda repartido ni marcado como "manual"

#### Scenario: Simular con la opción
- **WHEN** se ejecuta el reparto en modo simulación con la opción de marcar manuales
- **THEN** el informe muestra además cuántos boletos se marcarían como "manual", sin modificar ningún boleto

#### Scenario: Segunda ejecución
- **GIVEN** un reparto con la opción ya ejecutado
- **WHEN** se vuelve a ejecutar con la opción
- **THEN** el informe muestra 0 boletos para marcar y ningún boleto cambia

#### Scenario: Sin rastro en el historial
- **WHEN** un boleto solo ida sin modo se marca como "manual"
- **THEN** su "Historial de ediciones" no registra ningún cambio

### Requirement: Rastro del reparto en el historial
Cada boleto que cambia en el reparto SHALL registrar en su "Historial de ediciones" el cambio de "Precio", a nombre del usuario 1 (Super Administrador), con el motivo "Reparto automático: el precio del pasaje de ida y vuelta se repartió entre la ida y la vuelta." El reparto MUST guardar el precio original de cada boleto que toca. Si el usuario 1 no existe, el comando MUST cortarse sin modificar nada.

#### Scenario: Historial de la ida
- **GIVEN** un pasaje anterior con la ida a 156000 y la vuelta a 0
- **WHEN** se ejecuta el reparto
- **THEN** el historial de la ida registra "Precio" de 156000 a 78000 y el de la vuelta de 0 a 78000, los dos a nombre de Super Administrador y con el motivo del reparto

#### Scenario: Sin usuario 1
- **GIVEN** una base sin el usuario 1
- **WHEN** se ejecuta el reparto
- **THEN** el comando se corta con un error y ningún boleto cambia

### Requirement: El reparto se puede repetir
Ejecutar el reparto otra vez SHALL dejar sin tocar los pasajes que ya se repartieron, de modo que repetirlo no cambie ningún precio ni agregue entradas al historial.

#### Scenario: Segunda ejecución
- **GIVEN** un reparto ya ejecutado
- **WHEN** se ejecuta de nuevo
- **THEN** informa 0 pasajes a repartir y ningún boleto cambia
