# Spec Delta

## ADDED Requirements

### Requirement: Permiso para cambiar horas de una fecha
Solo quien tenga el permiso "Cambiar horas de una fecha" SHALL ver la sección Horas especiales y cargar, editar o deshacer horas. Ningún rol MUST traerlo por defecto, salvo Super Administrador.

#### Scenario: Usuario sin permiso
- **WHEN** un vendedor o un administrador con los permisos por defecto abre Configuración o la dirección de la sección
- **THEN** no ve la sección y el acceso directo se rechaza

#### Scenario: Permiso otorgado a un rol
- **GIVEN** el Super Administrador otorgó el permiso al rol Administrador
- **WHEN** un administrador entra a Destinos
- **THEN** ve Horas especiales y puede cargar horas, aunque no tenga permiso para editar rutas ni horarios

### Requirement: Listado de fechas con horas especiales
La sección SHALL mostrar una fila por fecha y servicio con la salida y la llegada habituales y las de ese día. Por defecto MUST mostrar solo las fechas de hoy en adelante, de la más próxima a la más lejana.

#### Scenario: Dos servicios en la misma fecha
- **GIVEN** el 31/12/2026 tienen horas especiales "Salta - Tartagal" y "Salta - Orán"
- **WHEN** se abre la sección
- **THEN** aparecen dos filas, una por servicio, y no una por parada

#### Scenario: Fecha pasada
- **GIVEN** una carga de una fecha anterior a hoy
- **WHEN** se quita el filtro de próximas
- **THEN** se puede consultar, pero no editar ni deshacer

#### Scenario: Carga hecha por comando
- **WHEN** las horas se cargaron con el comando
- **THEN** aparecen en el listado y se pueden editar o deshacer igual que las cargadas en la pantalla

### Requirement: Carga desde el panel
Al elegir fecha y servicio, el formulario SHALL mostrar todas las paradas con su hora habitual y la de ese día, y permitir corregir cada parada. Al cambiar la salida, las demás paradas MUST moverse el mismo lapso conservando las correcciones ya hechas, salvo que el usuario elija cambiar solo la salida. Si alguna cambiaría de día, no se mueve ninguna y se avisa. Solo se ofrecen servicios activos.

#### Scenario: Adelantar todo y corregir una parada
- **GIVEN** las horas habituales son Salta 16:30, Güemes 17:20 y Pichanal 21:10
- **WHEN** el usuario pone la salida de Salta a las 14:00, corrige Güemes a 14:45 y guarda para el 31/12/2026
- **THEN** ese día quedan Salta 14:00, Güemes 14:45 y Pichanal 18:40, y los demás días no cambian

#### Scenario: Cambiar la salida después de corregir una parada
- **GIVEN** Salta quedó 14:00 y Güemes se corrigió a 14:45
- **WHEN** el usuario cambia la salida a 14:30
- **THEN** Güemes queda 15:15 y las demás también se mueven 30 minutos

#### Scenario: Cambiar solo la salida
- **WHEN** el usuario desactiva "mover también las demás paradas"
- **THEN** solo cambia la salida y las demás vuelven a la hora que tenían al abrir

#### Scenario: Día sin servicio
- **WHEN** el usuario elige una fecha sin servicio según el calendario
- **THEN** ve un aviso para que revise la fecha, y puede guardar igual

#### Scenario: Servicio que ya tenía horas ese día
- **GIVEN** "Salta - Tartagal" ya tiene horas especiales el 31/12/2026
- **WHEN** el usuario elige esa fecha y ese servicio en una carga nueva
- **THEN** ve las horas ya cargadas y un aviso de que las va a reemplazar

### Requirement: Paradas sin cambios
Al guardar desde el panel, una parada cuya hora no cambió SHALL conservar la habitual, sin quedar como especial. Si ninguna parada cambia, la carga MUST rechazarse con un mensaje.

#### Scenario: Cambia una sola parada
- **GIVEN** un servicio cuyos boletos muestran llegada 23:00
- **WHEN** se cambia solo la hora de Güemes y se guarda
- **THEN** solo Güemes tiene hora especial y la llegada del boleto sigue siendo 23:00

#### Scenario: Nada para guardar
- **WHEN** el usuario intenta guardar con todas las horas iguales a las habituales
- **THEN** no se guarda nada y se le indica que cambie alguna hora

### Requirement: Errores de carga en la pantalla
La pantalla SHALL aplicar las mismas reglas que el comando: rechaza completa, sin guardar nada, una fecha pasada, horas que no avanzan de una parada a la siguiente o que cambian de día. El mensaje MUST nombrar la parada, mostrarse junto a ella y conservar lo que el usuario escribió.

#### Scenario: Horas fuera de orden
- **WHEN** el usuario pone Güemes a las 13:00 con la salida de Salta a las 14:00
- **THEN** no avanza, ve que Güemes tiene que ser posterior a Salta y las horas escritas siguen en el formulario

### Requirement: Revisión antes de guardar
Antes de guardar, el usuario SHALL ver las paradas que cambian, con la hora habitual y la nueva, y la cantidad de boletos vendidos para ese viaje. Nada MUST guardarse hasta que confirme.

#### Scenario: Viaje con boletos vendidos
- **GIVEN** hay 6 boletos vendidos para Salta - Tartagal el 31/12/2026
- **WHEN** el usuario llega a la revisión
- **THEN** ve las horas de antes y de después, y que hay 6 pasajeros a avisar porque el sistema no les avisa solo

#### Scenario: Cancelar en la revisión
- **WHEN** el usuario cierra la revisión sin confirmar
- **THEN** los viajes siguen con las horas que tenían

### Requirement: Pasajeros a avisar en el panel
Para cada fecha y servicio cargados, el panel SHALL listar los pasajeros con boleto vigente: boleto, nombre, teléfono, parada y hora nueva de subida, y vendedor. La lista MUST reflejar los boletos del momento en que se abre.

#### Scenario: Pasajero sin teléfono
- **GIVEN** un pasajero sin teléfono cargado
- **WHEN** se abre la lista
- **THEN** se indica que falta el teléfono y se ve quién le vendió

#### Scenario: Sin boletos
- **WHEN** se abre la lista de un viaje sin boletos vigentes
- **THEN** se informa que no hay pasajeros a avisar

### Requirement: Volver a las horas habituales desde el panel
El usuario SHALL poder deshacer las horas de una fecha y un servicio, con una confirmación que indique cuántos boletos vendidos vuelven a mostrar la hora habitual.

#### Scenario: Deshacer un servicio
- **GIVEN** "Salta - Tartagal" y "Salta - Orán" tienen horas especiales el 31/12/2026
- **WHEN** el usuario confirma volver a las habituales en "Salta - Tartagal"
- **THEN** ese servicio sale del listado y vuelve a 16:30, y "Salta - Orán" conserva las especiales
