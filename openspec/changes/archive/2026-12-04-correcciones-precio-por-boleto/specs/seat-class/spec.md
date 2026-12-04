# Spec Delta

## MODIFIED Requirements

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
