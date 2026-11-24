## MODIFIED Requirements

### Requirement: Precio y método de pago por pasajero
Cada pasajero MUST tener precio (entre 0 y 999999) y un método de pago activo. El precio es el de su pasaje y, en ida y vuelta, se reparte entre sus boletos según la capacidad `ticket-leg-price`. Con el precio fijo apagado, el vendedor carga el precio a mano; con el precio fijo prendido, el precio lo calcula el sistema según la capacidad `ticket-fixed-price` y no se puede editar. Al emitir, el sistema rechaza métodos inexistentes o inactivos. Quien tiene el permiso `payment_methods.create` puede crear un método de pago nuevo desde el mismo selector, que queda activo y seleccionado.

#### Scenario: Método inactivo
- **WHEN** se emite una venta con un método de pago inactivo
- **THEN** se rechaza con "Hay un método de pago inválido o inactivo en la venta. Recargá el formulario e intentá de nuevo."

#### Scenario: Precio a mano con el precio fijo apagado
- **GIVEN** el precio fijo apagado
- **WHEN** el vendedor carga 1500 como precio de un pasajero y emite
- **THEN** el boleto se guarda con precio 1500

#### Scenario: Precio a mano en ida y vuelta
- **GIVEN** el precio fijo apagado
- **WHEN** el vendedor carga 3000 como precio de un pasajero en una venta de ida y vuelta y emite
- **THEN** el boleto de ida se guarda con precio 1500 y el de vuelta con precio 1500

#### Scenario: Método de pago con el precio fijo prendido
- **GIVEN** el precio fijo prendido
- **WHEN** el vendedor emite sin elegir el método de pago de un pasajero
- **THEN** la venta no se emite y el campo pide el método de pago

### Requirement: Ventas mixtas con un tramo sin fecha
En ida y vuelta con un solo tramo sin fecha, el tramo con fecha SHALL emitirse con viaje y asiento, y el otro como boleto pendiente. Con la vuelta pendiente, la ida queda sin viaje de vuelta y la vuelta queda marcada como tramo de vuelta. Con la ida pendiente, la ida MUST quedar ligada al viaje de vuelta ya emitido.

#### Scenario: Ida con fecha, vuelta pendiente
- **WHEN** se vende ida con fecha y vuelta sin fecha
- **THEN** la ida tiene viaje y asiento, y la vuelta es un boleto pendiente marcado como tramo de vuelta, con su parte del precio del pasaje

#### Scenario: Ida pendiente, vuelta con fecha
- **WHEN** se vende ida sin fecha y vuelta con fecha
- **THEN** el boleto de ida pendiente queda ligado al viaje de vuelta emitido

### Requirement: Boletos de vuelta
En ida y vuelta, el precio del pasaje SHALL repartirse entre el boleto de ida y el de vuelta según la capacidad `ticket-leg-price`. El boleto de vuelta MUST tener origen y destino invertidos. El boleto de ida con vuelta fechada guarda la referencia al viaje de vuelta. Los boletos de vuelta repiten el método de pago, el modo de precio, el seguro registrado y los acompañantes del pasajero.

#### Scenario: Ida y vuelta con fechas
- **WHEN** se emite ida y vuelta de 1 pasajero, Salta → Cafayate, a 5000
- **THEN** el boleto de ida (Salta → Cafayate) vale 2500 y referencia al viaje de vuelta, y el de vuelta (Cafayate → Salta) vale 2500
