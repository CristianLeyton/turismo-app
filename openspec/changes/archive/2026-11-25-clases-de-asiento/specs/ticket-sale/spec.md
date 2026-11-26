# Spec Delta

## ADDED Requirements

### Requirement: Clase en el selector de asientos
Si el colectivo tiene asientos con clase, el selector SHALL marcar la clase de cada asiento con su color, como un borde o franja que no reemplaza los colores de libre, ocupado y seleccionado, y mostrar arriba del plano una leyenda con cada clase del colectivo. Con el precio fijo prendido, la leyenda y el tooltip MUST incluir el precio vigente de la clase. Un colectivo sin clases MUST verse como hoy.

#### Scenario: Colectivo con dos clases
- **GIVEN** el precio fijo prendido, un colectivo con asientos "Planta alta" (14000) y "Planta baja" (18000)
- **WHEN** el vendedor abre el selector
- **THEN** ve la leyenda "Planta alta $14.000 · Planta baja $18.000" y cada asiento con el color de su clase

#### Scenario: Tooltip del asiento
- **GIVEN** el mismo colectivo
- **WHEN** el vendedor pasa el cursor por el asiento 14, libre y "Planta baja"
- **THEN** el tooltip muestra "Asiento 14 · Planta baja · $18.000"

#### Scenario: Precio fijo apagado
- **GIVEN** el precio fijo apagado y el mismo colectivo
- **WHEN** el vendedor abre el selector
- **THEN** la leyenda y el tooltip muestran las clases sin precio

#### Scenario: Colectivo sin clases
- **GIVEN** un colectivo con todos sus asientos "Normal"
- **WHEN** el vendedor abre el selector
- **THEN** el selector se ve como antes, sin leyenda de clases

#### Scenario: Asiento ocupado de una clase
- **GIVEN** el asiento 14 "Planta baja" vendido
- **WHEN** el vendedor abre el selector
- **THEN** el asiento se ve ocupado con el mismo color de ocupado que hoy y la marca de su clase

### Requirement: Clase en el precio del pasajero
Con el precio fijo prendido, en el paso Pasajeros el precio de cada pasajero SHALL mostrar la clase por la que se cobra cuando no es "Normal", por ejemplo "Planta baja · $18.000". En ida y vuelta, la clase de cada tramo va en el desglose, según la capacidad `ticket-leg-price`.

#### Scenario: Solo ida en planta baja
- **GIVEN** el precio fijo prendido con "Planta baja" 18000
- **WHEN** el vendedor arma una venta solo ida con un asiento "Planta baja"
- **THEN** el pasajero muestra el precio "Planta baja · $18.000"

#### Scenario: Asiento Normal
- **GIVEN** el precio fijo prendido con boleto 16000
- **WHEN** el vendedor arma una venta solo ida con un asiento sin clase
- **THEN** el pasajero muestra el precio "$16.000", como hoy

### Requirement: Clase de los tramos sin fecha
Si un tramo se vende sin fecha y el colectivo tiene clases, el paso Pasajeros SHALL pedir la clase de ese tramo para cada pasajero, entre las clases con asientos activos en el colectivo, y "Normal" si tiene asientos sin clase. La clase MUST ser obligatoria. Si el colectivo no tiene clases, MUST NOT pedirse y el tramo es "Normal".

#### Scenario: Vuelta sin fecha en un colectivo con clases
- **GIVEN** un colectivo con asientos "Planta alta" y "Planta baja"
- **WHEN** el vendedor arma ida con fecha y vuelta sin fecha
- **THEN** cada pasajero tiene un campo "Clase de la vuelta" con "Planta alta" y "Planta baja"

#### Scenario: Sin elegir la clase
- **GIVEN** el mismo colectivo y una vuelta sin fecha
- **WHEN** el vendedor intenta emitir sin elegir la clase de la vuelta
- **THEN** la venta no se emite y el campo pide la clase

#### Scenario: Clase que el colectivo no tiene
- **GIVEN** un colectivo sin asientos "Cama"
- **WHEN** se emite una venta con la vuelta sin fecha y la clase "Cama" en el pedido
- **THEN** la venta se rechaza con "La clase elegida no existe en este colectivo." y no se crea nada

#### Scenario: Colectivo sin clases
- **GIVEN** un colectivo con todos sus asientos "Normal"
- **WHEN** el vendedor arma una venta sin fecha
- **THEN** no aparece el campo de clase y el boleto pendiente queda "Normal"
