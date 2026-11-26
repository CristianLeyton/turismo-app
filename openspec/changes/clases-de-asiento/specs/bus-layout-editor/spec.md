# Spec Delta

## ADDED Requirements

### Requirement: Modo de edición "Clase"
El editor de layout SHALL ofrecer un modo "Clase", además de "Asientos", "Zonas" y "Mover", con un selector de la clase a pintar: las clases del catálogo y "Normal". En modo "Clase", un clic en un asiento MUST asignarle la clase elegida sin agregar, quitar ni mover asientos. Cada asiento MUST mostrar el color de su clase en todos los modos.

#### Scenario: Pintar un asiento
- **GIVEN** el modo "Clase" con "Planta baja" elegida
- **WHEN** el usuario hace clic en el asiento 14
- **THEN** el asiento 14 pasa a "Planta baja" y se ve con su color

#### Scenario: Volver a Normal
- **GIVEN** el asiento 14 en "Planta baja" y el modo "Clase" con "Normal" elegida
- **WHEN** el usuario hace clic en el asiento 14
- **THEN** el asiento 14 queda sin clase

#### Scenario: Catálogo vacío
- **GIVEN** el catálogo de clases vacío
- **WHEN** el usuario abre el editor
- **THEN** el modo "Clase" avisa que no hay clases y enlaza al listado "Clases de asiento"

### Requirement: Pintar todo el piso
En modo "Clase", la acción "Aplicar a todo el piso" SHALL asignar la clase elegida a todos los asientos del piso que se está viendo, sin tocar los del otro piso.

#### Scenario: Colectivo de dos pisos
- **GIVEN** un colectivo de dos pisos, viendo el piso 2, con "Planta alta" elegida
- **WHEN** el usuario toca "Aplicar a todo el piso"
- **THEN** todos los asientos del piso 2 pasan a "Planta alta" y los del piso 1 no cambian

### Requirement: La clase es un borrador hasta guardar
Los cambios de clase SHALL aplicarse recién al guardar el layout, igual que los demás cambios del editor. Cambiar la clase de un asiento con boletos vendidos MUST estar permitido y MUST NOT cambiar el precio ni la clase registrados de esos boletos.

#### Scenario: Salir sin guardar
- **WHEN** el usuario pinta asientos en modo "Clase" y sale sin guardar
- **THEN** los asientos conservan la clase que tenían

#### Scenario: Asiento con boletos vendidos
- **GIVEN** el asiento 14 "Normal" con un boleto vendido a 16000 que registró "Normal"
- **WHEN** el usuario lo pasa a "Planta baja" y guarda
- **THEN** el asiento queda "Planta baja" y el boleto sigue valiendo 16000 con la clase "Normal"

### Requirement: Clase sin precio al guardar
Con el precio fijo prendido, si al guardar el layout queda asignada a algún asiento activo una clase sin precio en el período vigente o en uno futuro, el editor MUST NOT guardar ningún cambio del layout y SHALL avisar "Cama no tiene precio cargado. Cargalo en Parámetros antes de asignarla a asientos." Los cambios quedan en el borrador para que el usuario los corrija. Con el precio fijo apagado, el layout se guarda sin esta validación.

#### Scenario: Clase nueva sin precio
- **GIVEN** el precio fijo prendido y la clase "Cama" sin precio en ningún período
- **WHEN** el usuario pinta asientos con "Cama" y guarda
- **THEN** el layout no se guarda, aparece el aviso con "Cama" y los asientos pintados siguen en el borrador

#### Scenario: Precio cargado antes de pintar
- **GIVEN** el precio fijo prendido y la clase "Planta baja" con precio en el período vigente y en los futuros
- **WHEN** el usuario pinta asientos con "Planta baja" y guarda
- **THEN** el layout se guarda

#### Scenario: Precio fijo apagado
- **GIVEN** el precio fijo apagado y la clase "Cama" sin precio
- **WHEN** el usuario pinta asientos con "Cama" y guarda
- **THEN** el layout se guarda

#### Scenario: Volver a Normal
- **GIVEN** el precio fijo prendido y asientos "Cama" ya guardados sin precio (por ejemplo, cargados por fuera del editor)
- **WHEN** el usuario los pasa a "Normal" y guarda
- **THEN** el layout se guarda
