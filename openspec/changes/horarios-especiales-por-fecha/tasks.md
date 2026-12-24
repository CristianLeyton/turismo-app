# Tasks

## 1. Preparación

- [x] 1.1 Crear un worktree con la rama `horarios-especiales-por-fecha` desde fc4e7b9 e instalar dependencias; verificar que la suite actual pase ahí y que la carpeta principal siga en `desarrollo` sin cambios

## 2. Horas especiales en los modelos

- [x] 2.1 Crear la migración, el modelo `ScheduleSpecialTime` (sin factory, como `Schedule` y `RouteStop`); verificar con un test que la combinación fecha, horario y parada no se puede repetir
- [x] 2.2 Implementar la lectura única por request y `Schedule::forDate()`; verificar con tests que otra fecha y otro horario no cambian, que guardar la copia no altera el horario habitual y que varios viajes no suman consultas
- [x] 2.3 Hacer que `RouteStop` y `Trip` usen la hora especial; verificar con tests la hora de subida y de bajada, la salida y llegada generales y una parada sin hora especial

## 3. Boletos y viajes

- [x] 3.1 Cubrir con tests el boleto vendido antes del cambio (panel, link y PDF), el ida y vuelta en fechas distintas, el listado de viajes y la lista de pasajeros con su PDF; corregir los lugares que muestren la hora habitual

## 4. Venta, reprogramación y clientes

- [x] 4.1 Pasar la fecha en `SaleCutoff`, `ClientAdvanceNotice` y `TripTimesService`; verificar con tests el cierre de ventas y la anticipación mínima con la hora especial
- [x] 4.2 Usar la fecha elegida en el selector, el aviso de salida pasada, la preselección y la vuelta en el mismo día de la venta; verificar con tests que selector, resumen y boleto coinciden
- [x] 4.3 Usar la fecha elegida en los selectores de la reprogramación y del panel de clientes; verificar con tests las etiquetas

## 5. Comando de carga

- [x] 5.1 Implementar el servicio de carga y el comando `horarios:especiales` que lo usa, con lapso, paradas puntuales, simulación, deshacer y pasajeros a avisar; verificar con tests las dos cargas del 31/12, la repetición, la simulación, el deshacer y cada rechazo de la spec
- [x] 5.2 Documentar el comando y el deploy en `docs/deploy.md`; verificar que los ejemplos corran tal como están escritos

## 6. Integración y prueba local

- [x] 6.1 Correr Pint y la suite completa en la rama y verificar que quede en verde
- [x] 6.2 Integrar la rama a `desarrollo`, resolver conflictos, revisar los usos de la hora que solo existen ahí y verificar que la suite completa quede en verde
- [x] 6.3 Migrar la base local, cargar el 31/12 y verificar en el navegador la venta (hasta la elección de asiento), un boleto ya vendido, su PDF y el listado de viajes, comparando con un viaje del 30/12

## Workflow follow-up

- Desplegar en `transporte.leogix.net`, cargar el 31/12 y mostrarlo.
- Con el visto bueno, desplegar en producción de Sofía Turismo según el Migration Plan, cargar los horarios 6 y 4, y entregar la lista de pasajeros a avisar.
- Integrar a `don-esteban` y desplegar cuando convenga.
- Archivar el cambio en `desarrollo`.
- Proponer la pantalla de carga como otro cambio.
