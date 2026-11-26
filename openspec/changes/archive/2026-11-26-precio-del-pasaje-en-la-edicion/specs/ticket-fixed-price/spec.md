## MODIFIED Requirements

### Requirement: Ajuste del seguro al editar el menor
Con el precio fijo prendido, agregar el menor en un boleto SHALL sumarle un seguro a ese mismo boleto, y quitarlo MUST restárselo. El otro tramo del pasaje MUST NOT cambiar. Si el boleto está registrado como "fijo", el monto MUST ser el seguro registrado en él. Si está registrado como "manual", el precio MUST NOT cambiar solo. Si no tiene modo de precio, el monto MUST ser el del período vigente en la fecha de la venta del boleto, y no el vigente el día de la edición; si la venta es anterior al primer período, se usa el período más antiguo. Si el seguro es 0, el precio no cambia. Con el precio fijo apagado, el precio MUST NOT cambiar solo, y si el boleto no es "manual" los boletos vigentes de su pasaje MUST quedar registrados como "manual", para que al volver a prender el precio fijo no se sume ni se reste un seguro que no se cobró. Si en la misma edición se cambia a mano el precio del pasaje, el precio guardado MUST ser el cargado a mano, sin sumar ni restar el seguro.

#### Scenario: Agregar el menor en la ida
- **GIVEN** un boleto solo ida "fijo" de 5000 sin menor, con seguro registrado 800
- **WHEN** se edita el boleto y se agrega el menor
- **THEN** el boleto pasa a valer 5800

#### Scenario: Agregar el menor en la vuelta
- **GIVEN** una ida y vuelta sin menor, con la ida y la vuelta "fijo" a 5000 con seguro registrado 800
- **WHEN** se edita el boleto de vuelta y se agrega el menor
- **THEN** la vuelta pasa a valer 5800 y la ida sigue en 5000

#### Scenario: Quitar el menor en la ida
- **GIVEN** una ida y vuelta con menor en los dos tramos, con la ida y la vuelta "fijo" a 5800 con seguro registrado 800
- **WHEN** se edita la ida y se quita el menor
- **THEN** la ida pasa a valer 5000 y la vuelta sigue en 5800

#### Scenario: Vuelta de un pasaje anterior sin repartir
- **GIVEN** una ida y vuelta anterior que quedó con la ida a 10000 y la vuelta a 0, sin modo de precio, y el período de esa venta con seguro 800
- **WHEN** se edita la vuelta y se agrega el menor
- **THEN** la vuelta pasa a valer 800 y la ida sigue en 10000

#### Scenario: Quitar el menor en la vuelta de un pasaje anterior sin repartir
- **GIVEN** una ida y vuelta anterior con menor que quedó con la ida a 11600 (seguro incluido) y la vuelta a 0, sin modo de precio, y el período de esa venta con seguro 800
- **WHEN** se edita la vuelta y se quita el menor
- **THEN** la vuelta no puede bajar de 0, así que el seguro se descuenta de la ida: la ida pasa a valer 10800 y la vuelta sigue en 0

#### Scenario: Seguro de la grilla cambiado desde la venta
- **GIVEN** un boleto solo ida "fijo" vendido a 5800 con menor y seguro registrado 800, y el período de esa venta ahora tiene seguro 1000
- **WHEN** se edita el boleto y se quita el menor
- **THEN** el boleto pasa a valer 5000

#### Scenario: Período de la venta borrado
- **GIVEN** un boleto solo ida "fijo" vendido a 5000 sin menor con seguro registrado 800, y el período de esa venta fue borrado
- **WHEN** se edita el boleto y se agrega el menor
- **THEN** el boleto pasa a valer 5800

#### Scenario: Boleto vendido a mano
- **GIVEN** el precio fijo prendido y un boleto solo ida "manual" de 4500 sin menor
- **WHEN** se edita el boleto y se agrega el menor
- **THEN** el precio no cambia solo y se puede editar a mano

#### Scenario: Vuelta de un boleto vendido a mano
- **GIVEN** el precio fijo prendido y una ida y vuelta "manual" con la ida y la vuelta a 4500
- **WHEN** se edita la vuelta y se agrega el menor
- **THEN** los dos boletos siguen valiendo 4500

#### Scenario: Seguro cambiado desde la venta
- **GIVEN** un período desde el 20/11/2026 con seguro 5000 y otro desde el 02/12/2026 con seguro 8000, y un boleto solo ida sin modo de precio vendido el 25/11/2026 a 75000 con menor
- **WHEN** el 05/12/2026 se edita el boleto y se quita el menor
- **THEN** el boleto pasa a valer 70000

#### Scenario: Seguro cambiado en el mismo período
- **GIVEN** un boleto solo ida sin modo de precio de 5800, vendido con menor cuando el período vigente tenía seguro 800, y ese mismo período ahora tiene seguro 1000
- **WHEN** se edita el boleto y se quita el menor
- **THEN** el boleto pasa a valer 4800

#### Scenario: Venta anterior al primer período
- **GIVEN** un boleto solo ida sin modo de precio de 5000, vendido el 10/10/2026, y el período más antiguo empieza el 20/11/2026 con seguro 5000
- **WHEN** con el precio fijo prendido se edita el boleto y se agrega el menor
- **THEN** el boleto pasa a valer 10000

#### Scenario: Precio fijo apagado
- **GIVEN** el precio fijo apagado
- **WHEN** se edita un boleto de cualquier modo y se agrega el menor
- **THEN** el precio no cambia solo y se puede editar a mano, como hasta ahora
- **AND** si el boleto era "fijo" o no tenía modo de precio, los boletos vigentes de su pasaje quedan registrados como "manual"

#### Scenario: Apagar y volver a prender el precio fijo
- **GIVEN** el precio fijo apagado y un boleto solo ida "fijo" de 70000 sin menor, con seguro registrado 5000
- **WHEN** se edita el boleto y se agrega el menor, después se prende el precio fijo y se vuelve a editar para quitar el menor
- **THEN** el boleto sigue valiendo 70000 en las dos ediciones y Ventas no cambia

#### Scenario: Boleto sin modo de precio con el precio fijo apagado
- **GIVEN** el precio fijo apagado y un boleto solo ida sin modo de precio de 70000 con menor
- **WHEN** se edita el boleto y se quita el menor
- **THEN** el boleto sigue valiendo 70000 y queda registrado como "manual"

#### Scenario: Precio y menor cambiados en la misma edición
- **GIVEN** el precio fijo prendido y un boleto solo ida "fijo" de 70000 sin menor, con seguro registrado 5000
- **WHEN** un usuario con "Editar precio fijo" agrega el menor, carga 72000 como precio y guarda
- **THEN** el boleto pasa a valer 72000, el "Historial de ediciones" registra un solo cambio de "Precio" de 70000 a 72000 y el resumen de confirmación muestra "Precio: $70.000 → $72.000" una sola vez
