# Spec Delta

## ADDED Requirements

### Requirement: Clase al lado del asiento
En el modal "Ver detalles", en el PDF y en el Excel del viaje, la columna Asiento SHALL mostrar la clase registrada del boleto al lado del número, por ejemplo "14 · Planta baja", cuando no es "Normal". Los boletos "Normal" o sin clase registrada MUST mostrar solo el número, como hoy. Las columnas MUST seguir siendo las mismas.

#### Scenario: Modal con clases
- **GIVEN** un viaje con un pasajero en el asiento 14 registrado en "Planta baja"
- **WHEN** el usuario abre "Ver detalles" del viaje
- **THEN** la columna Asiento muestra "14 · Planta baja"

#### Scenario: PDF y Excel
- **GIVEN** el mismo viaje
- **WHEN** el usuario descarga el PDF o el Excel del viaje
- **THEN** la columna Asiento muestra "14 · Planta baja"

#### Scenario: Boleto Normal o anterior
- **GIVEN** un pasajero en el asiento 3 con un boleto "Normal" o vendido antes de las clases
- **WHEN** el usuario abre "Ver detalles" del viaje
- **THEN** la columna Asiento muestra "3"
