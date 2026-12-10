## MODIFIED Requirements

### Requirement: Fecha con servicio
Una fecha SHALL tener servicio para una ruta cuando la ruta tiene servicio ese día de la semana, salvo que una excepción de esa fecha la alcance: la excepción manda. Los días de una ruta son los configurados o, si nunca se configuraron, los días por defecto. Una excepción sin rutas elegidas alcanza a todas; con rutas, solo a esas. "Con servicio" habilita la fecha y "sin servicio" la bloquea. Una fecha puede tener varias excepciones, pero a cada ruta la alcanza como máximo una. Sin ninguna ruta que evaluar, rigen los días por defecto.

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
Un usuario con el permiso "Configurar calendario de servicio" SHALL poder elegir los días de la semana con servicio de cada ruta y administrar las excepciones por fecha (fecha, con o sin servicio, rutas opcionales y motivo opcional). Una fecha MAY tener varias excepciones, pero una ruta MUST NOT figurar en más de una excepción de la misma fecha, y una excepción sin rutas MUST ser la única de su fecha. Ninguna excepción MUST ser anterior a hoy. Al guardar, las excepciones vencidas se eliminan; sin el permiso, guardar MUST NOT modificar el calendario. Los cambios rigen desde que se guardan.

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
