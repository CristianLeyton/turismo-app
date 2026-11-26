# Spec Delta

## MODIFIED Requirements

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
