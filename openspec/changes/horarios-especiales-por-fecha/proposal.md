# Proposal

## Why

La hora de cada parada sale de la ruta y del horario, sin mirar la fecha: no se puede cambiar un solo día sin cambiar todos los viajes, incluidos los ya vendidos. Sofía Turismo necesita adelantar dos servicios el 31/12/2026, y pedidos así se van a repetir en todas las empresas.

## What Changes

- Un horario puede tener **horas especiales** en una fecha: una hora por parada, que reemplaza a la habitual solo ese día.
- Todo lo que muestra o usa la hora de un viaje de esa fecha toma la hora especial: venta, cierre de ventas, boleto (panel, link y PDF), reprogramación, viajes, lista de pasajeros y panel de clientes. Vale también para los boletos ya vendidos, sin editarlos.
- Un comando carga las horas de una fecha (corriendo todo el recorrido un lapso y fijando paradas puntuales), con simulación, deshacer y el listado de pasajeros a avisar.
- Primer uso, 31/12/2026 en Sofía Turismo:
  - Salta → Tartagal: Salta 14:00, Güemes 14:45 y el resto 2 h 30 antes.
  - Salta → Orán: Salta 15:00, Güemes 15:45 y el resto 3 h antes.

Fuera de alcance:

- La pantalla para que cada empresa cargue las horas. Será otro cambio, sobre estos mismos datos.
- Avisar automáticamente a los pasajeros.
- Pasar un servicio a otro día (una salida que cruza la medianoche).
- Cambios en la Línea 3 y en los refuerzos: el 31/12 quedan como están (confirmado el 2026-12-24).

## Capabilities

### New Capabilities

- `special-times`: horas especiales por fecha, horario y parada; dónde rigen y cómo se cargan y se deshacen.

### Modified Capabilities

Ninguna. Las specs que hablan de la hora de salida (`client-advance-notice`, `ticket-leg-display`) siguen valiendo: cambia de dónde sale la hora, no la regla.

## Impact

- **Base de datos:** una tabla nueva. No cambia ninguna tabla ni boleto existente.
- **Código:** modelos `Schedule`, `Trip` y `RouteStop`; `SaleCutoff`, `ClientAdvanceNotice`, `TripTimesService`; formularios de venta, reprogramación y asignación de clientes; un comando nuevo.
- **Ramas:** sale de `main` (fc4e7b9), que es lo que corre en producción de Sofía Turismo, y se integra a `desarrollo` y `don-esteban`.
- **Deploy:** migración y cachés. Sin permisos, dependencias ni assets nuevos.
