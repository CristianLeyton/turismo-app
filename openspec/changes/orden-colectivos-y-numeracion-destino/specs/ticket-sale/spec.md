# Spec Delta

## MODIFIED Requirements

### Requirement: Colectivo obligatorio
Toda venta MUST tener un colectivo seleccionado, también cuando algún tramo se vende sin fecha. El selector de colectivo MUST listar los colectivos regulares, es decir, sin incluir los de refuerzo de una línea, y los colectivos sin línea. MUST ordenarlos por fecha de creación, del más viejo al más nuevo, y por defecto se preselecciona el primero. Cambiar el colectivo reinicia origen, destino, horario, viaje e ida y vuelta. El colectivo del boleto MUST ser el del horario elegido, que puede ser un colectivo de refuerzo de la línea del colectivo seleccionado.

#### Scenario: Emisión sin colectivo
- **WHEN** llega una emisión sin colectivo, aunque los tramos vayan sin fecha
- **THEN** la venta se rechaza con "Seleccione el colectivo antes de completar la venta." y no se crea nada

#### Scenario: Selector sin refuerzos
- **WHEN** el vendedor abre el selector de colectivo y la línea tiene un regular y un refuerzo
- **THEN** el selector no muestra el refuerzo

#### Scenario: Colectivo nuevo al final
- **GIVEN** existen "Interno 500" y, creado después, "Interno 300"
- **WHEN** el vendedor abre una venta nueva
- **THEN** el selector lista "Interno 500" y después "Interno 300", con "Interno 500" preseleccionado

### Requirement: Selectores de origen y destino detallados
Con el parámetro "Selectores de origen y destino detallados" prendido, Origen y Destino SHALL ser selects con buscador cuando tienen más de 10 opciones, y mostrar cada parada con su posición en la ruta ("3 · Tolosa"), contando solo las paradas no eliminadas. Los destinos MUST agruparse por sentido, con el encabezado "Hacia" y la última parada de la ruta. En Destino el umbral MUST contar las paradas de todos los grupos, no la cantidad de grupos.

#### Scenario: Destino agrupado por sentido
- **GIVEN** el parámetro prendido y una línea con las rutas Orán → Pichanal → Salta y Salta → Pichanal → Orán
- **WHEN** el vendedor elige "Pichanal" como origen y abre Destino
- **THEN** ve el grupo "Hacia Salta" con "3 · Salta" y el grupo "Hacia Orán" con "3 · Orán"

#### Scenario: Buscador con muchas paradas
- **GIVEN** el parámetro prendido y un colectivo cuyas rutas tienen 12 paradas distintas
- **WHEN** el vendedor abre Origen
- **THEN** el select ofrece un buscador

#### Scenario: Sin buscador con pocas paradas
- **GIVEN** el parámetro prendido y un colectivo cuyas rutas tienen 5 paradas distintas
- **WHEN** el vendedor abre Origen
- **THEN** el select no ofrece buscador

#### Scenario: Buscador en Destino con muchas paradas
- **GIVEN** el parámetro prendido y una ruta de 12 paradas
- **WHEN** el vendedor elige la primera parada como origen y abre Destino
- **THEN** el select ofrece un buscador, aunque las 11 paradas estén en un solo grupo

#### Scenario: Destino suma las paradas de los dos sentidos
- **GIVEN** el parámetro prendido y un origen con 6 destinos en un sentido y 5 en el otro
- **WHEN** el vendedor abre Destino
- **THEN** el select ofrece un buscador

#### Scenario: Destino sin buscador con pocas paradas
- **GIVEN** el parámetro prendido y un origen con 5 destinos en cada sentido
- **WHEN** el vendedor abre Destino
- **THEN** el select no ofrece buscador

#### Scenario: Ruta con una parada eliminada en el medio
- **GIVEN** el parámetro prendido y una ruta Orán → Pichanal → Güemes → Salta a la que se le eliminó Pichanal
- **WHEN** el vendedor elige "Orán" como origen y abre Destino
- **THEN** ve "2 · Güemes" y "3 · Salta", sin saltos en la numeración
