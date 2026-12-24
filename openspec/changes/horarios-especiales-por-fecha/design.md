# Design

## Context

Motivación en `proposal.md`. Condiciones que definen el enfoque:

- La hora de una parada es `schedule.departure_time + offset` (`RouteStop::getDepartureTimeForSchedule()` y `getArrivalTimeForSchedule()`). Esas funciones reciben el horario, no la fecha.
- Unos 25 lugares leen `$trip->schedule->departure_time` directamente, varios en vistas.
- Los viajes se buscan por fecha y `schedule_id` (`Trip::findOrCreateForBooking()`). Usar otro horario o ruta para el 31 crearía un segundo viaje y permitiría vender dos veces un asiento.
- Producción de Sofía Turismo corre `main` en fc4e7b9 (verificado el 2026-12-24, sin migraciones pendientes). `desarrollo` está más adelante, con cambios que no pueden ir todavía.
- La base local ya tiene las migraciones de `desarrollo` (sin `seats.seat_type`), y en `main` se versiona `.freebuff/`, que en `desarrollo` es un archivo local ignorado.

## Goals / Non-Goals

**Goals:**
- Un solo punto que resuelva la hora según la fecha, para que ninguna pantalla quede con la hora vieja.
- Que sin horas cargadas el comportamiento sea idéntico al actual.
- Un diff chico que se integre a `main`, `desarrollo` y `don-esteban`.

**Non-Goals:**
- Cambiar cómo se guardan las horas habituales.
- Mostrar horas especiales en el cuadro general "paradas y horarios" de la venta, que no tiene fecha.

## Decisions

### Tabla `schedule_special_times`
Columnas `date`, `schedule_id`, `location_id`, `time`; única por `(date, schedule_id, location_id)`; modelo `ScheduleSpecialTime`. Guarda la hora final y no un desplazamiento: es lo que manda la empresa, y repetir la carga no vuelve a correr las horas.

- *Alternativa, JSON en `settings`* (como las excepciones de servicio): evita la migración, pero no tiene unicidad ni claves foráneas, y la pantalla futura tendría que migrarlo.
- *`location_id` y no `route_stop_id`:* las horas ya se buscan por localidad, y así sobreviven a que se elimine y recree una parada.

### El horario "sabe" su fecha: `Schedule::forDate($date)`
Devuelve una copia del horario con las horas especiales de esa fecha, con `departure_time` y `arrival_time` ya reemplazados por los de la primera y la última parada. Sin horas especiales devuelve el mismo horario. `RouteStop` consulta primero la hora especial que lleva el horario recibido.

`Trip` devuelve su `schedule` pasado por `forDate(trip_date)`. Con eso, todos los lugares que parten de un viaje (boletos, PDF, listados, lista de pasajeros) quedan resueltos sin tocarlos.

- *Alternativa, agregar un parámetro `$date` a cada función:* obliga a tocar todos los usos, y uno olvidado muestra la hora vieja sin ningún error.
- La copia sincroniza sus atributos originales: si alguien la guarda, no escribe las horas especiales sobre el horario habitual. Lleva test propio.

### Donde todavía no hay viaje, la fecha se pasa a mano
Usan `forDate()` con la fecha elegida: `SaleCutoff::blockReasonForSchedule()`, `ClientAdvanceNotice::departureAt()`, `TripTimesService::getLegTimes()` (usa el horario del viaje si lo hay) y, en los formularios de venta, reprogramación y clientes, las etiquetas del selector, el aviso de salida pasada y la comparación de vuelta en el mismo día.

### Lectura una vez por request
Un servicio `scoped` carga las horas especiales al primer uso y las reutiliza; se vacía cuando se guarda o borra una. La tabla va a tener pocas filas, y así los listados no hacen una consulta por viaje.

### Comando `horarios:especiales`
```
php artisan horarios:especiales 2026-12-31 6 --minutos=-150 --parada="Gral. Güemes=14:45" --simular
php artisan horarios:especiales 2026-12-31 6 --deshacer
```
El segundo argumento es el id del horario. Calcula siempre desde las horas habituales, guarda todas las paradas en una transacción y muestra antes/después y los pasajeros a avisar. El cálculo, las validaciones, el guardado y el deshacer viven en un servicio aparte; el comando solo lo llama. Así la pantalla futura usa las mismas reglas sin reescribirlas. Los teléfonos salen solo por consola: no se escriben en logs ni archivos.

### Ramas y prueba local
El código se hace en un worktree aparte desde fc4e7b9, en la rama `horarios-especiales-por-fecha`, y ahí corren los tests (SQLite en memoria). Cambiar de rama en la carpeta principal pisaría la base local de `.freebuff`, y el código de `main` no funciona con la base local actual. La prueba en el navegador se hace en `desarrollo`, después de integrar la rama.

## Risks / Trade-offs

- [La versión probada en `transporte.leogix.net` (`desarrollo`) no es la que va a producción (`main`)] → La suite completa se corre en las dos, y en producción se verifica con boletos reales antes de avisar.
- [Un lugar que lea `schedules` por SQL no ve la hora especial] → Hay dos: `AffectedTickets` (un contador de aviso) y el orden del próximo viaje del cliente (solo importa con dos viajes el mismo día). Se aceptan.
- [Boletos impresos o PDF ya descargados con la hora vieja] → Hay que avisar a los pasajeros; el comando da la lista.
- [Se venden boletos del 31 entre la simulación y el aviso] → Volver a listar los pasajeros después de cargar.
- [Entre traer el código y migrar, falta la tabla] → El deploy se hace en modo mantenimiento.

## Migration Plan

1. **Pruebas:** integrar a `desarrollo`, desplegar en `transporte.leogix.net`, migrar y cargar el 31/12 con los ids de horario de esa base.
2. **Visto bueno** del usuario y de la empresa sobre las dos tablas de horas.
3. **Producción de Sofía Turismo:** backup, `down`, mergear la rama a `main` y traerla, `migrate --force`, cachés, `up`. El PHP de SSH es 8.2: usar `/opt/alt/php84/usr/bin/php`.
4. Simular, revisar, cargar los horarios 6 y 4, y verificar un boleto del 31 y uno del 30.
5. **Don Esteban:** integrar a `don-esteban` y desplegar después, sin urgencia.

**Volver atrás:** `--deshacer` recupera las horas habituales al instante. Si falla el código, se revierte el merge; la tabla puede quedar, porque nadie más la usa.
