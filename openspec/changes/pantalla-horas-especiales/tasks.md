# Tasks

## 1. Reglas compartidas

- [x] 1.1 Agregar `planFromTimes()` a `ScheduleSpecialTimesService` extrayendo la validación común; tests de horas por parada, solo paradas que cambian, nada para guardar, orden, cambio de día y fecha pasada
- [x] 1.2 Verificar que `plan()` y el comando no cambiaron: pasan sin tocar `ScheduleSpecialTimesCommandTest` y `ScheduleSpecialTimesTest`

## 2. Permiso

- [x] 2.1 Agregar `schedules.special_times` al catálogo y crear `ScheduleSpecialTimePolicy`; tests de que Administrador y Vendedor no lo traen por defecto y Super Administrador sí

## 3. Listado

- [x] 3.1 Crear `SpecialTimeResource` en Destinos con una fila por fecha y servicio, horas habituales y del día, y filtro de próximas; tests de agrupación, orden, fechas pasadas y carga hecha por comando
- [x] 3.2 Aplicar el acceso; tests de sección oculta y acceso directo rechazado sin permiso, y de acceso a Destinos con ese único permiso

## 4. Carga y edición

- [x] 4.1 Paso Horas: fecha, servicio, adelantar/atrasar y hora por parada con la habitual al lado; tests de lapso aplicado dos veces, corrección puntual, servicios inactivos y aclaración de la llegada
- [x] 4.2 Paso Revisar y guardado; tests de cancelar sin guardar, cantidad de boletos, errores que conservan lo escrito y horas guardadas
- [x] 4.3 Editar una carga y avisar cuando la fecha y el servicio ya tenían horas; tests de reemplazo completo

## 5. Pasajeros y deshacer

- [x] 5.1 Acción "Pasajeros a avisar" con teléfono, parada, hora nueva y vendedor; tests con y sin teléfono y sin boletos
- [x] 5.2 Acción "Volver a las horas habituales" con confirmación; tests de que solo afecta a ese servicio y no está en fechas pasadas
- [x] 5.3 Menú de acciones para celular según `filament-ui`; test de configuración de la tabla

## 6. Documentación

- [x] 6.1 Actualizar la sección de horas especiales de `docs/deploy.md` con la pantalla y el permiso; verificar que los pasos coinciden con los textos del panel

## 7. Integración

- [x] 7.1 Correr Pint y la suite completa en la rama
- [x] 7.2 Integrar a `desarrollo` y correr ahí la suite completa
- [x] 7.3 Probar en el navegador local, en escritorio y en tamaño celular: cargar, editar, ver pasajeros y deshacer, comparando un boleto del 30/12 y uno del 31/12

## 8. Auditoría de uso

- [x] 8.1 Reemplazar "Adelantar / Atrasar" por mover las paradas al cambiar la salida; tests de correcciones conservadas, solo la salida y cambio de día
- [x] 8.2 Mostrar cada error en su parada y avisar los días sin servicio; tests de ambos
- [x] 8.3 Compactar revisión y pasajeros en celular, con teléfono para llamar; medir a 390 px
- [x] 8.4 Conservar los registros al guardar; test de un listado abierto mientras otra persona guarda

## Workflow follow-up

- Desplegar en `transporte.leogix.net` y pedir el visto bueno.
- Desplegar en producción de Sofía Turismo según `design.md`.
- Archivar `horarios-especiales-por-fecha` y después este cambio.
