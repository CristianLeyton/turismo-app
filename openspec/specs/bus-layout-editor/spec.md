# bus-layout-editor Specification

## Purpose

Permite a quien administra los colectivos diseñar desde el panel la grilla de asientos y zonas de cada colectivo, sin poner en riesgo los boletos ya vendidos.

## Requirements

### Requirement: Modo de edición "Mover"
El editor de layout SHALL ofrecer un modo de edición "Mover", además de "Asientos" y "Zonas". En modo "Mover", un clic en un asiento SHALL marcarlo como seleccionado y resaltarlo, sin agregar ni quitar asientos.

#### Scenario: Seleccionar un asiento
- **WHEN** el usuario está en modo "Mover" y hace clic en un asiento
- **THEN** el asiento queda resaltado como seleccionado
- **AND** no se agrega ni se quita ningún asiento

#### Scenario: El modo "Asientos" no cambia
- **WHEN** el usuario está en modo "Asientos" y hace clic en un asiento sin boletos
- **THEN** el asiento se quita del layout, como hasta ahora

### Requirement: Mover un asiento a una celda vacía
Con un asiento seleccionado en modo "Mover", un clic en una celda vacía del mismo piso SHALL ubicar el asiento en esa celda y liberar la anterior.

#### Scenario: Mover a celda libre
- **WHEN** el asiento 12 está seleccionado en la fila 2, columna 0, y el usuario hace clic en la celda vacía de la fila 5, columna 3
- **THEN** el asiento 12 aparece en la fila 5, columna 3
- **AND** la fila 2, columna 0 queda vacía
- **AND** ningún asiento queda seleccionado

### Requirement: Intercambiar dos asientos
Con un asiento seleccionado en modo "Mover", un clic en otro asiento del mismo piso SHALL intercambiar las ubicaciones de ambos asientos.

#### Scenario: Intercambio
- **WHEN** el asiento 12 (fila 2, columna 0) está seleccionado y el usuario hace clic en el asiento 30 (fila 7, columna 3)
- **THEN** el asiento 12 queda en la fila 7, columna 3
- **AND** el asiento 30 queda en la fila 2, columna 0
- **AND** ningún asiento queda seleccionado

### Requirement: No se puede mover un asiento sobre una zona
Un asiento MUST NOT ubicarse en una celda ocupada por una zona. El intento SHALL dejar el layout sin cambios y mostrar un aviso.

#### Scenario: Destino dentro de una zona
- **WHEN** hay un asiento seleccionado y el usuario hace clic en una celda de la zona "BAÑO"
- **THEN** el asiento no cambia de ubicación
- **AND** se muestra un aviso indicando que la celda está ocupada por una zona

### Requirement: Cancelar la selección
La selección de un asiento en modo "Mover" SHALL cancelarse sin cambios cuando el usuario vuelve a hacer clic en el asiento seleccionado, presiona Esc, cambia de modo o cambia de piso.

#### Scenario: Cancelar con Esc
- **WHEN** hay un asiento seleccionado y el usuario presiona Esc
- **THEN** el asiento deja de estar seleccionado y el layout no cambia

#### Scenario: Cambiar de piso
- **WHEN** hay un asiento seleccionado en la planta baja y el usuario cambia a la planta alta
- **THEN** el asiento deja de estar seleccionado y conserva su ubicación

### Requirement: Mover conserva la identidad del asiento
Mover o intercambiar un asiento SHALL cambiar solo su fila y columna. El asiento MUST conservar su número, tipo, estado activo/inactivo y todos sus boletos, incluidos los asientos con boletos vendidos y los inactivos.

#### Scenario: Mover un asiento vendido
- **GIVEN** el asiento 12 tiene un boleto vendido
- **WHEN** el usuario lo mueve a otra celda y guarda el layout
- **THEN** el layout se guarda sin errores
- **AND** el boleto sigue asignado al mismo asiento, con el número 12
- **AND** el asiento aparece en la nueva ubicación

#### Scenario: Mover un asiento inactivo
- **WHEN** el usuario mueve un asiento inactivo y guarda
- **THEN** el asiento queda en la nueva ubicación y sigue inactivo

### Requirement: El movimiento es un borrador hasta guardar
Los movimientos e intercambios SHALL aplicarse solo al guardar el layout. "Descartar cambios" SHALL devolver todos los asientos a su última ubicación guardada.

#### Scenario: Descartar un movimiento
- **WHEN** el usuario mueve un asiento y luego presiona "Descartar cambios"
- **THEN** el asiento vuelve a su ubicación guardada

#### Scenario: Recargar sin guardar
- **WHEN** el usuario mueve un asiento y sale de la pantalla sin guardar
- **THEN** la ubicación guardada del asiento no cambia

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
