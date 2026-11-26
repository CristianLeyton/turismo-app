## ADDED Requirements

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

## MODIFIED Requirements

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
