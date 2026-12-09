# service-days Specification

## Purpose

Define en qué fechas hay servicio de colectivos, para que solo se asignen viajes en días con servicio. La regla se configura una vez y se aplica igual en la venta, la reprogramación, el panel de clientes y la creación de viajes.

## Requirements

### Requirement: Fecha con servicio
Una fecha SHALL tener servicio para una ruta cuando su día de la semana está configurado con servicio, salvo que exista una excepción para esa fecha que aplique a esa ruta, que manda sobre el día de la semana. Una excepción sin rutas elegidas aplica a todas las rutas; una excepción con rutas elegidas aplica solo a esas. Una excepción "con servicio" habilita la fecha y una excepción "sin servicio" la bloquea.

#### Scenario: Día de la semana con servicio
- **WHEN** los lunes tienen servicio y no hay excepción para el lunes 16/11/2026
- **THEN** el 16/11/2026 tiene servicio en todas las rutas

#### Scenario: Excepción con servicio
- **WHEN** los domingos no tienen servicio y existe una excepción "con servicio" sin rutas elegidas para el domingo 13/09/2026
- **THEN** el 13/09/2026 tiene servicio en todas las rutas

#### Scenario: Excepción sin servicio
- **WHEN** los miércoles tienen servicio y existe una excepción "sin servicio" sin rutas elegidas para el miércoles 25/12/2026
- **THEN** el 25/12/2026 no tiene servicio en ninguna ruta

#### Scenario: Excepción sin servicio para una ruta
- **WHEN** los viernes tienen servicio y existe una excepción "sin servicio" para el viernes 25/12/2026 con la ruta "Salta - Tartagal" elegida
- **THEN** el 25/12/2026 no tiene servicio en "Salta - Tartagal" y sí tiene servicio en "Tartagal - Salta"

#### Scenario: Excepción con servicio para una ruta
- **WHEN** los domingos no tienen servicio y existe una excepción "con servicio" para el domingo 20/12/2026 con la ruta "Tartagal - Salta" elegida
- **THEN** el 20/12/2026 tiene servicio en "Tartagal - Salta" y no tiene servicio en "Salta - Tartagal"

### Requirement: Configuración de días de servicio
Un usuario con el permiso "Configurar calendario de servicio" SHALL poder elegir qué días de la semana tienen servicio y administrar las excepciones por fecha (fecha, con o sin servicio, rutas opcionales y motivo opcional). Al menos un día de la semana MUST tener servicio. Cada fecha MUST tener como máximo una excepción y MUST NOT ser anterior a hoy. Una excepción sin rutas aplica a todas. Al guardar, las excepciones vencidas se eliminan; sin el permiso, guardar MUST NOT modificar el calendario. Los cambios rigen desde que se guardan.

#### Scenario: Agregar un feriado
- **WHEN** el administrador con el permiso de calendario agrega la excepción 25/12/2026 "sin servicio" con motivo "Navidad", sin elegir rutas, y guarda
- **THEN** el 25/12/2026 deja de tener servicio en todas las rutas

#### Scenario: Bloquear un solo sentido
- **WHEN** el administrador con el permiso de calendario agrega la excepción 24/12/2026 "sin servicio" con la ruta "Salta - Tartagal" elegida y guarda
- **THEN** el 24/12/2026 deja de tener servicio en "Salta - Tartagal" y "Tartagal - Salta" sigue con servicio ese día

#### Scenario: Excepciones guardadas antes del cambio
- **GIVEN** hay guardada una excepción "sin servicio" para el 25/12/2026 de antes de que existieran las rutas en las excepciones
- **WHEN** se consulta el servicio del 25/12/2026
- **THEN** la excepción aplica a todas las rutas y, al abrir la configuración, aparece sin rutas elegidas

#### Scenario: Fecha repetida
- **WHEN** el administrador con el permiso de calendario intenta guardar dos excepciones para la misma fecha, aunque tengan rutas distintas
- **THEN** el guardado se rechaza con un error de validación y la configuración no cambia

#### Scenario: Ningún día de la semana
- **WHEN** el administrador con el permiso de calendario destilda todos los días de la semana y guarda
- **THEN** el campo muestra "Elegí al menos un día con servicio." y la configuración no cambia

#### Scenario: Excepción nueva con fecha pasada
- **WHEN** hoy es 04/11/2026 y el administrador con el permiso de calendario agrega una excepción para el 03/11/2026 y guarda
- **THEN** el campo de la fecha muestra un error que indica que no puede ser anterior a hoy y la configuración no cambia

#### Scenario: Excepción para hoy
- **WHEN** hoy es 04/11/2026 y el administrador con el permiso de calendario agrega una excepción "sin servicio" para el 04/11/2026 y guarda
- **THEN** la excepción se guarda y hoy deja de tener servicio

#### Scenario: Excepción vencida ya guardada
- **GIVEN** hay guardada una excepción para el 13/09/2026 y hoy es 04/11/2026
- **WHEN** el administrador con el permiso de calendario cambia cualquier parámetro y guarda
- **THEN** el guardado no falla por esa excepción, la excepción se elimina y la notificación de guardado informa que se quitó una excepción de una fecha que ya pasó

#### Scenario: Excepción vencida sin el permiso
- **GIVEN** hay guardada una excepción para el 13/09/2026 y hoy es 04/11/2026
- **WHEN** un usuario sin el permiso de calendario cambia las horas de venta y guarda
- **THEN** el guardado se completa, la excepción guardada no cambia y la notificación no menciona excepciones vencidas

### Requirement: Configuración inicial
Mientras nadie guarde una configuración de días de servicio, el sistema SHALL usar lunes a sábado con servicio, domingo sin servicio y una excepción "con servicio" para el 13/09/2026.

#### Scenario: Sistema recién actualizado
- **WHEN** todavía no se guardó ninguna configuración de días de servicio
- **THEN** los domingos no tienen servicio, salvo el 13/09/2026, y los demás días sí

### Requirement: Selectores de fecha de viaje
Los selectores que asignan la fecha de un viaje (ida y vuelta de la venta, ida y vuelta de la reprogramación, asignación de fecha del panel de clientes y creación de un viaje) MUST deshabilitar las fechas sin servicio para el tramo del selector, salvo para un usuario con el permiso para operar en días sin servicio, según el requisito correspondiente. La creación de un viaje evalúa la ruta elegida; los demás selectores evalúan el tramo de origen a destino que corresponde a esa fecha.

#### Scenario: Calendario de la venta
- **WHEN** un vendedor sin el permiso abre el calendario de ida y el 25/12/2026 no tiene servicio en ninguna ruta
- **THEN** el 25/12/2026 aparece deshabilitado

#### Scenario: Calendario de la venta con un sentido bloqueado
- **GIVEN** el 24/12/2026 no tiene servicio en "Salta - Tartagal" y sí en "Tartagal - Salta", y solo esas rutas hacen ese recorrido
- **WHEN** un vendedor sin el permiso vende ida y vuelta de Salta a Tartagal
- **THEN** en el calendario de ida el 24/12/2026 aparece deshabilitado y en el calendario de vuelta se puede elegir

#### Scenario: Calendario del panel de clientes
- **WHEN** un cliente abre el calendario para asignar fecha a su boleto
- **THEN** las fechas sin servicio para el tramo del boleto aparecen deshabilitadas

#### Scenario: Calendario de crear viaje
- **WHEN** un usuario sin el permiso elige la ruta "Salta - Tartagal" al crear un viaje y el 24/12/2026 no tiene servicio solo en esa ruta
- **THEN** el 24/12/2026 aparece deshabilitado

### Requirement: Validación en el servidor
Al emitir una venta, reprogramar un boleto, asignar fecha desde el panel de clientes o crear un viaje, el sistema MUST rechazar una fecha sin servicio para la ruta del viaje u horario elegido, aunque el pedido no haya pasado por el calendario, salvo que se aplique el permiso para operar en días sin servicio. El rechazo informa la fecha, que es un día sin servicio y, si la excepción es solo para algunas rutas, la ruta; y no crea ni modifica datos.

#### Scenario: Pedido con fecha sin servicio
- **WHEN** llega una emisión con fecha de ida 25/12/2026, que no tiene servicio en ninguna ruta, de un vendedor sin el permiso
- **THEN** la emisión se rechaza indicando que el 25/12/2026 es un día sin servicio, y no se crea la venta

#### Scenario: Pedido con un horario de una ruta bloqueada
- **WHEN** llega una emisión con fecha de ida 24/12/2026 y un horario de "Salta - Tartagal", que no tiene servicio ese día, de un vendedor sin el permiso
- **THEN** la emisión se rechaza indicando que el 24/12/2026 es un día sin servicio para "Salta - Tartagal", y no se crea la venta

#### Scenario: Vuelta en una ruta con servicio
- **WHEN** llega una emisión de ida el 23/12/2026 y vuelta el 24/12/2026 en "Tartagal - Salta", y solo "Salta - Tartagal" está sin servicio el 24/12/2026
- **THEN** la emisión se completa normalmente

### Requirement: Permiso para operar en días sin servicio
El sistema SHALL ofrecer el permiso `tickets.vender_dia_sin_servicio` ("Vender en días sin servicio"). Ningún rol lo trae por defecto y el superadmin lo tiene siempre. Quien lo tenga MUST poder elegir y confirmar fechas sin servicio en la venta, la reprogramación y la creación de viajes.

#### Scenario: Vendedor con permiso
- **WHEN** un vendedor con el permiso elige el 25/12/2026, que no tiene servicio, y emite la venta
- **THEN** la venta se emite normalmente

#### Scenario: Roles por defecto
- **WHEN** se sincronizan los permisos de los roles del sistema
- **THEN** ningún rol recibe `tickets.vender_dia_sin_servicio`

### Requirement: Aviso al elegir un día sin servicio
Cuando un usuario con el permiso elige una fecha sin servicio, el formulario SHALL mostrar un aviso junto al selector que indique que la fecha no tiene servicio, la ruta si la excepción es solo para algunas rutas y, si existe, el motivo de la excepción.

#### Scenario: Feriado con motivo
- **WHEN** un vendedor con el permiso elige el 25/12/2026, configurado "sin servicio" con motivo "Navidad" para todas las rutas
- **THEN** junto a la fecha ve un aviso de día sin servicio que menciona "Navidad"

#### Scenario: Ruta bloqueada con motivo
- **WHEN** un vendedor con el permiso elige el 24/12/2026 para ir de Salta a Tartagal y ese día "Salta - Tartagal" está "sin servicio" con motivo "Mantenimiento"
- **THEN** junto a la fecha ve un aviso de día sin servicio que menciona "Salta - Tartagal" y "Mantenimiento"

### Requirement: El panel de clientes nunca opera en días sin servicio
La asignación de fecha desde el panel de clientes MUST rechazar siempre las fechas sin servicio, aunque en el mismo navegador haya un usuario del panel de administración con el permiso.

#### Scenario: Cliente con administrador logueado
- **WHEN** un cliente asigna el 25/12/2026, que no tiene servicio, desde un navegador donde también hay una sesión de superadmin
- **THEN** la asignación se rechaza

### Requirement: Datos existentes en días sin servicio
Los boletos y viajes que ya tienen una fecha sin servicio MUST seguir siendo válidos: se pueden ver, editar, imprimir y dar de baja. La regla solo se evalúa en las operaciones que eligen una fecha (venta, reprogramación, asignación desde el panel de clientes y creación de viaje), aunque se elija la misma fecha que ya tenía el boleto.

#### Scenario: Boleto en un día que pasa a no tener servicio
- **WHEN** existe un boleto para el 25/12/2026 y después se configura esa fecha "sin servicio"
- **THEN** el boleto sigue vigente y se puede editar sin cambiar la fecha

#### Scenario: Reprogramar otro dato sin cambiar la fecha
- **WHEN** se reprograma un boleto del 25/12/2026, sin servicio, manteniendo la fecha pero cambiando de asiento, por alguien sin el permiso
- **THEN** la reprogramación se rechaza, porque se confirma una fecha sin servicio

### Requirement: Alcance de la regla
La regla de días de servicio MUST NOT aplicarse a los filtros por fecha de los listados, a las fechas de pago ni a la fecha de venta.

#### Scenario: Filtro del listado de boletos
- **WHEN** se filtra el listado de boletos por un domingo sin servicio
- **THEN** la fecha se puede elegir y el filtro funciona normalmente

### Requirement: Servicio de un tramo
Un tramo de origen a destino SHALL tener servicio en una fecha cuando al menos una de las rutas que lo recorren, de los colectivos que el selector permite, tiene servicio ese día. Si todavía no se eligió origen o destino, una fecha tiene servicio cuando al menos una ruta tiene servicio ese día.

#### Scenario: Dos rutas para el mismo tramo
- **GIVEN** las rutas "Salta - Tartagal (mañana)" y "Salta - Tartagal (noche)" recorren de Salta a Tartagal y el 24/12/2026 solo la primera está sin servicio
- **WHEN** un vendedor sin el permiso abre el calendario de ida de Salta a Tartagal
- **THEN** el 24/12/2026 se puede elegir

#### Scenario: Sin origen elegido
- **GIVEN** el 24/12/2026 solo "Salta - Tartagal" está sin servicio
- **WHEN** un vendedor sin el permiso abre el calendario de ida antes de elegir origen y destino
- **THEN** el 24/12/2026 se puede elegir

### Requirement: Horarios de rutas sin servicio
Los selectores de horario de la venta, la reprogramación y el panel de clientes MUST NOT ofrecer horarios de una ruta que no tiene servicio en la fecha elegida, salvo para un usuario con el permiso para operar en días sin servicio. El panel de clientes nunca aplica el permiso.

#### Scenario: Horario de una ruta bloqueada
- **GIVEN** las rutas "Salta - Tartagal (mañana)" y "Salta - Tartagal (noche)" recorren de Salta a Tartagal y el 24/12/2026 solo la primera está sin servicio
- **WHEN** un vendedor sin el permiso elige el 24/12/2026 de Salta a Tartagal
- **THEN** el selector de horario ofrece solo los horarios de "Salta - Tartagal (noche)"

#### Scenario: Vendedor con permiso
- **WHEN** un vendedor con el permiso elige el 24/12/2026 de Salta a Tartagal
- **THEN** el selector de horario ofrece los horarios de las dos rutas
