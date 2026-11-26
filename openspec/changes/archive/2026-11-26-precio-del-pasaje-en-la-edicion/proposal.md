# Proposal

## Why

En la edición de un ida y vuelta, el campo "Precio" muestra el precio del pasaje, la suma de los dos boletos. En el resto del sistema cada boleto muestra el precio de su tramo. Un usuario que edita un boleto "fijo" (con el permiso "Editar precio fijo") puede escribir el precio del tramo creyendo que es el del boleto. Ese monto se reparte entre los dos tramos y el pasaje queda cobrando la mitad.

Además, con el precio fijo apagado, agregar o quitar el menor no cambia el precio y el boleto sigue siendo "fijo". Si después se prende el precio fijo y se vuelve a cambiar el menor, el sistema suma o resta un seguro que nunca se había cobrado: un boleto de $70.000 pasa a $65.000 o a $80.000, y Ventas cambia en el día de la venta original.

## What Changes

- En un ida y vuelta, el campo de la edición se llama "Precio del pasaje (ida y vuelta)". Con un solo boleto sigue siendo "Precio".
- Debajo del campo se ve el reparto en vivo, "Ida N° X: $… · Vuelta N° Y: $…", con la regla de reparto de siempre:
  - Si el campo está bloqueado o tiene el mismo monto que el pasaje, muestra los precios actuales de cada boleto.
  - Si está vacío o con un valor inválido, el reparto no se muestra.
- Se saca del campo de precio el aviso "Se aplica a todo el pasaje: también cambia en el boleto…". El reparto ya nombra los dos boletos. El aviso queda en "Método de pago".
- Quien tiene "Editar precio fijo" sigue viendo "Precio fijo. Si lo cambiás, el pasaje pasa a precio manual."
- El resumen de confirmación no cambia: sigue mostrando una línea por boleto.
- **Cambio de comportamiento:** con el precio fijo apagado, agregar o quitar el menor en un boleto que no es "manual" deja todo el pasaje registrado como "manual". El precio sigue sin cambiar solo. Al volver a prender el precio fijo, ese pasaje ya no suma ni resta el seguro.

## Capabilities

### New Capabilities

Ninguna.

### Modified Capabilities

- `ticket-leg-price`:
  - "Edición del precio por pasaje": nombre del campo y reparto en vivo.
  - "Aviso de edición por pasaje": el aviso queda solo en "Método de pago".
  - "El precio editado a mano pasa a modo manual": cambiar solo el menor con el precio fijo apagado ahora sí pasa el pasaje a "manual".
- `ticket-fixed-price`:
  - "Ajuste del seguro al editar el menor": el escenario "Precio fijo apagado" registra el pasaje como "manual".
  - Nuevo escenario sobre prender y apagar el precio fijo.

## Impact

- `app/Filament/Resources/Tickets/Pages/EditTicket/EditTicketForm.php`: etiqueta y reparto en vivo del campo de precio. El campo pasa a `live` con debounce. Se saca `passageNotice` del texto de ayuda del precio.
- `app/Filament/Resources/Tickets/Pages/EditTicket.php`: al guardar, cambiar el menor con el precio fijo apagado pasa el pasaje a "manual".
- Tests:
  - `tests/Feature/TicketFixedPriceEditTest.php`: se ajusta `test_con_el_permiso_desde_la_vuelta_se_edita_el_pasaje`, que hoy busca el aviso del pasaje bajo el precio.
  - `tests/Feature/TicketEditTest.php`.
- No hay migraciones ni permisos nuevos.
- Ventas no cambia de lógica: sigue sumando `tickets.price` por día de venta.
