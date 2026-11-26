# settings-page Specification

## Purpose

Define cómo se presenta y se guarda la página Configuración > Parámetros: agrupación en pestañas, qué texto se muestra, cómo se informan los errores de validación y las reglas de los parámetros que no pertenecen a otra capacidad.

## Requirements

### Requirement: Acceso a la página de parámetros
La página "Parámetros", con tilde, SHALL figurar en el grupo "Configuración" del menú. Solo un usuario con el permiso `settings.manage` MUST poder verla en el menú y abrirla.

#### Scenario: Administrador con permiso
- **WHEN** un usuario con `settings.manage` abre el menú Configuración
- **THEN** ve "Parámetros" y puede abrir la página

#### Scenario: Usuario sin permiso
- **WHEN** un usuario sin `settings.manage` intenta abrir la página
- **THEN** no la ve en el menú y el acceso se rechaza

### Requirement: Parámetros agrupados en pestañas
La página SHALL organizar los parámetros en pestañas, en este orden: "Venta" (acompañantes, venta fuera de término y, con su permiso, pasajeros por venta y, con su permiso, selectores de origen y destino y, con su permiso, observaciones y, con su permiso, precio de los boletos), "Boleto" (con su permiso, emisión al finalizar la venta con el PDF automático y el mensaje de WhatsApp; y líneas de contacto), "Calendario" (días con servicio y excepciones), esta solo con el permiso de calendario, "Seguridad" (confirmación de contraseña), esta solo con el permiso de seguridad, "Clientes" (panel de clientes), esta solo con el permiso del panel de clientes, y "Apariencia" (color principal), esta solo con el permiso de apariencia. Un único botón "Guardar cambios" MUST guardar todas las pestañas visibles.

#### Scenario: Abrir la página
- **WHEN** un usuario con `settings.manage` y sin los permisos de calendario, seguridad, panel de clientes ni apariencia abre Parámetros
- **THEN** ve las pestañas Venta y Boleto, en ese orden, con la pestaña Venta abierta

#### Scenario: Abrir la página con los permisos de calendario y seguridad
- **WHEN** un usuario con `settings.manage`, el permiso de calendario y el de seguridad, sin los del panel de clientes ni apariencia, abre Parámetros
- **THEN** ve las pestañas Venta, Boleto, Calendario y Seguridad, en ese orden, con la pestaña Venta abierta

#### Scenario: Abrir la página con un solo permiso de pestaña
- **WHEN** un usuario con `settings.manage` y solo el permiso de seguridad abre Parámetros
- **THEN** ve las pestañas Venta, Boleto y Seguridad, en ese orden

#### Scenario: Abrir la página con el permiso del panel de clientes
- **WHEN** un usuario con `settings.manage` y con el permiso del panel de clientes, sin los de calendario, seguridad ni apariencia, abre Parámetros
- **THEN** ve las pestañas Venta, Boleto y Clientes, en ese orden, con la pestaña Venta abierta

#### Scenario: Abrir la página con el permiso de apariencia
- **WHEN** un usuario con `settings.manage` y con el permiso de apariencia, sin los de calendario, seguridad ni panel de clientes, abre Parámetros
- **THEN** ve las pestañas Venta, Boleto y Apariencia, en ese orden, con la pestaña Venta abierta

#### Scenario: Abrir la página con los dos permisos
- **WHEN** un usuario con `settings.manage`, el permiso del panel de clientes y el de apariencia, sin los de calendario ni seguridad, abre Parámetros
- **THEN** ve las pestañas Venta, Boleto, Clientes y Apariencia, en ese orden

#### Scenario: Abrir la página con todos los permisos
- **WHEN** un usuario con `settings.manage` y los permisos de calendario, seguridad, panel de clientes y apariencia abre Parámetros
- **THEN** ve las pestañas Venta, Boleto, Calendario, Seguridad, Clientes y Apariencia, en ese orden

#### Scenario: Guardar desde otra pestaña
- **WHEN** un usuario con el permiso de seguridad cambia un parámetro de Venta, pasa a la pestaña Seguridad, cambia otro y toca "Guardar cambios"
- **THEN** se guardan los dos cambios

#### Scenario: Pestaña Venta con el permiso de los selectores
- **WHEN** un usuario con `settings.manage` y con el permiso de los selectores de origen y destino abre la pestaña Venta
- **THEN** ve las secciones de acompañantes, venta fuera de término y selectores de origen y destino

#### Scenario: Pestaña Venta con el permiso de las observaciones
- **WHEN** un usuario con `settings.manage` y con el permiso de las observaciones abre la pestaña Venta
- **THEN** ve, además de las secciones que le correspondan, la sección "Observaciones"

#### Scenario: Pestaña Venta con el permiso del precio fijo
- **WHEN** un usuario con `settings.manage` y con el permiso del precio fijo abre la pestaña Venta
- **THEN** ve, además de las secciones que le correspondan, la sección "Precio de los boletos", al final de la pestaña

#### Scenario: Pestaña Venta con el permiso del límite de pasajeros
- **WHEN** un usuario con `settings.manage` y con el permiso del límite de pasajeros abre la pestaña Venta
- **THEN** ve la sección "Pasajeros por venta" después de "Venta fuera de término"

#### Scenario: Pestaña Boleto con el permiso de emisión
- **WHEN** un usuario con `settings.manage` y con el permiso de emisión abre la pestaña Boleto
- **THEN** ve las secciones "Emisión al finalizar la venta" y "Líneas de contacto"

#### Scenario: Pestaña Boleto sin el permiso de emisión
- **WHEN** un usuario con `settings.manage` pero sin el permiso de emisión abre la pestaña Boleto
- **THEN** ve solo la sección "Líneas de contacto"

### Requirement: Texto visible limitado a lo esencial
Cada sección y cada campo SHALL mostrar como texto visible a lo sumo una oración, y solo cuando sin ella el administrador podría configurar algo mal. La información complementaria (ejemplos, formato de carga, permisos que dejan saltear una regla) MUST ir en un ícono de información con tooltip y MUST NOT ser necesaria para configurar bien el parámetro.

#### Scenario: Confirmación de contraseña
- **WHEN** un usuario con el permiso de seguridad abre la pestaña Seguridad
- **THEN** la sección explica una sola vez que se pide la contraseña de quien ejecuta la acción y que, si no coincide, la acción no se ejecuta, y los tres interruptores no repiten esa explicación

#### Scenario: Información de permisos
- **WHEN** un usuario con el permiso de calendario abre la pestaña Calendario
- **THEN** la aclaración sobre el permiso "Vender en días sin servicio" está en un tooltip y no como texto visible

### Requirement: Guardado todo o nada
Al tocar "Guardar cambios", la página SHALL guardar todos los parámetros solo si todos son válidos. Si algún campo, de cualquier pestaña, no es válido, MUST NOT guardarse ningún parámetro.

#### Scenario: Un error en otra pestaña
- **WHEN** el administrador cambia las horas de venta a 8, carga un teléfono de contacto inválido y guarda
- **THEN** no se guarda ningún cambio y las horas de venta siguen con el valor anterior

### Requirement: Errores visibles en las pestañas
Cuando el guardado falla por validación, la página SHALL abrir la pestaña que contiene el primer campo con error y desplazarse hasta él. Toda pestaña con campos inválidos MUST mostrar un indicador rojo con la cantidad de errores, que desaparece cuando se vuelve a guardar sin errores en esa pestaña. Una pestaña oculta por falta de permiso MUST NOT validar sus campos ni impedir el guardado.

#### Scenario: Errores en dos pestañas
- **WHEN** un usuario con el permiso de calendario guarda con un teléfono inválido en Boleto y sin ningún día de servicio en Calendario
- **THEN** se abre la pestaña Boleto en el teléfono inválido, y las pestañas Boleto y Calendario muestran un indicador rojo con 1 error cada una

#### Scenario: Error corregido
- **WHEN** después de ese error el usuario corrige los dos campos y guarda
- **THEN** los indicadores desaparecen y la configuración se guarda

#### Scenario: Pestaña oculta sin errores propios
- **GIVEN** un usuario sin el permiso de calendario
- **WHEN** guarda Parámetros con un teléfono inválido en Boleto
- **THEN** solo la pestaña Boleto muestra el indicador rojo y la notificación nombra solo Boleto

### Requirement: Aviso de guardado fallido
Cuando el guardado falla por validación, la página SHALL mostrar una notificación de error que diga que no se guardó ningún cambio y nombre las pestañas que tienen errores.

#### Scenario: Notificación con pestañas
- **WHEN** el guardado falla con errores en las pestañas Boleto y Calendario
- **THEN** aparece una notificación de error que dice que no se guardaron los cambios y pide revisar Boleto y Calendario

### Requirement: Mensajes de validación en español
Todo error de validación de la página SHALL mostrarse en español rioplatense con voseo (por ejemplo, "Ingresá…", "Elegí…") y MUST NOT mostrarse en inglés.

#### Scenario: Valor fuera de rango
- **WHEN** el administrador carga 800 en las horas de venta y guarda
- **THEN** el campo muestra un mensaje en español que indica que el máximo es 720 horas

### Requirement: Validación de las horas de venta fuera de término
Las horas de venta después de la salida SHALL ser obligatorias y MUST ser un número entero entre 0 y 720. Un valor con decimales MUST rechazarse en lugar de redondearse.

#### Scenario: Valor con decimales
- **WHEN** el administrador carga 2,5 horas y guarda
- **THEN** el campo muestra que la cantidad de horas debe ser un número entero y no se guarda nada

#### Scenario: Sin límite
- **WHEN** el administrador carga 0 y guarda
- **THEN** el valor se guarda y la venta fuera de término queda sin límite

### Requirement: Validación del mensaje de WhatsApp
El mensaje de WhatsApp SHALL ser opcional: vacío, se usa el texto por defecto "Podés acceder a tu(s) boleto(s) desde aquí: {link}". Si se carga, MUST incluir `{link}` y tener como máximo 300 caracteres. Mientras el campo está oculto porque la descarga automática está activada, guardar MUST NOT modificar el mensaje guardado.

#### Scenario: Mensaje sin el link
- **WHEN** el administrador carga "Gracias por viajar con nosotros" y guarda
- **THEN** el campo muestra que el mensaje tiene que incluir {link} y no se guarda nada

#### Scenario: Mensaje vacío
- **WHEN** el administrador borra el mensaje y guarda
- **THEN** se guarda y al compartir se usa el texto por defecto "Podés acceder a tu(s) boleto(s) desde aquí: {link}"

#### Scenario: Campo oculto
- **GIVEN** el mensaje guardado es "Tu pasaje: {link}"
- **WHEN** el administrador activa la descarga automática del PDF y guarda
- **THEN** el mensaje guardado sigue siendo "Tu pasaje: {link}" y vuelve a verse al desactivar la descarga automática

### Requirement: Activar y desactivar el panel de clientes
La pestaña "Clientes" SHALL ofrecer el interruptor "Panel de clientes activo", que muestra el valor guardado y, sin configurar, aparece desactivado. Solo un usuario con el permiso "Activar/desactivar panel de clientes" del módulo Configuración MUST poder ver la pestaña y cambiar el parámetro. Al guardar la página, si quien guarda no tiene ese permiso, el parámetro MUST quedar como estaba, aunque el pedido incluya otro valor.

#### Scenario: Activar el panel
- **WHEN** un usuario con el permiso activa "Panel de clientes activo" y guarda
- **THEN** el parámetro queda activado y `/clientes/login` deja de responder 404

#### Scenario: Valor inicial
- **WHEN** nadie configuró el parámetro y un usuario con el permiso abre la pestaña Clientes
- **THEN** el interruptor aparece desactivado

#### Scenario: Sin el permiso
- **WHEN** un usuario con `settings.manage` pero sin el permiso del panel de clientes abre Parámetros
- **THEN** no ve la pestaña Clientes

#### Scenario: Pedido manipulado
- **GIVEN** el panel de clientes desactivado
- **WHEN** un usuario sin el permiso del panel de clientes guarda Parámetros enviando el parámetro activado
- **THEN** los demás parámetros se guardan y el panel de clientes sigue desactivado

#### Scenario: Permiso no asignado por defecto
- **WHEN** se sincronizan los permisos y roles del sistema
- **THEN** el rol Administrador no recibe el permiso del panel de clientes, y se lo puede asignar desde la matriz de roles

### Requirement: Cambiar el color principal
La pestaña "Apariencia" SHALL ofrecer el campo "Color principal" con un selector de color, que muestra el color guardado y, sin configurar, el fucsia por defecto, más una vista previa de la paleta del color elegido, actualizada antes de guardar. El campo MUST ser obligatorio y MUST aceptar solo un color hex de 6 dígitos (`#RRGGBB`), con el error en español.

#### Scenario: Cambiar el color
- **WHEN** un usuario con el permiso elige `#10288c` en "Color principal" y guarda
- **THEN** el color queda guardado y, al recargar, la página usa la nueva paleta

#### Scenario: Valor inicial
- **WHEN** nadie configuró el color y un usuario con el permiso abre la pestaña Apariencia
- **THEN** el campo muestra `#c026d3` y la vista previa muestra la paleta fucsia

#### Scenario: Vista previa antes de guardar
- **WHEN** el usuario elige otro color sin guardar
- **THEN** la vista previa muestra la paleta del color elegido y el sitio sigue con el color guardado

#### Scenario: Color inválido
- **WHEN** se envía "azul" o `#12345` como color principal y se guarda
- **THEN** el campo muestra un mensaje en español que pide un color válido y no se guarda ningún parámetro

### Requirement: Permiso para cambiar la apariencia
Solo un usuario con el permiso "Cambiar apariencia" del módulo Configuración MUST poder ver la pestaña "Apariencia" y cambiar el color principal. Al guardar la página, si quien guarda no tiene ese permiso, el color MUST quedar como estaba, aunque el pedido incluya otro valor.

#### Scenario: Sin el permiso
- **WHEN** un usuario con `settings.manage` pero sin el permiso de apariencia abre Parámetros
- **THEN** no ve la pestaña Apariencia

#### Scenario: Pedido manipulado
- **GIVEN** el color principal guardado es `#c026d3`
- **WHEN** un usuario sin el permiso de apariencia guarda Parámetros enviando `#10288c` como color principal
- **THEN** los demás parámetros se guardan y el color principal sigue siendo `#c026d3`

#### Scenario: Permiso no asignado por defecto
- **WHEN** se sincronizan los permisos y roles del sistema
- **THEN** el rol Administrador no recibe el permiso de apariencia, y se lo puede asignar desde la matriz de roles

### Requirement: Elegir el estilo de los selectores de origen y destino
La pestaña "Venta" SHALL ofrecer el interruptor "Selectores de origen y destino detallados", que muestra el valor guardado y, sin configurar, aparece apagado. Solo un usuario con el permiso "Configurar selectores de origen y destino" del módulo Configuración MUST ver la sección y cambiar el parámetro. Si quien guarda no tiene el permiso, el parámetro MUST quedar como estaba, aunque el pedido traiga otro valor.

#### Scenario: Prender los selectores detallados
- **WHEN** un usuario con el permiso prende "Selectores de origen y destino detallados" y guarda
- **THEN** el parámetro queda prendido y la venta muestra los selectores detallados

#### Scenario: Valor inicial
- **WHEN** nadie configuró el parámetro y un usuario con el permiso abre la pestaña Venta
- **THEN** el interruptor aparece apagado

#### Scenario: Sin el permiso
- **WHEN** un usuario con `settings.manage` pero sin el permiso de los selectores abre la pestaña Venta
- **THEN** no ve la sección de los selectores de origen y destino

#### Scenario: Pedido manipulado
- **GIVEN** el parámetro apagado
- **WHEN** un usuario sin el permiso de los selectores guarda Parámetros enviando el parámetro prendido
- **THEN** los demás parámetros se guardan y el parámetro sigue apagado

#### Scenario: Permiso no asignado por defecto
- **WHEN** se sincronizan los permisos y roles del sistema
- **THEN** el rol Administrador no recibe el permiso de los selectores, y se lo puede asignar desde la matriz de roles

### Requirement: Activar las observaciones de la venta
La pestaña "Venta" SHALL ofrecer, en la sección "Observaciones", el interruptor "Observaciones en la venta", que muestra el valor guardado y, sin configurar, aparece apagado. Solo un usuario con el permiso "Activar/desactivar observaciones" (`settings.sale_observations`) del módulo Configuración MUST ver la sección y cambiar el parámetro. Si quien guarda no tiene el permiso, el parámetro MUST quedar como estaba, aunque el pedido traiga otro valor.

#### Scenario: Prender las observaciones
- **WHEN** un usuario con el permiso prende "Observaciones en la venta" y guarda
- **THEN** el parámetro queda prendido y el paso "Resumen" de la venta muestra el campo "Observaciones"

#### Scenario: Valor inicial
- **WHEN** nadie configuró el parámetro y un usuario con el permiso abre la pestaña Venta
- **THEN** el interruptor aparece apagado

#### Scenario: Sin el permiso
- **WHEN** un usuario con `settings.manage` pero sin el permiso de las observaciones abre la pestaña Venta
- **THEN** no ve la sección "Observaciones"

#### Scenario: Pedido manipulado
- **GIVEN** el parámetro apagado
- **WHEN** un usuario sin el permiso de las observaciones guarda Parámetros enviando el parámetro prendido
- **THEN** los demás parámetros se guardan y el parámetro sigue apagado

#### Scenario: Permiso no asignado por defecto
- **WHEN** se sincronizan los permisos y roles del sistema
- **THEN** ni el rol Administrador ni el Vendedor reciben el permiso de las observaciones, y se lo puede asignar desde la matriz de roles

### Requirement: Permiso para configurar la emisión al finalizar la venta
Solo un usuario con el permiso "Configurar emisión al finalizar la venta" del módulo Configuración MUST ver la sección "Emisión al finalizar la venta" y cambiar el interruptor "Descargar PDF automáticamente al vender" y el mensaje de WhatsApp. Si quien guarda no tiene el permiso, los dos MUST quedar como estaban, aunque el pedido traiga otros valores o no los traiga.

#### Scenario: Cambiar la emisión con el permiso
- **GIVEN** la descarga automática activada
- **WHEN** un usuario con el permiso desactiva "Descargar PDF automáticamente al vender", carga "Tu pasaje: {link}" como mensaje y guarda
- **THEN** la descarga automática queda desactivada y el mensaje guardado es "Tu pasaje: {link}"

#### Scenario: Guardar sin el permiso conserva la emisión por link
- **GIVEN** la descarga automática desactivada y el mensaje "Tu pasaje: {link}"
- **WHEN** un usuario sin el permiso de emisión cambia las horas de venta a 8 y guarda
- **THEN** las horas de venta quedan en 8, la descarga automática sigue desactivada y el mensaje sigue siendo "Tu pasaje: {link}"

#### Scenario: Pedido manipulado
- **GIVEN** la descarga automática desactivada y el mensaje "Tu pasaje: {link}"
- **WHEN** un usuario sin el permiso de emisión guarda Parámetros enviando la descarga automática activada y el mensaje "Otro: {link}"
- **THEN** los demás parámetros se guardan, la descarga automática sigue desactivada y el mensaje sigue siendo "Tu pasaje: {link}"

#### Scenario: Permiso no asignado por defecto
- **WHEN** se sincronizan los permisos y roles del sistema
- **THEN** el rol Administrador no recibe el permiso de emisión, y se lo puede asignar desde la matriz de roles

### Requirement: Configurar el precio fijo de los boletos
La sección "Precio de los boletos" de la pestaña Venta SHALL ofrecer el interruptor "Precio fijo activo", que sin configurar aparece apagado, y, solo con el interruptor prendido, la grilla "Períodos de precio". Cada fila MUST tener "Desde", "Precio del boleto" (el de la clase "Normal"), un precio por cada clase del catálogo, con su nombre, y "Seguro para menores", con prefijo `$`, y mostrar sin poder editarlo el "Hasta": el día anterior al "Desde" de la fila siguiente, o "en adelante" en la última. La grilla MUST ordenarse por "Desde" al guardar y marcar como "Vigente" el período que rige hoy. Los períodos pasados MUST conservarse hasta que un usuario los borre: el sistema no los depura solo. La ayuda de la grilla MUST explicar que los boletos vendidos guardan su propio seguro y que solo los vendidos antes de este cambio dependen de la grilla.

#### Scenario: Valor inicial
- **WHEN** nadie configuró el precio fijo y un usuario con el permiso abre la pestaña Venta
- **THEN** el interruptor aparece apagado y la grilla no se ve

#### Scenario: Prender el precio fijo
- **WHEN** un usuario con el permiso prende "Precio fijo activo", carga un período desde hoy con boleto 5000 y seguro 800, y guarda
- **THEN** el interruptor y el período quedan guardados y la venta calcula el precio con esos montos

#### Scenario: Hasta calculado
- **GIVEN** períodos desde el 20/11/2026 y desde el 02/12/2026
- **WHEN** el usuario abre la pestaña Venta
- **THEN** el primero muestra "Hasta 01/12/2026" y el segundo "en adelante"

#### Scenario: Orden al guardar
- **WHEN** el usuario carga primero un período desde el 02/12/2026 y después uno desde el 20/11/2026, y guarda
- **THEN** la grilla muestra primero el del 20/11/2026

#### Scenario: Período vigente marcado
- **GIVEN** hoy es el 25/11/2026 y hay períodos desde el 01/11/2026, el 20/11/2026 y el 02/12/2026
- **WHEN** el usuario abre la pestaña Venta
- **THEN** solo el período del 20/11/2026 aparece como "Vigente"

#### Scenario: Apagar conserva los montos
- **GIVEN** el precio fijo prendido con dos períodos
- **WHEN** el usuario apaga el interruptor, guarda y lo vuelve a prender
- **THEN** la grilla muestra los mismos dos períodos

#### Scenario: Borrar un período pasado
- **GIVEN** hoy es el 25/11/2026 y hay períodos desde el 01/11/2026 y el 20/11/2026
- **WHEN** el usuario borra el período del 01/11/2026, confirma y guarda
- **THEN** la grilla queda solo con el período del 20/11/2026

#### Scenario: Columnas por clase
- **GIVEN** el catálogo con las clases "Planta alta" y "Planta baja"
- **WHEN** un usuario con el permiso abre la pestaña Venta con el precio fijo prendido
- **THEN** cada período muestra "Desde", "Precio del boleto", "Planta alta", "Planta baja", "Seguro para menores" y "Hasta"

#### Scenario: Sin clases en el catálogo
- **GIVEN** el catálogo de clases vacío
- **WHEN** un usuario con el permiso abre la pestaña Venta
- **THEN** la grilla se ve como antes, sin columnas de clase

### Requirement: Validación de los montos del precio fijo
Con "Precio fijo activo" prendido, cada período SHALL tener "Desde", "Precio del boleto" y "Seguro para menores" obligatorios. El precio de una clase es opcional, salvo lo que exige la validación de clases en uso. Dos períodos MUST NOT tener el mismo "Desde". Los montos MUST ser números enteros, sin centavos: el precio del boleto y el de cada clase entre 1 y 999.999, y el seguro entre 0 y 999.999. Un valor con decimales MUST rechazarse en lugar de redondearse. Con el interruptor apagado, los períodos MUST NOT validarse ni modificarse al guardar.

#### Scenario: Prender sin montos
- **WHEN** el usuario prende "Precio fijo activo", carga un período desde hoy sin el precio del boleto y guarda
- **THEN** el campo muestra un mensaje en español que pide el precio del boleto y no se guarda ningún parámetro

#### Scenario: Período sin fecha
- **WHEN** el usuario carga un período con montos pero sin "Desde" y guarda
- **THEN** el campo muestra un mensaje en español que pide la fecha y no se guarda ningún parámetro

#### Scenario: Fecha repetida
- **WHEN** el usuario carga dos períodos desde el 02/12/2026 y guarda
- **THEN** la grilla muestra "Hay más de un período que empieza el mismo día." y no se guarda ningún parámetro

#### Scenario: Precio en cero
- **WHEN** el usuario carga 0 como precio del boleto de un período y guarda
- **THEN** el campo muestra que el precio debe ser de al menos $1 y no se guarda ningún parámetro

#### Scenario: Seguro en cero
- **WHEN** el usuario carga un período desde hoy con 5000 como precio del boleto y 0 como seguro, y guarda
- **THEN** se guarda y la venta no suma seguro al viajar con menor

#### Scenario: Monto con centavos
- **WHEN** el usuario carga 5000,50 como precio del boleto de un período y guarda
- **THEN** el campo muestra que el precio debe ser un número entero y no se guarda ningún parámetro

#### Scenario: Monto fuera de rango
- **WHEN** el usuario carga 1000000 como seguro de un período y guarda
- **THEN** el campo muestra que el máximo es $999.999 y no se guarda ningún parámetro

#### Scenario: Apagado no valida
- **GIVEN** el precio fijo prendido con un período vigente
- **WHEN** el usuario apaga el interruptor y guarda
- **THEN** se guarda y los períodos siguen como estaban

#### Scenario: Precio de clase con centavos
- **WHEN** el usuario carga 18000,50 como precio de "Planta baja" en un período y guarda
- **THEN** el campo muestra que el precio debe ser un número entero y no se guarda ningún parámetro

### Requirement: Permiso para configurar el precio fijo
Solo un usuario con el permiso "Configurar precio fijo de los boletos" (`settings.fixed_price`) del módulo Configuración MUST ver la sección "Precio de los boletos" y cambiar el interruptor y los períodos de precio. Si quien guarda no tiene el permiso, el interruptor y los períodos MUST quedar como estaban, aunque el pedido traiga otros valores o no los traiga.

#### Scenario: Sin el permiso
- **WHEN** un usuario con `settings.manage` pero sin el permiso del precio fijo abre la pestaña Venta
- **THEN** no ve la sección "Precio de los boletos"

#### Scenario: Guardar sin el permiso conserva el precio fijo
- **GIVEN** el precio fijo prendido con un período desde el 20/11/2026 con boleto 5000 y seguro 800
- **WHEN** un usuario sin el permiso del precio fijo cambia las horas de venta a 8 y guarda
- **THEN** las horas de venta quedan en 8 y el precio fijo sigue prendido con el mismo período

#### Scenario: Pedido manipulado
- **GIVEN** el precio fijo apagado
- **WHEN** un usuario sin el permiso del precio fijo guarda Parámetros enviando el precio fijo prendido con un período de precio 1
- **THEN** los demás parámetros se guardan y el precio fijo sigue apagado, sin períodos cambiados

#### Scenario: Permiso no asignado por defecto
- **WHEN** se sincronizan los permisos y roles del sistema
- **THEN** ni el rol Administrador ni el Vendedor reciben el permiso del precio fijo, y se lo puede asignar desde la matriz de roles

### Requirement: Permiso para configurar el calendario de servicio
Solo un usuario con el permiso "Configurar calendario de servicio" (`settings.calendar`) del módulo Configuración MUST ver la pestaña "Calendario" y cambiar los días con servicio y las excepciones por fecha. Si quien guarda no tiene el permiso, los días con servicio y las excepciones MUST quedar como estaban, aunque el pedido traiga otros valores o no los traiga.

#### Scenario: Sin el permiso
- **WHEN** un usuario con `settings.manage` pero sin el permiso de calendario abre Parámetros
- **THEN** no ve la pestaña Calendario

#### Scenario: Guardar sin el permiso conserva el calendario
- **GIVEN** los días con servicio son lunes a viernes y hay una excepción "sin servicio" el 25/12/2026
- **WHEN** un usuario sin el permiso de calendario cambia las horas de venta a 8 y guarda
- **THEN** las horas de venta quedan en 8 y los días con servicio y la excepción siguen iguales

#### Scenario: Pedido manipulado
- **GIVEN** los días con servicio son lunes a viernes
- **WHEN** un usuario sin el permiso de calendario guarda Parámetros enviando solo el domingo como día con servicio y una excepción nueva
- **THEN** los demás parámetros se guardan y el calendario sigue sin cambios

#### Scenario: Permiso no asignado por defecto
- **WHEN** se sincronizan los permisos y roles del sistema
- **THEN** ni el rol Administrador ni el Vendedor reciben el permiso de calendario, y se lo puede asignar desde la matriz de roles

### Requirement: Permiso para configurar la confirmación de contraseña
Solo un usuario con el permiso "Configurar confirmación de contraseña" (`settings.security`) del módulo Configuración MUST ver la pestaña "Seguridad" y cambiar los interruptores de confirmación de contraseña al borrar, reprogramar y editar boletos. Si quien guarda no tiene el permiso, los tres MUST quedar como estaban, aunque el pedido traiga otros valores o no los traiga.

#### Scenario: Sin el permiso
- **WHEN** un usuario con `settings.manage` pero sin el permiso de seguridad abre Parámetros
- **THEN** no ve la pestaña Seguridad

#### Scenario: Guardar sin el permiso conserva la confirmación
- **GIVEN** la confirmación de contraseña está activada al borrar boletos
- **WHEN** un usuario sin el permiso de seguridad cambia las horas de venta a 8 y guarda
- **THEN** las horas de venta quedan en 8 y la confirmación al borrar boletos sigue activada

#### Scenario: Pedido manipulado
- **GIVEN** la confirmación de contraseña está activada en las tres acciones
- **WHEN** un usuario sin el permiso de seguridad guarda Parámetros enviando las tres desactivadas
- **THEN** los demás parámetros se guardan y las tres siguen activadas

#### Scenario: Permiso no asignado por defecto
- **WHEN** se sincronizan los permisos y roles del sistema
- **THEN** ni el rol Administrador ni el Vendedor reciben el permiso de seguridad, y se lo puede asignar desde la matriz de roles

### Requirement: Anticipación mínima para elegir fecha
La pestaña "Clientes" SHALL ofrecer el campo "Anticipación mínima para elegir fecha", en horas, que muestra el valor guardado y, sin configurar, 24. El campo MUST aceptar solo números enteros de 0 a 720 y MUST ser obligatorio cuando se muestra, con los errores en español. Con 0 no se exige anticipación. El mismo permiso que gobierna la pestaña Clientes MUST gobernar el campo.

#### Scenario: Valor inicial
- **GIVEN** que nadie configuró la anticipación y el panel de clientes está activo
- **WHEN** un usuario con el permiso abre la pestaña Clientes
- **THEN** el campo muestra 24

#### Scenario: Cambiar las horas
- **WHEN** un usuario con el permiso escribe 48 y guarda
- **THEN** el parámetro queda en 48 y el panel de clientes y el PDF usan ese valor

#### Scenario: Valor inválido
- **WHEN** el usuario escribe un texto, un decimal, un número negativo o un número mayor que 720
- **THEN** no se guarda nada y el campo muestra el error debajo, en voseo

#### Scenario: Campo vacío
- **WHEN** el usuario deja el campo vacío con el panel de clientes activo y guarda
- **THEN** no se guarda nada y el campo pide ingresar las horas

#### Scenario: Cero horas
- **WHEN** el usuario escribe 0 y guarda
- **THEN** el parámetro queda en 0 y el panel de clientes no exige anticipación

### Requirement: La anticipación solo se ve con el panel de clientes activo
El campo "Anticipación mínima para elegir fecha" SHALL mostrarse solo mientras el interruptor "Panel de clientes activo" está encendido en el formulario, y MUST aparecer o desaparecer al cambiar el interruptor, sin guardar antes. Con el campo oculto, guardar la página MUST conservar el valor guardado y MUST NOT exigir ni validar el campo.

#### Scenario: Panel apagado
- **WHEN** el interruptor "Panel de clientes activo" está apagado
- **THEN** la pestaña Clientes no muestra la anticipación mínima

#### Scenario: Encender el interruptor
- **WHEN** el usuario enciende "Panel de clientes activo" sin guardar
- **THEN** el campo de anticipación aparece con el valor guardado

#### Scenario: Guardar con el panel apagado
- **GIVEN** la anticipación guardada en 48 y el panel de clientes apagado
- **WHEN** el usuario guarda la página sin mostrar el campo
- **THEN** la anticipación sigue en 48

#### Scenario: Pedido manipulado sin permiso
- **GIVEN** un usuario sin el permiso del panel de clientes
- **WHEN** guarda Parámetros enviando otra anticipación
- **THEN** la anticipación guardada no cambia

### Requirement: Configurar el límite de pasajeros por venta
La sección "Pasajeros por venta" de la pestaña Venta SHALL ofrecer el campo "Máximo de pasajeros por venta", que muestra el valor guardado y, sin configurar, 4. El campo MUST ser obligatorio y aceptar solo números enteros de 1 a 8, con los errores en español con voseo. Cambiar el límite MUST NOT modificar ventas ya emitidas.

#### Scenario: Valor inicial
- **WHEN** nadie configuró el límite y un usuario con el permiso abre la pestaña Venta
- **THEN** el campo muestra 4

#### Scenario: Cambiar el límite
- **WHEN** un usuario con el permiso escribe 6 y guarda
- **THEN** el parámetro queda en 6 y la venta ofrece de 1 a 6 pasajeros

#### Scenario: Valor fuera de rango
- **WHEN** el usuario escribe 0 o 9 y guarda
- **THEN** no se guarda ningún parámetro y el campo muestra el error debajo, en español

#### Scenario: Valor con decimales
- **WHEN** el usuario escribe 2,5 y guarda
- **THEN** no se guarda ningún parámetro y el campo indica que tiene que ser un número entero

#### Scenario: Campo vacío
- **WHEN** el usuario deja el campo vacío y guarda
- **THEN** no se guarda ningún parámetro y el campo pide ingresar la cantidad

#### Scenario: Ventas ya emitidas
- **GIVEN** una venta emitida con 4 pasajeros
- **WHEN** el límite baja a 2
- **THEN** la venta y sus 4 boletos siguen iguales

### Requirement: Permiso para configurar el límite de pasajeros por venta
Solo un usuario con el permiso "Configurar límite de pasajeros por venta" (`settings.passenger_limit`) del módulo Configuración MUST ver la sección "Pasajeros por venta" y cambiar el parámetro. Si quien guarda no tiene el permiso, el límite MUST quedar como estaba, aunque el pedido traiga otro valor o no lo traiga.

#### Scenario: Sin el permiso
- **WHEN** un usuario con `settings.manage` pero sin el permiso del límite de pasajeros abre la pestaña Venta
- **THEN** no ve la sección "Pasajeros por venta"

#### Scenario: Guardar sin el permiso conserva el límite
- **GIVEN** el límite de pasajeros por venta en 6
- **WHEN** un usuario sin el permiso cambia las horas de venta a 8 y guarda
- **THEN** las horas de venta quedan en 8 y el límite sigue en 6

#### Scenario: Pedido manipulado
- **GIVEN** el límite de pasajeros por venta en 4
- **WHEN** un usuario sin el permiso guarda Parámetros enviando 8 como límite
- **THEN** los demás parámetros se guardan y el límite sigue en 4

#### Scenario: Permiso no asignado por defecto
- **WHEN** se sincronizan los permisos y roles del sistema
- **THEN** ni el rol Administrador ni el Vendedor reciben el permiso del límite de pasajeros, y se lo puede asignar desde la matriz de roles

### Requirement: Cobertura del día de hoy
Con "Precio fijo activo" prendido, la grilla SHALL tener al menos un período con "Desde" igual a hoy o anterior. Si al guardar no queda ninguno, ya sea al prender el interruptor, al borrar períodos o al mover su "Desde" hacia adelante, la página MUST mostrar en la grilla "Tiene que haber un precio vigente para hoy: cargá un período que empiece hoy o antes." y no guardar ningún parámetro.

#### Scenario: Prender solo con períodos futuros
- **GIVEN** hoy es el 21/11/2026
- **WHEN** el usuario prende "Precio fijo activo", carga un único período desde el 02/12/2026 y guarda
- **THEN** aparece el mensaje y no se guarda ningún parámetro

#### Scenario: Borrar el período vigente sin otro anterior
- **GIVEN** hoy es el 21/11/2026 y el precio fijo prendido con un período desde el 20/11/2026 y otro desde el 02/12/2026
- **WHEN** el usuario borra el período del 20/11/2026 y guarda
- **THEN** aparece el mensaje y los dos períodos siguen guardados

#### Scenario: Borrar el período vigente con uno anterior
- **GIVEN** hoy es el 21/11/2026 y el precio fijo prendido con períodos desde el 01/11/2026, el 20/11/2026 y el 02/12/2026
- **WHEN** el usuario borra el período del 20/11/2026 y guarda
- **THEN** se guarda y desde ese momento rige el período del 01/11/2026

#### Scenario: Período que empieza hoy
- **GIVEN** hoy es el 21/11/2026
- **WHEN** el usuario prende "Precio fijo activo", carga un único período desde el 21/11/2026 y guarda
- **THEN** se guarda

### Requirement: Migración del precio fijo a períodos
Al actualizar el sistema, si había montos de precio fijo cargados, el precio del boleto y el seguro SHALL convertirse en un único período con "Desde" igual al día de la actualización. Si estaba prendido, MUST seguir prendido y cobrando los mismos montos. Sin montos cargados, la grilla MUST quedar vacía.

#### Scenario: Precio fijo prendido antes de actualizar
- **GIVEN** el precio fijo prendido con precio 5000 y seguro 800
- **WHEN** se actualiza el sistema el 21/11/2026
- **THEN** el precio fijo sigue prendido con un período desde el 21/11/2026 con boleto 5000 y seguro 800, y la venta cobra lo mismo que antes

#### Scenario: Precio fijo nunca configurado
- **GIVEN** nadie configuró el precio fijo
- **WHEN** se actualiza el sistema
- **THEN** el interruptor sigue apagado y la grilla no tiene períodos

### Requirement: Confirmación al borrar un período de precio
Borrar una fila de la grilla "Períodos de precio" SHALL pedir siempre confirmación antes de quitarla. Si al cancelar no se confirma, la fila MUST quedar como estaba. Como con cualquier cambio de la página, el borrado se aplica recién al guardar.

#### Scenario: Confirmar el borrado
- **GIVEN** el precio fijo prendido con dos períodos
- **WHEN** el usuario toca borrar en uno y confirma
- **THEN** la fila se quita de la grilla, y al guardar deja de existir

#### Scenario: Cancelar el borrado
- **GIVEN** el precio fijo prendido con dos períodos
- **WHEN** el usuario toca borrar en uno y cancela
- **THEN** la grilla sigue con los dos períodos

### Requirement: Aviso de boletos anteriores que dependen del período
Si al borrar un período existen boletos de ida sin modo de precio registrado, no eliminados, vendidos dentro del rango de ese período y con su ida o su vuelta todavía por viajar o sin fecha, la confirmación MUST avisar cuántos son y que van a tomar el seguro de otro período. El rango va desde su "Desde" hasta el día anterior al período siguiente de la grilla; si es el más antiguo, incluye también las ventas anteriores. Sin esos boletos, la confirmación MUST ser la simple.

#### Scenario: Período con boletos anteriores por viajar
- **GIVEN** un período desde el 01/11/2026 y otro desde el 20/11/2026, y 3 boletos de ida sin modo de precio vendidos el 10/11/2026 para viajes del 15/12/2026
- **WHEN** el usuario toca borrar el período del 01/11/2026
- **THEN** la confirmación avisa que 3 boletos vendidos en ese período van a tomar el seguro de otro período

#### Scenario: Boletos anteriores ya viajados
- **GIVEN** un período desde el 01/11/2026 y otro desde el 20/11/2026, y solo boletos sin modo de precio vendidos el 10/11/2026 para viajes ya realizados, solo ida
- **WHEN** el usuario toca borrar el período del 01/11/2026
- **THEN** aparece la confirmación simple, sin el aviso

#### Scenario: Ida viajada con vuelta por viajar
- **GIVEN** un período desde el 01/11/2026 y otro desde el 20/11/2026, y una ida y vuelta sin modo de precio vendida el 10/11/2026 cuya ida ya viajó y cuya vuelta es el 15/12/2026
- **WHEN** el usuario toca borrar el período del 01/11/2026
- **THEN** la confirmación avisa que 1 boleto va a tomar el seguro de otro período

#### Scenario: Boleto anterior sin fecha
- **GIVEN** un período desde el 01/11/2026 y otro desde el 20/11/2026, y un boleto sin modo de precio vendido el 10/11/2026 sin fecha asignada
- **WHEN** el usuario toca borrar el período del 01/11/2026
- **THEN** la confirmación muestra el aviso con 1 boleto

#### Scenario: Período más antiguo con ventas anteriores
- **GIVEN** el período más antiguo desde el 20/11/2026 y un boleto sin modo de precio vendido el 10/10/2026 para un viaje futuro
- **WHEN** el usuario toca borrar el período del 20/11/2026
- **THEN** la confirmación muestra el aviso con ese boleto

#### Scenario: Solo boletos con modo registrado
- **GIVEN** un período con boletos vendidos solo después de este cambio, registrados como "fijo" o "manual"
- **WHEN** el usuario toca borrar ese período
- **THEN** aparece la confirmación simple, sin el aviso

#### Scenario: Boletos anteriores eliminados
- **GIVEN** un período cuyos únicos boletos sin modo de precio por viajar están eliminados
- **WHEN** el usuario toca borrar ese período
- **THEN** aparece la confirmación simple, sin el aviso

### Requirement: Precio obligatorio para las clases en uso
Con "Precio fijo activo" prendido, al guardar SHALL exigirse precio en el período vigente y en todos los futuros para cada clase asignada a algún asiento activo. Los períodos pasados MUST NOT exigirlo. Una clase del catálogo sin asientos puede quedar sin precio.

#### Scenario: Clase en uso sin precio en el vigente
- **GIVEN** la clase "Planta baja" asignada a asientos activos
- **WHEN** el usuario deja vacío "Planta baja" en el período vigente y guarda
- **THEN** el campo muestra "Planta baja está asignada a asientos: cargá su precio." y no se guarda ningún parámetro

#### Scenario: Clase en uso sin precio en un período futuro
- **GIVEN** la clase "Planta baja" asignada a asientos activos
- **WHEN** el usuario carga un período futuro sin precio de "Planta baja" y guarda
- **THEN** el campo de ese período muestra el mismo mensaje y no se guarda ningún parámetro

#### Scenario: Período pasado sin precio de clase
- **GIVEN** la clase "Planta baja" asignada a asientos activos y un período pasado sin su precio
- **WHEN** el usuario guarda con "Planta baja" cargada en el período vigente
- **THEN** se guarda y el período pasado sigue sin ese precio

#### Scenario: Clase sin asientos
- **GIVEN** la clase "Cama" en el catálogo sin asientos asignados
- **WHEN** el usuario guarda sin precio de "Cama"
- **THEN** se guarda normalmente

### Requirement: Períodos existentes al agregar las clases
Al actualizar el sistema, los períodos de precio existentes SHALL conservar su "Desde", su "Precio del boleto" y su "Seguro para menores", sin precio de clases. La venta MUST cobrar los mismos montos que antes mientras ningún asiento tenga clase.

#### Scenario: Actualización con precio fijo prendido
- **GIVEN** el precio fijo prendido con un período desde el 20/11/2026 con boleto 16000 y seguro 6000
- **WHEN** se actualiza el sistema
- **THEN** el período sigue con boleto 16000 y seguro 6000, y la venta sigue cobrando 16000

### Requirement: Período con clases borradas
Si se borra una clase del catálogo, los períodos SHALL dejar de mostrar su columna al abrir la página, y al guardar MUST dejar de guardar su precio. Los boletos vendidos con esa clase MUST conservar su precio registrado.

#### Scenario: Borrar una clase sin asientos
- **GIVEN** períodos con precio para "Cama" y la clase "Cama" borrada del catálogo
- **WHEN** un usuario abre la pestaña Venta y guarda
- **THEN** la grilla no muestra "Cama" y los boletos vendidos en "Cama" siguen con su precio
