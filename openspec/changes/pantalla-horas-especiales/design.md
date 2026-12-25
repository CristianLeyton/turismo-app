# Design

## Context

Motivación en `proposal.md`. Lo que condiciona el enfoque:

- `ScheduleSpecialTimesService` ya calcula, valida, guarda, deshace y lista los boletos. `plan()` recibe un lapso y paradas **por nombre**, y su resultado incluye todas las paradas.
- La tabla guarda una fila por parada; la pantalla necesita una por fecha y servicio.
- `main` es producción de Sofía Turismo y el hosting publica solo lo que se sube ahí. `desarrollo` tiene cambios que no pueden ir todavía.
- En Sofía, la llegada del horario (23:00 a Tartagal, 22:30 a Orán) no coincide con la hora calculada de la última parada (23:30 y 23:00). El boleto imprime la primera.

## Goals / Non-Goals

**Goals:**
- Una sola implementación de las reglas para comando y pantalla.
- Un diff aislado, casi todo en archivos nuevos, que se integre sin conflictos a las tres ramas.
- Que se pueda usar desde el celular.

**Non-Goals:**
- Cambiar cómo se leen o se guardan las horas especiales.
- Tocar el comportamiento del comando.

## Decisions

### Recurso en Destinos, con modales
`SpecialTimeResource` en `Clusters/Locations/Resources/SpecialTimes/`, con `ManageRecords` como el resto de los ABM. Va junto a Rutas porque es una excepción de sus horarios.

- *Alternativa, una acción dentro de cada horario:* obliga a entrar ruta por ruta y no deja ver todo lo que cambia el 31.
- *Alternativa, la pestaña Calendario de Parámetros:* define cuándo hay servicio, no a qué hora, y guarda todo el formulario junto.

### Una fila por fecha y servicio sin tabla nueva
La consulta del listado se queda con el menor `id` de cada `(date, schedule_id)`. Son registros reales, así que ordenar, filtrar y paginar funciona normalmente. El guardado reemplaza las filas y cambia esos ids, por lo que las acciones trabajan siempre con la fecha y el horario del registro, no con su id.

- *Alternativa, una tabla cabecera:* más prolija, pero suma una migración y mover lo ya cargado en producción sin beneficio visible hoy.

### Formulario en dos pasos
Un asistente en modal: **Horas** (fecha, servicio y paradas) y **Revisar** (cambios y pasajeros). Al cambiar la salida, las demás paradas se mueven la diferencia con la salida anterior (`moveWithDeparture()`), así no se pierden las correcciones. Un interruptor permite cambiar solo la salida.

- *Alternativa descartada tras la auditoría de uso, "Adelantar / Atrasar" con horas, minutos y un botón:* la empresa informa una hora de salida, no un lapso, y si se olvidaba el botón el lapso escrito no se aplicaba.

Los errores de una parada (`SpecialTimeException`) se muestran debajo de ella. Una fecha sin servicio avisa pero no bloquea: hay quien puede vender esos días.

El guardado vuelve a calcular y validar en el servidor: el paso de revisión no es una garantía.

### `planFromTimes()` en el servicio existente
Recibe la hora de cada parada por `location_id`, reutiliza las validaciones de orden y de día de `plan()` y devuelve **solo las paradas que cambian**. Se extrae la validación común; `plan()` conserva su firma y su resultado.

Guardar solo lo que cambia evita una trampa: si se guardaran todas, corregir Güemes convertiría la llegada en 23:30 "especial" y el boleto pasaría de 23:00 a 23:30 sin que nadie lo pidiera.

En la última parada, si la hora calculada y la del boleto difieren, el formulario lo aclara ("Hoy el boleto muestra 23:00"). No se usa 23:00 como habitual porque quedaría igual o antes que la parada previa y ninguna carga pasaría la validación de orden.

### Permiso propio
`schedules.special_times`, "Cambiar horas de una fecha", dentro del módulo Horarios. Una `ScheduleSpecialTimePolicy` responde a todas las acciones con ese único permiso. No reutiliza `schedules.update`: ese cambia las horas de todos los días, y conviene poder delegar solo la excepción.

### Pasajeros con datos existentes
Usa `tickets()` del servicio y suma la venta y su usuario para mostrar el vendedor: en la primera carga real, 15 de 18 pasajeros no tenían teléfono. Los datos se muestran en un modal, sin exportarlos ni escribirlos en logs.

### Sin clases CSS nuevas
Se arma con componentes de Filament. Si hiciera falta una vista propia, usa clases que ya están en el tema, así el despliegue no depende de compilar assets.

## Risks / Trade-offs

- [Dos personas editan la misma fecha a la vez] → Gana la última; el guardado es una transacción y nunca deja horas mezcladas. Conserva los registros de las paradas que siguen, para que el listado abierto de la otra persona siga funcionando.
- [Se cambia el horario habitual o el recorrido después de cargar una fecha] → Las horas especiales guardadas no se recalculan: hay que abrirlas y revisarlas.
- [Se vende un boleto entre la revisión y el guardado] → La lista de pasajeros se consulta de nuevo cada vez que se abre.
- [Un usuario con permiso cambia un viaje vendido por error] → Revisión con cantidad de boletos, permiso apagado por defecto y vuelta atrás en un paso.
- [Conflicto con `desarrollo` en `Permissions.php`] → Es una línea en otro módulo; la suite se corre en las dos ramas.
- [La rama se sube a `main` antes de tiempo] → Se publica sola en Sofía. Se pushea únicamente con el visto bueno.

## Migration Plan

1. **Local:** implementar y probar en `turismo-app-horarios` con la suite; integrar a `desarrollo` y probar en el navegador.
2. **Pruebas:** desplegar en `transporte.leogix.net`, correr `permissions:sync` y `optimize:clear` + `optimize`.
3. **Visto bueno** del usuario.
4. **Producción de Sofía:** backup, push a `main` (el hosting lo toma solo), `permissions:sync` y cachés. Verificar que lo cargado para el 31/12/2026 aparece en el listado y no cambió.
5. **Don Esteban:** cuando su rama se actualice.

**Volver atrás:** revertir el merge. No hay migraciones y las horas cargadas siguen rigiendo; el comando permite deshacerlas.
