# Spec Delta

## MODIFIED Requirements

### Requirement: Configurar el precio fijo de los boletos
La sección "Precio de los boletos" de la pestaña Venta SHALL ofrecer el interruptor "Precio fijo activo", que sin configurar aparece apagado, y, solo con el interruptor prendido, la grilla "Períodos de precio". Cada fila MUST tener "Desde", "Precio del boleto" (el de la clase "Normal"), un precio por cada clase del catálogo, con su nombre, y "Seguro para menores", con prefijo `$`, y mostrar sin poder editarlo el "Hasta": el día anterior al "Desde" de la fila siguiente, o "en adelante" en la última. La grilla MUST ordenarse por "Desde" al guardar y marcar como "Vigente" el período que rige hoy. Los períodos pasados MUST conservarse hasta que un usuario los borre: el sistema no los depura solo. La ayuda de la grilla MUST explicar que los boletos vendidos guardan su propio seguro y que solo los vendidos antes de este cambio dependen de la grilla.

#### Scenario: Valor inicial
- **WHEN** nadie configuró el precio fijo y un usuario con el permiso abre la pestaña Venta
- **THEN** el interruptor aparece apagado y la grilla no se ve

#### Scenario: Prender el precio fijo
- **WHEN** un usuario con el permiso prende "Precio fijo activo", carga un período desde hoy con boleto 5000 y seguro 800, y guarda
- **THEN** el interruptor y el período quedan guardados y la venta calcula el precio con esos montos

#### Scenario: Hasta calculado
- **GIVEN** períodos desde el 20/11/2026 y desde el 02/12/2026
- **WHEN** el usuario abre la pestaña Venta
- **THEN** el primero muestra "Hasta 01/12/2026" y el segundo "en adelante"

#### Scenario: Orden al guardar
- **WHEN** el usuario carga primero un período desde el 02/12/2026 y después uno desde el 20/11/2026, y guarda
- **THEN** la grilla muestra primero el del 20/11/2026

#### Scenario: Período vigente marcado
- **GIVEN** hoy es el 25/11/2026 y hay períodos desde el 01/11/2026, el 20/11/2026 y el 02/12/2026
- **WHEN** el usuario abre la pestaña Venta
- **THEN** solo el período del 20/11/2026 aparece como "Vigente"

#### Scenario: Apagar conserva los montos
- **GIVEN** el precio fijo prendido con dos períodos
- **WHEN** el usuario apaga el interruptor, guarda y lo vuelve a prender
- **THEN** la grilla muestra los mismos dos períodos

#### Scenario: Borrar un período pasado
- **GIVEN** hoy es el 25/11/2026 y hay períodos desde el 01/11/2026 y el 20/11/2026
- **WHEN** el usuario borra el período del 01/11/2026, confirma y guarda
- **THEN** la grilla queda solo con el período del 20/11/2026

#### Scenario: Columnas por clase
- **GIVEN** el catálogo con las clases "Planta alta" y "Planta baja"
- **WHEN** un usuario con el permiso abre la pestaña Venta con el precio fijo prendido
- **THEN** cada período muestra "Desde", "Precio del boleto", "Planta alta", "Planta baja", "Seguro para menores" y "Hasta"

#### Scenario: Sin clases en el catálogo
- **GIVEN** el catálogo de clases vacío
- **WHEN** un usuario con el permiso abre la pestaña Venta
- **THEN** la grilla se ve como antes, sin columnas de clase

### Requirement: Validación de los montos del precio fijo
Con "Precio fijo activo" prendido, cada período SHALL tener "Desde", "Precio del boleto" y "Seguro para menores" obligatorios. El precio de una clase es opcional, salvo lo que exige la validación de clases en uso. Dos períodos MUST NOT tener el mismo "Desde". Los montos MUST ser números enteros, sin centavos: el precio del boleto y el de cada clase entre 1 y 999.999, y el seguro entre 0 y 999.999. Un valor con decimales MUST rechazarse en lugar de redondearse. Con el interruptor apagado, los períodos MUST NOT validarse ni modificarse al guardar.

#### Scenario: Prender sin montos
- **WHEN** el usuario prende "Precio fijo activo", carga un período desde hoy sin el precio del boleto y guarda
- **THEN** el campo muestra un mensaje en español que pide el precio del boleto y no se guarda ningún parámetro

#### Scenario: Período sin fecha
- **WHEN** el usuario carga un período con montos pero sin "Desde" y guarda
- **THEN** el campo muestra un mensaje en español que pide la fecha y no se guarda ningún parámetro

#### Scenario: Fecha repetida
- **WHEN** el usuario carga dos períodos desde el 02/12/2026 y guarda
- **THEN** la grilla muestra "Hay más de un período que empieza el mismo día." y no se guarda ningún parámetro

#### Scenario: Precio en cero
- **WHEN** el usuario carga 0 como precio del boleto de un período y guarda
- **THEN** el campo muestra que el precio debe ser de al menos $1 y no se guarda ningún parámetro

#### Scenario: Seguro en cero
- **WHEN** el usuario carga un período desde hoy con 5000 como precio del boleto y 0 como seguro, y guarda
- **THEN** se guarda y la venta no suma seguro al viajar con menor

#### Scenario: Monto con centavos
- **WHEN** el usuario carga 5000,50 como precio del boleto de un período y guarda
- **THEN** el campo muestra que el precio debe ser un número entero y no se guarda ningún parámetro

#### Scenario: Monto fuera de rango
- **WHEN** el usuario carga 1000000 como seguro de un período y guarda
- **THEN** el campo muestra que el máximo es $999.999 y no se guarda ningún parámetro

#### Scenario: Apagado no valida
- **GIVEN** el precio fijo prendido con un período vigente
- **WHEN** el usuario apaga el interruptor y guarda
- **THEN** se guarda y los períodos siguen como estaban

#### Scenario: Precio de clase con centavos
- **WHEN** el usuario carga 18000,50 como precio de "Planta baja" en un período y guarda
- **THEN** el campo muestra que el precio debe ser un número entero y no se guarda ningún parámetro

## ADDED Requirements

### Requirement: Precio obligatorio para las clases en uso
Con "Precio fijo activo" prendido, al guardar SHALL exigirse precio en el período vigente y en todos los futuros para cada clase asignada a algún asiento activo. Los períodos pasados MUST NOT exigirlo. Una clase del catálogo sin asientos puede quedar sin precio.

#### Scenario: Clase en uso sin precio en el vigente
- **GIVEN** la clase "Planta baja" asignada a asientos activos
- **WHEN** el usuario deja vacío "Planta baja" en el período vigente y guarda
- **THEN** el campo muestra "Planta baja está asignada a asientos: cargá su precio." y no se guarda ningún parámetro

#### Scenario: Clase en uso sin precio en un período futuro
- **GIVEN** la clase "Planta baja" asignada a asientos activos
- **WHEN** el usuario carga un período futuro sin precio de "Planta baja" y guarda
- **THEN** el campo de ese período muestra el mismo mensaje y no se guarda ningún parámetro

#### Scenario: Período pasado sin precio de clase
- **GIVEN** la clase "Planta baja" asignada a asientos activos y un período pasado sin su precio
- **WHEN** el usuario guarda con "Planta baja" cargada en el período vigente
- **THEN** se guarda y el período pasado sigue sin ese precio

#### Scenario: Clase sin asientos
- **GIVEN** la clase "Cama" en el catálogo sin asientos asignados
- **WHEN** el usuario guarda sin precio de "Cama"
- **THEN** se guarda normalmente

### Requirement: Períodos existentes al agregar las clases
Al actualizar el sistema, los períodos de precio existentes SHALL conservar su "Desde", su "Precio del boleto" y su "Seguro para menores", sin precio de clases. La venta MUST cobrar los mismos montos que antes mientras ningún asiento tenga clase.

#### Scenario: Actualización con precio fijo prendido
- **GIVEN** el precio fijo prendido con un período desde el 20/11/2026 con boleto 16000 y seguro 6000
- **WHEN** se actualiza el sistema
- **THEN** el período sigue con boleto 16000 y seguro 6000, y la venta sigue cobrando 16000

### Requirement: Período con clases borradas
Si se borra una clase del catálogo, los períodos SHALL dejar de mostrar su columna al abrir la página, y al guardar MUST dejar de guardar su precio. Los boletos vendidos con esa clase MUST conservar su precio registrado.

#### Scenario: Borrar una clase sin asientos
- **GIVEN** períodos con precio para "Cama" y la clase "Cama" borrada del catálogo
- **WHEN** un usuario abre la pestaña Venta y guarda
- **THEN** la grilla no muestra "Cama" y los boletos vendidos en "Cama" siguen con su precio
