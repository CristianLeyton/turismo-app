# service-days Specification

## Purpose

Define en qué fechas hay servicio de colectivos, para que solo se asignen viajes en días con servicio. La regla se configura una vez y se aplica igual en la venta, la reprogramación, el panel de clientes y la creación de viajes.

## Requirements

### Requirement: Fecha con servicio
Una fecha SHALL tener servicio para una ruta cuando la ruta tiene servicio ese día de la semana (los días configurados o, si nunca se configuraron, los días por defecto), salvo que la alcance una excepción de esa fecha: la excepción manda. Una excepción sin rutas alcanza a todas; con rutas, solo a esas. Una fecha puede tener varias excepciones, pero a cada ruta la alcanza como máximo una. Sin rutas que evaluar, rigen los días por defecto.

#### Scenario: Día de la semana con servicio
- **WHEN** los días por defecto incluyen el lunes, ninguna ruta tiene días configurados y no hay excepción para el lunes 16/11/2026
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

#### Scenario: Habilitar una ruta y bloquear otra el mismo día
- **GIVEN** "El Charco - F. Varela" tiene configurados martes y viernes y "El Charco - F. Varela (Refuerzo)" está configurada sin ningún día
- **WHEN** existen para el martes 22/12/2026 una excepción "sin servicio" con "El Charco - F. Varela" elegida y otra "con servicio" con "El Charco - F. Varela (Refuerzo)" elegida
- **THEN** el 22/12/2026 no tiene servicio en "El Charco - F. Varela" y sí tiene servicio en "El Charco - F. Varela (Refuerzo)"

#### Scenario: Ruta que no figura en ninguna excepción del día
- **WHEN** el martes 22/12/2026 tiene una excepción "sin servicio" con "El Charco - F. Varela" elegida y otra "con servicio" con "El Charco - F. Varela (Refuerzo)" elegida, y "F. Varela - El Charco" tiene configurados miércoles y sábado
- **THEN** el 22/12/2026 "F. Varela - El Charco" sigue sin servicio, según sus días

#### Scenario: Tramo con una ruta bloqueada y otra habilitada
- **WHEN** el 22/12/2026 la ida normal de El Charco a F. Varela está bloqueada por una excepción y el refuerzo del mismo tramo está habilitado por otra
- **THEN** el calendario del tramo permite elegir el 22/12/2026 y el selector de horario ofrece solo el horario del refuerzo

#### Scenario: Ruta con días configurados
- **WHEN** "El Charco - F. Varela" tiene configurados martes y viernes, "F. Varela - El Charco" miércoles y sábado, y no hay excepciones
- **THEN** el miércoles 23/12/2026 no tiene servicio en "El Charco - F. Varela" y sí tiene servicio en "F. Varela - El Charco"

#### Scenario: Ruta sin días elegidos
- **WHEN** "El Charco - F. Varela (Refuerzo)" está configurada sin ningún día y existe una excepción "con servicio" para el lunes 21/12/2026 con esa ruta elegida
- **THEN** esa ruta tiene servicio el 21/12/2026 y no tiene servicio el martes 22/12/2026 ni ningún otro día sin excepción

#### Scenario: Excepción sobre los días de la ruta
- **WHEN** "El Charco - F. Varela" tiene configurados martes y viernes y existe una excepción "sin servicio" sin rutas elegidas para el viernes 25/12/2026
- **THEN** el 25/12/2026 no tiene servicio en "El Charco - F. Varela"

#### Scenario: Ruta nueva
- **WHEN** se crea una ruta y nadie le configuró días
- **THEN** la ruta tiene servicio en los días por defecto

### Requirement: Configuración de días de servicio
Un usuario con el permiso "Configurar calendario de servicio" SHALL poder elegir los días con servicio de cada ruta y administrar excepciones por fecha (fecha, con o sin servicio, rutas y motivo opcionales). Una ruta MUST NOT figurar en dos excepciones de la misma fecha, y una excepción sin rutas MUST ser la única de su fecha. Ninguna excepción MUST ser anterior a hoy; al guardar, las vencidas se eliminan. Sin el permiso, guardar MUST NOT modificar el calendario.

#### Scenario: Agregar un feriado
- **WHEN** el administrador con el permiso de calendario agrega la excepción 25/12/2026 "sin servicio" con motivo "Navidad", sin elegir rutas, y guarda
- **THEN** el 25/12/2026 deja de tener servicio en todas las rutas

#### Scenario: Bloquear un solo sentido
- **WHEN** el administrador con el permiso de calendario agrega la excepción 24/12/2026 "sin servicio" con la ruta "Salta - Tartagal" elegida y guarda
- **THEN** el 24/12/2026 deja de tener servicio en "Salta - Tartagal" y "Tartagal - Salta" sigue con servicio ese día

#### Scenario: Fecha repetida
- **WHEN** el administrador con el permiso de calendario agrega para el 22/12/2026 una excepción "sin servicio" con "El Charco - F. Varela" y otra "con servicio" con "El Charco - F. Varela (Refuerzo)", y guarda
- **THEN** las dos excepciones se guardan

#### Scenario: Misma ruta en dos excepciones del mismo día
- **WHEN** el administrador con el permiso de calendario intenta guardar para el 22/12/2026 dos excepciones que tienen elegida "El Charco - F. Varela"
- **THEN** el guardado se rechaza, las rutas de esas excepciones muestran "El Charco - F. Varela ya está en otra excepción del 22/12/2026." y la configuración no cambia

#### Scenario: Excepción para todas las rutas con otra del mismo día
- **WHEN** el administrador con el permiso de calendario intenta guardar para el 25/12/2026 una excepción sin rutas elegidas y otra con "El Charco - F. Varela (Refuerzo)"
- **THEN** el guardado se rechaza, la fecha de esas excepciones muestra "Una excepción para todas las rutas tiene que ser la única de su fecha. Elegí las rutas." y la configuración no cambia

#### Scenario: Excepciones guardadas antes del cambio
- **GIVEN** hay guardada una excepción "sin servicio" para el 25/12/2026 de antes de que existieran las rutas en las excepciones
- **WHEN** se consulta el servicio del 25/12/2026
- **THEN** la excepción aplica a todas las rutas y, al abrir la configuración, aparece sin rutas elegidas

#### Scenario: Ningún día de la semana
- **WHEN** el administrador con el permiso de calendario destilda todos los días de "F. Varela - El Charco (Refuerzo)" y guarda
- **THEN** el guardado se completa y esa ruta no tiene servicio en ninguna fecha salvo las habilitadas con una excepción "con servicio" que la incluya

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
Los días por defecto SHALL ser los días de la semana generales que estaban guardados antes de que existieran los días por ruta o, si nunca se guardaron, lunes a sábado. Mientras nadie guarde una configuración de días de servicio, el sistema SHALL usar además una excepción "con servicio" para el 13/09/2026.

#### Scenario: Sistema recién actualizado
- **WHEN** todavía no se guardó ninguna configuración de días de servicio
- **THEN** los domingos no tienen servicio, salvo el 13/09/2026, y los demás días sí

#### Scenario: Días generales guardados antes del cambio
- **GIVEN** antes de este cambio se guardaron como días generales de martes a sábado
- **WHEN** se consulta una ruta que nunca se configuró
- **THEN** la ruta tiene servicio de martes a sábado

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
Cuando un usuario con el permiso elige una fecha sin servicio, el formulario SHALL mostrar un aviso junto al selector que indique que la fecha no tiene servicio. Si las excepciones "sin servicio" que alcanzan a las rutas evaluadas son solo de algunas rutas, el aviso SHALL nombrar esas rutas. Si tienen motivo, SHALL mostrar el motivo; si son varias con motivos distintos, los SHALL mostrar todos sin repetir.

#### Scenario: Feriado con motivo
- **WHEN** un vendedor con el permiso elige el 25/12/2026, configurado "sin servicio" con motivo "Navidad" para todas las rutas
- **THEN** junto a la fecha ve un aviso de día sin servicio que menciona "Navidad"

#### Scenario: Ruta bloqueada con motivo
- **WHEN** un vendedor con el permiso elige el 24/12/2026 para ir de Salta a Tartagal y ese día "Salta - Tartagal" está "sin servicio" con motivo "Mantenimiento"
- **THEN** junto a la fecha ve un aviso de día sin servicio que menciona "Salta - Tartagal" y "Mantenimiento"

#### Scenario: Rutas del tramo bloqueadas en excepciones distintas
- **WHEN** un vendedor con el permiso elige el 24/12/2026 de Salta a Tartagal, y ese día "Salta - Tartagal" está "sin servicio" con motivo "Mantenimiento" en una excepción y "Salta - Tartagal (noche)" lo está con motivo "Paro" en otra
- **THEN** el aviso menciona las dos rutas, "Mantenimiento" y "Paro"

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

### Requirement: Días de la semana por ruta
La configuración SHALL mostrar una lista fija con todas las rutas no eliminadas, incluidas las inactivas marcadas como tales, cada una con sus días de la semana con servicio. Una ruta que nunca se configuró MUST aparecer con los días por defecto ya elegidos. Una ruta puede quedar sin ningún día: entonces solo tiene servicio en las fechas que habilita una excepción. La configuración MUST NOT ofrecer días de la semana generales aparte de los de cada ruta.

#### Scenario: Primera vez después de actualizar
- **GIVEN** los días por defecto son de martes a sábado y ninguna ruta tiene días configurados
- **WHEN** el administrador con el permiso de calendario abre la pestaña Calendario
- **THEN** ve cada ruta con martes a sábado elegidos, y no ve una sección de días generales

#### Scenario: Cargar días de una ruta
- **WHEN** el administrador con el permiso de calendario deja solo martes y viernes en "El Charco - F. Varela" y guarda
- **THEN** desde ese momento esa ruta tiene servicio por día de la semana solo los martes y viernes, y las demás rutas no cambian

#### Scenario: Ruta inactiva
- **WHEN** "El Charco - F. Varela (Refuerzo)" está inactiva
- **THEN** aparece en la lista marcada como inactiva y se le pueden configurar los días

#### Scenario: Ruta eliminada
- **GIVEN** hay guardados días para una ruta que después se eliminó
- **WHEN** el administrador con el permiso de calendario abre la pestaña Calendario y guarda
- **THEN** esa ruta no aparece en la lista y su configuración se quita

#### Scenario: Sin el permiso
- **WHEN** un usuario sin el permiso de calendario guarda los parámetros
- **THEN** los días guardados de cada ruta no cambian

#### Scenario: Próximas salidas de una ruta
- **GIVEN** hoy es martes 01/12/2026, "El Charco - F. Varela" sale martes y viernes, el viernes 04/12 tiene una excepción "sin servicio" para todas las rutas y el lunes 07/12 una "con servicio" para esa ruta
- **WHEN** el administrador abre la pestaña Calendario, o cambia los días o las excepciones sin guardar
- **THEN** debajo de esa ruta ve "Próximas salidas: Mar 01/12, Lun 07/12, Mar 08/12 y Vie 11/12."

#### Scenario: Ruta sin días con excepciones
- **GIVEN** "El Charco - F. Varela (Refuerzo)" no tiene días y hay excepciones "con servicio" que la alcanzan el 21/12 y el 28/12
- **WHEN** el administrador abre la pestaña Calendario
- **THEN** debajo de esa ruta ve "Sale solo por excepción: 21/12 y 28/12."

#### Scenario: Ruta sin días ni excepciones
- **WHEN** el administrador deja una ruta sin días y ninguna excepción "con servicio" la alcanza
- **THEN** debajo de esa ruta ve "Sin días ni excepciones con servicio: no sale."

### Requirement: Resumen de las excepciones
La configuración SHALL mostrar las excepciones guardadas ordenadas por fecha, y cada excepción SHALL mostrar un resumen completo, sin cortarse en el celular, con el día de la semana, la fecha, el tipo, las rutas elegidas (o "Todas las rutas") y el motivo si tiene, para poder recorrer la lista sin abrir cada una. Las excepciones MUST poder plegarse. Una excepción nueva MUST NOT traer el tipo elegido, y borrar una excepción MUST pedir confirmación.

#### Scenario: Excepciones ordenadas
- **GIVEN** hay guardadas excepciones para el 28/12/2026 y el 21/12/2026, cargadas en ese orden
- **WHEN** el administrador abre la pestaña Calendario
- **THEN** la del 21/12/2026 aparece antes que la del 28/12/2026

#### Scenario: Resumen de una excepción
- **WHEN** hay una excepción "con servicio" para el lunes 21/12/2026 con la ruta "El Charco - F. Varela (Refuerzo)" elegida
- **THEN** su resumen dice "Lun 21/12/2026 · Con servicio · El Charco - F. Varela (Refuerzo)"

#### Scenario: Resumen de una excepción para todas las rutas
- **WHEN** hay una excepción "sin servicio" para el viernes 25/12/2026 sin rutas elegidas
- **THEN** su resumen dice "Vie 25/12/2026 · Sin servicio · Todas las rutas"

#### Scenario: Resumen con varias rutas y motivo
- **WHEN** hay una excepción "con servicio" para el lunes 28/12/2026 con "El Charco - F. Varela (Refuerzo)" y "F. Varela - El Charco" elegidas y el motivo "Fiestas"
- **THEN** su resumen dice "Lun 28/12/2026 · Con servicio · El Charco - F. Varela (Refuerzo) y F. Varela - El Charco · Fiestas"

#### Scenario: Excepción sin rutas elegidas
- **WHEN** el administrador elige "Sin servicio" en una excepción sin rutas
- **THEN** ve el aviso "Se bloquean todas las rutas ese día."; con "Con servicio" ve "Se habilitan todas las rutas ese día, también las que no tienen días."

#### Scenario: Excepción sin tipo
- **WHEN** el administrador guarda una excepción sin elegir si hay servicio
- **THEN** no se guarda nada y la excepción muestra "Elegí si hay servicio."
