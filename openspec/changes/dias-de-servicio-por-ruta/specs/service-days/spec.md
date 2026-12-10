# Spec Delta

## MODIFIED Requirements

### Requirement: Fecha con servicio
Una fecha SHALL tener servicio para una ruta cuando su día de la semana tiene servicio en esa ruta, salvo que exista una excepción para esa fecha que aplique a esa ruta, que manda sobre el día de la semana. Los días de una ruta son los que tiene configurados o, si nunca se configuraron, los días por defecto. Una excepción sin rutas elegidas aplica a todas las rutas; con rutas elegidas, solo a esas. Una excepción "con servicio" habilita la fecha y una "sin servicio" la bloquea. Sin ninguna ruta que evaluar, rigen los días por defecto.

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
Un usuario con el permiso "Configurar calendario de servicio" SHALL poder elegir los días de la semana con servicio de cada ruta y administrar las excepciones por fecha (fecha, con o sin servicio, rutas opcionales y motivo opcional). Cada fecha MUST tener como máximo una excepción y MUST NOT ser anterior a hoy. Una excepción sin rutas aplica a todas. Al guardar, las excepciones vencidas se eliminan; sin el permiso, guardar MUST NOT modificar el calendario. Los cambios rigen desde que se guardan.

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

## ADDED Requirements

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
