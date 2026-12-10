# Tareas

## 1. Lectura de los días por ruta

- [x] 1.1 Agregar a `Setting` la constante `ROUTE_WEEKDAYS` (`service_days.route_weekdays`) y `routeWeekdays()`, que devuelve un mapa ruta → días normalizados (enteros 1 a 7, sin repetir, ordenados), descarta entradas inválidas y, sin la clave, devuelve `[]`. Actualizar el PHPDoc de `serviceWeekdays()`: ahora son los días por defecto
- [x] 1.2 En `ServiceDays`, resolver los días de cada ruta con un helper `weekdaysFor()`: los configurados si la ruta los tiene (aunque estén vacíos), si no los días por defecto, y sin ruta los días por defecto. Pasar el mapa a `evaluate()` y `evaluateAny()`, y leerlo una sola vez en `hasService`, `hasServiceForAnyRoute` y `disabledDatesBetween`. Actualizar el PHPDoc de la clase
- [x] 1.3 Tests en `ServiceDaysTest`: ruta configurada contra ruta no configurada, ruta sin días con una excepción "con servicio", excepción "sin servicio" sobre los días de la ruta, ruta nueva con los días por defecto, tramo con una ruta configurada y otra no, `disabledDatesBetween` con días por ruta, y `routeWeekdays()` con datos inválidos y sin la clave

## 2. Configuración en Parámetros > Calendario

- [x] 2.1 Reemplazar el `CheckboxList` de los días generales por un `CheckboxList` por ruta (`route_weekdays.{id}`), con las rutas de `exceptionRouteOptions()` como labels, los siete días en una fila, sin `required`, el helperText del diseño y "Todavía no hay rutas." sin rutas. Cambiar `service_weekdays` por `route_weekdays` en `TAB_FIELDS['Calendario']`
- [x] 2.2 Cargar `route_weekdays` en `getFormData()` (días guardados o días por defecto, como strings) y guardarlo en `save()` solo con el permiso de calendario, para todas las rutas listadas, sin escribir `service_days.weekdays`
- [x] 2.3 Excepciones: `collapsible()`, plegar al cargar solo las que ya tienen fecha, `itemLabel()` con el formato "Lun 21/12/2026 · Con servicio · Ruta, Ruta" ("Todas las rutas" sin rutas, "Nueva excepción" sin fecha) y `->live()` en fecha, tipo y rutas
- [x] 2.4 Actualizar en `TicketSettingsTest` los tests de los días generales (`service_weekdays` y "Elegí al menos un día con servicio.") a la lista por ruta
- [x] 2.5 Tests nuevos en `TicketSettingsTest`: la pestaña lista todas las rutas no eliminadas con las inactivas marcadas y sin sección de días generales, una ruta no configurada aparece con los días por defecto, guardar días de una ruta, guardar una ruta sin días, una ruta eliminada desaparece al guardar, sin el permiso no cambia nada, y los resúmenes de las excepciones (con rutas y para todas las rutas)

## 3. Venta, panel de clientes y crear viaje

- [x] 3.1 Test en `ServiceDaysSaleTest`: una ruta sin días solo ofrece sus horarios y habilita el calendario en la fecha con su excepción "con servicio", y el calendario de ida del tramo se deshabilita los días que ninguna ruta tiene configurados
- [x] 3.2 Tests en `ClientPanelTicketsTest` y `ServiceDaysTripFormTest`: el panel de clientes y crear viaje respetan los días de la ruta

## 4. Cierre

- [x] 4.1 Correr `vendor/bin/pint --dirty --format agent` y la suite completa en paralelo
- [x] 4.2 Probar en el navegador en local: configurar días por ruta y excepciones, revisar los resúmenes y el pliegue (incluido que una excepción nueva no se pliegue sola al completarla), y vender con un vendedor sin el permiso en una ruta sin días (solo en la fecha habilitada)
- [x] 4.3 Revisar la pestaña Calendario con `/impeccable`, acordar con el usuario los ajustes y aplicarlos, con tests si cambian textos o campos (días como botones Lu–Do agrupados, resumen completo con motivo, dos rutas por fila en escritorio con sus próximas salidas, aviso de ruta sin días, tipo sin preselección, aviso sin rutas, confirmación al borrar, dos secciones con su hint en el encabezado)

## Workflow follow-up

- Commit en `dias-de-servicio-por-ruta`, merge a `don-esteban` (build commiteado si cambia), push y deploy: `git pull`, `php artisan optimize:clear` y `php artisan optimize`.
- En producción, con las rutas del refuerzo todavía inactivas:
  - Días de las rutas normales: ida martes y viernes, vuelta miércoles y sábado. Quitar las excepciones que pasan a sobrar. Es necesario: el 23 y el 30 hoy tienen una excepción "sin servicio" para la ida normal y cada fecha admite una sola excepción, así que hay que quitarlas para poder habilitar la vuelta del refuerzo.
  - Rutas del refuerzo sin ningún día.
  - "Con servicio" el 21 y el 28 para la ida del refuerzo (el 28, sumándola a la excepción que ya existe para la vuelta normal) y el 23 y el 30 para la vuelta del refuerzo.
  - Revisarlo contra el afiche (incluido el jueves 17, que con ida martes y viernes necesita su excepción si sale) y recién después reactivar las rutas del refuerzo.
- Merge a `desarrollo`, suite completa y push.
- Archivar con `/opsx:archive dias-de-servicio-por-ruta` en `desarrollo`.
