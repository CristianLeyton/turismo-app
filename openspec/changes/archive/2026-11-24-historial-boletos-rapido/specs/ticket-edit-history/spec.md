# Spec Delta

## ADDED Requirements

### Requirement: Conversión de precio solo junto a otra edición
La edición de "Precio" que registró el reparto automático de precios SHALL mostrarse en el historial de un boleto, en "Ver boleto" y en el detalle del Historial, solo cuando ese boleto tiene además al menos otra edición visible, propia o compartida desde su ida o su vuelta. Sin otra edición, la conversión MUST NOT mostrarse, aunque el boleto aparezca en el Historial por estar eliminado o reprogramado.

#### Scenario: Solo la conversión
- **GIVEN** un boleto cuya única edición es la del reparto automático de precios
- **WHEN** un usuario abre "Ver boleto"
- **THEN** no se muestra el historial de ediciones ni la conversión

#### Scenario: Conversión y corrección de DNI
- **GIVEN** un boleto con la edición del reparto automático y una corrección de DNI posterior
- **WHEN** un usuario abre el detalle del boleto en el Historial
- **THEN** el historial muestra las dos ediciones

#### Scenario: Conversión y nombre corregido desde la vuelta
- **GIVEN** un boleto de ida con la edición del reparto automático y su vuelta con una corrección de nombre hecha desde la vuelta
- **WHEN** un usuario abre "Ver boleto" de la ida
- **THEN** el historial de la ida muestra la corrección de nombre y la conversión

#### Scenario: Boleto eliminado con solo la conversión
- **GIVEN** un boleto eliminado cuya única edición es la del reparto automático
- **WHEN** un usuario abre su detalle en el Historial
- **THEN** el detalle muestra la eliminación y no muestra la conversión

### Requirement: Cómo se reconoce la conversión de precio
Una edición SHALL contar como conversión de precio solo si es un cambio de "Precio" con el motivo exacto del reparto automático ("Reparto automático: el precio del pasaje de ida y vuelta se repartió entre la ida y la vuelta."). El usuario que figura en la edición MUST NOT usarse para reconocerla: un cambio de precio con otro motivo, hecho por el mismo usuario, MUST contar como edición real.

#### Scenario: Cambio de precio del Super Administrador
- **GIVEN** un boleto con un cambio de precio hecho por el Super Administrador con el motivo "Prueba seguro guardado"
- **WHEN** un usuario abre el Historial
- **THEN** el boleto aparece como "Editado" y el cambio se ve en su detalle

### Requirement: La conversión sola no cuenta en la Auditoría
Un boleto cuya única edición visible es la conversión de precio MUST NOT aparecer en la Auditoría por esa edición: no cuenta como "Editado" en la lista, en el estado ni en el filtro de estado "Editados", ni en "Vendedores" del filtro "Realizado por".

#### Scenario: Boleto solo convertido
- **GIVEN** un boleto no eliminado ni reprogramado cuya única edición es la conversión de precio
- **WHEN** un usuario abre el Historial sin filtros
- **THEN** el boleto no aparece

#### Scenario: Reprogramado y convertido
- **GIVEN** un boleto reprogramado cuya única edición es la conversión de precio
- **WHEN** un usuario abre el Historial
- **THEN** el boleto aparece con el estado "Reprogramado", sin "Editado"

### Requirement: La conversión en los filtros de ediciones
Los filtros "Campo cambiado", "Editado por" y "Fecha de edición" SHALL tener en cuenta la conversión de precio solo en los boletos donde se muestra. En un boleto sin otra edición, la conversión MUST NOT hacer que el boleto cumpla esos filtros.

#### Scenario: Filtro por Precio
- **GIVEN** un boleto con solo la conversión y otro con la conversión y una corrección de DNI
- **WHEN** el usuario elige "Precio" en "Campo cambiado"
- **THEN** la lista muestra el segundo boleto y no el primero

### Requirement: La conversión no cuenta para Última actividad
La fecha de la conversión de precio MUST NOT tenerse en cuenta para la columna "Última actividad" ni para su orden, aunque la conversión se muestre en el detalle. La última actividad SHALL salir de las eliminaciones, reprogramaciones y demás ediciones visibles.

#### Scenario: DNI corregido antes del reparto
- **GIVEN** un boleto con una corrección de DNI del 28/10/2026 y la conversión de precio del 31/10/2026
- **WHEN** un usuario abre el Historial
- **THEN** la "Última actividad" del boleto es el 28/10/2026
