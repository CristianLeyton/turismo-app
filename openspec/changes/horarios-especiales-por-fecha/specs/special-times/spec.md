# Spec Delta

## Purpose

Permite que un servicio salga a otra hora en una fecha puntual, por ejemplo un feriado, sin cambiar las horas habituales ni los viajes de los demás días.

## ADDED Requirements

### Requirement: Hora especial de una parada
Un horario SHALL poder tener, en una fecha, una hora especial para cada parada de su recorrido. Ese día la hora especial reemplaza a la habitual, tanto para subir como para bajar en la parada. Una parada sin hora especial conserva la habitual.

#### Scenario: Fecha con horas especiales
- **GIVEN** "Salta - Tartagal" sale habitualmente de Salta 16:30 y el 31/12/2026 tiene hora especial 14:00 en Salta y 14:45 en Güemes
- **WHEN** se consulta un viaje de ese horario del 31/12/2026
- **THEN** sale de Salta a las 14:00 y de Güemes a las 14:45

#### Scenario: Otra fecha del mismo horario
- **GIVEN** el 31/12/2026 tiene horas especiales en "Salta - Tartagal"
- **WHEN** se consulta un viaje de ese horario del 30/12/2026
- **THEN** sale de Salta a las 16:30

#### Scenario: Otro horario de la misma fecha
- **GIVEN** el 31/12/2026 tiene horas especiales solo en "Salta - Tartagal"
- **WHEN** se consulta un viaje de la Línea 3 del 31/12/2026
- **THEN** conserva sus horas habituales

#### Scenario: Parada sin hora especial
- **GIVEN** una fecha tiene hora especial en Salta y no en Pichanal
- **WHEN** se consulta la hora de Pichanal en esa fecha
- **THEN** es la hora habitual de Pichanal

### Requirement: Salida y llegada generales del servicio
En una fecha con horas especiales, la salida general del servicio SHALL ser la hora especial de la primera parada y la llegada general la de la última, cuando las tienen.

#### Scenario: Listado de viajes
- **GIVEN** el 31/12/2026 "Salta - Tartagal" tiene hora especial 14:00 en Salta y 21:00 en Tartagal
- **WHEN** un usuario abre el listado de viajes
- **THEN** ese viaje muestra "14:00 - 21:00" y los de otras fechas, el horario habitual

### Requirement: Horas especiales en los boletos
Toda presentación de un boleto SHALL mostrar las horas especiales de la fecha de su viaje, también si se vendió antes de cargarlas. Cargarlas MUST NOT modificar el boleto ni su historial.

#### Scenario: Boleto vendido antes del cambio
- **GIVEN** un boleto Salta - Tartagal del 31/12/2026 vendido cuando la salida era 16:30
- **WHEN** se cargan las horas especiales y alguien abre el boleto en el panel, en el link o en el PDF
- **THEN** ve salida 14:00 y llegada 21:00

#### Scenario: Ida y vuelta en fechas distintas
- **GIVEN** un ida y vuelta con la ida el 31/12/2026, que tiene horas especiales, y la vuelta el 04/01/2027
- **WHEN** alguien abre el boleto
- **THEN** la ida muestra las horas especiales y la vuelta las habituales

#### Scenario: Lista de pasajeros
- **WHEN** un usuario abre o exporta la lista de pasajeros de un viaje con horas especiales
- **THEN** el encabezado y las horas de cada pasajero son las especiales

### Requirement: Horas especiales en la elección de viaje
Los selectores de horario de la venta, la reprogramación y el panel de clientes SHALL mostrar las horas de la fecha elegida, y el resumen de la venta MUST coincidir con el boleto emitido.

#### Scenario: Venta para la fecha especial
- **WHEN** un vendedor elige Salta - Tartagal para el 31/12/2026
- **THEN** el selector ofrece el horario con "14:00 - 21:00", y el resumen y el boleto emitido muestran salida 14:00

#### Scenario: Vuelta el mismo día
- **GIVEN** el 31/12/2026 la ida llega a la mañana y la vuelta tiene salida especial 14:00
- **WHEN** el vendedor elige la vuelta para el mismo día
- **THEN** la vuelta se compara con la ida usando las horas de esa fecha

### Requirement: Límites de tiempo con la hora especial
El cierre de ventas, el aviso de salida ya pasada y la anticipación mínima de los clientes SHALL calcularse con las horas especiales de la fecha del viaje.

#### Scenario: Cierre de ventas
- **GIVEN** la venta cierra a la hora de la salida y el 31/12/2026 Salta tiene hora especial 14:00 en lugar de 16:30
- **WHEN** un vendedor sin permiso para vender fuera de término intenta vender desde Salta el 31/12/2026 a las 15:00
- **THEN** el horario no se ofrece y la venta se rechaza

#### Scenario: Anticipación mínima
- **GIVEN** la anticipación mínima es de 24 horas
- **WHEN** un cliente busca a las 15:00 del 30/12/2026 un viaje para el 31/12/2026 con salida especial 14:00
- **THEN** ese horario no se ofrece

### Requirement: Carga de horas especiales
Un administrador del sistema SHALL poder cargar por comando las horas de un horario en una fecha, corriendo todas las paradas un mismo lapso y fijando la hora de paradas puntuales. Volver a cargar la misma fecha y horario MUST reemplazar las horas anteriores.

#### Scenario: Correr el recorrido y fijar una parada
- **GIVEN** las horas habituales son Salta 16:30, Güemes 17:20 y Pichanal 21:10
- **WHEN** se adelanta el recorrido 150 minutos el 31/12/2026 y se fija Güemes 14:45
- **THEN** ese día quedan Salta 14:00, Güemes 14:45 y Pichanal 18:40

#### Scenario: Cargar dos veces
- **WHEN** se repite la misma carga
- **THEN** las horas quedan iguales, sin correrse otra vez

#### Scenario: Pasajeros a avisar
- **WHEN** se cargan o simulan horas especiales de una fecha con boletos vendidos
- **THEN** se informan las horas de antes y de después de cada parada, y los pasajeros con su teléfono, parada de subida y hora nueva

### Requirement: Validación de la carga
La carga SHALL rechazarse completa, sin guardar nada, si la fecha es anterior a hoy, el horario no existe, una parada no es del recorrido, las horas no avanzan de una parada a la siguiente o alguna hora cambia de día.

#### Scenario: Cruce de medianoche
- **GIVEN** un horario sale habitualmente a las 00:05
- **WHEN** se intenta adelantarlo 60 minutos
- **THEN** se rechaza con un mensaje que explica que la salida pasaría al día anterior

#### Scenario: Horas fuera de orden
- **WHEN** se fija en Güemes una hora anterior a la de Salta, que es la parada previa
- **THEN** se rechaza y no se guarda ninguna hora

#### Scenario: Parada ajena al recorrido
- **WHEN** se fija la hora de una parada que el recorrido no tiene
- **THEN** se rechaza y el mensaje nombra la parada

### Requirement: Simular y deshacer
La carga SHALL poder simularse sin guardar nada y deshacerse. Al deshacer, la fecha MUST volver a las horas habituales.

#### Scenario: Simulación
- **WHEN** se simula la carga del 31/12/2026
- **THEN** se ve el resultado y los viajes siguen con las horas que tenían

#### Scenario: Deshacer
- **GIVEN** "Salta - Tartagal" y "Salta - Orán" tienen horas especiales el 31/12/2026
- **WHEN** se deshacen las de "Salta - Tartagal"
- **THEN** ese horario vuelve a las habituales y "Salta - Orán" conserva las especiales
