# Proposal

## Why

Las horas especiales de una fecha ya funcionan, pero solo se cargan con un comando en el servidor: cada pedido depende de quien tiene acceso técnico. Con una pantalla, cada empresa resuelve sola un feriado o una víspera.

## What Changes

- Sección nueva **Horas especiales** en Configuración > Destinos, con el listado de fechas y servicios que tienen horas cambiadas.
- **Cargar y editar:** se elige fecha y servicio, se adelanta o atrasa todo el recorrido y se corrige la hora de cualquier parada, viendo siempre la hora habitual al lado.
- **Revisar antes de guardar:** qué paradas cambian y cuántos pasajeros ya tienen boleto.
- **Pasajeros a avisar:** nombre, teléfono, parada, hora nueva y quién les vendió, disponible también después de guardar.
- **Volver a las horas habituales** con una confirmación.
- Permiso nuevo, "Cambiar horas de una fecha", apagado por defecto para todos los roles salvo Super Administrador.

El comando actual sigue funcionando igual y comparte los mismos datos.

Fuera de alcance:

- Avisar automáticamente a los pasajeros, por WhatsApp u otro medio.
- Cargar varias fechas o servicios de una sola vez.
- Pasar una salida a otro día (cruzar la medianoche).
- Registrar qué usuario cargó cada cambio.
- Corregir las horas habituales de llegada que no coinciden con la última parada (ver `design.md`).

## Capabilities

### New Capabilities

Ninguna.

### Modified Capabilities

- `special-times`: se agrega la carga desde el panel, su permiso y la lista de pasajeros a avisar. La capacidad nace en el cambio `horarios-especiales-por-fecha`, terminado y sin archivar: hay que archivar aquel primero.

## Impact

- **Panel:** un recurso nuevo dentro de Destinos. No cambia ninguna pantalla existente.
- **Código:** un método nuevo en `ScheduleSpecialTimesService`, una policy y una acción en el catálogo de permisos.
- **Base de datos:** sin migraciones.
- **Despliegue:** `permissions:sync` y reconstruir cachés.
- **Ramas:** sale de `main`; después va a `desarrollo` y a `don-esteban`.
