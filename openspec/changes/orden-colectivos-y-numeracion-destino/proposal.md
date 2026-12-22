# Proposal

## Why

La venta ordena los colectivos por nombre y preselecciona el primero, así que un colectivo nuevo ("Interno 300") desplaza al habitual ("Interno 500") en cada venta. Además, Destino numera las paradas con saltos cuando la ruta tiene paradas eliminadas: en Don Esteban pasa de "39 · Cruce Lomas" a "43 · Burzaco".

## What Changes

- El selector de colectivo de la venta y su valor por defecto siguen la fecha de creación: el último creado queda último.
- Destino numera cada parada por su posición entre las paradas vigentes de la ruta, igual que Origen.
- Los demás listados y filtros de colectivos del panel siguen ordenados por nombre.

## Capabilities

### New Capabilities

Ninguna.

### Modified Capabilities

- `ticket-sale`: orden y preselección del selector de colectivo; numeración de Destino con paradas eliminadas.

## Impact

- `app/Filament/Resources/Tickets/Schemas/TicketForm.php` y sus tests.
- Sin migraciones, permisos ni build. No modifica datos de rutas ni paradas.
- Una empresa cuyo primer colectivo por nombre no sea el más viejo cambia de preseleccionado: en Sofía Turismo se ajusta la fecha de creación de "Tartagal - Salta" al desplegar.
