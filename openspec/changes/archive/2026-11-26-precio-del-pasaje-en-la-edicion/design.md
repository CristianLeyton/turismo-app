# Design

## Context

- La edición de boletos es `EditTicket` y su formulario está en `EditTicketForm`.
- El campo `price` se carga con `EditTicket::passagePrice()`, la suma de `Ticket::passageTickets()`.
- Al guardar, `passageEconomicChanges()` reparte el monto con `FixedTicketPrice::split()` y deja el pasaje en "manual" si el monto cambió.
- `fixedPriceAdjustment()` suma o resta el seguro del menor solo con el precio fijo prendido, y elige el monto según el `price_mode` de `pricingSource()`.
- Con el precio fijo apagado no hace nada. Ese es el hueco que describe proposal.md.
- En esta página los closures del schema no reciben `$record`: el boleto se lee del componente con `$livewire->getRecord()`, como ya hacen `priceHelperText()` y `passageNotice()`.

## Goals / Non-Goals

**Goals:**
- Que el campo diga qué monto representa y muestre, antes de guardar, cuánto queda en cada boleto.
- Que cambiar el menor con el precio fijo apagado deje el pasaje en un estado que el precio fijo no vuelva a tocar.

**Non-Goals:**
- No cambia el resumen de confirmación, el historial ni la notificación de guardado.
- No se agrega un aviso en el campo del menor para el caso del precio fijo apagado. Con el switch apagado el precio ya se maneja a mano, y el modo es un dato interno.
- No se corrigen pasajes que ya quedaron "fijo" con un menor agregado con el switch apagado. No hay forma de distinguirlos de los vendidos así, y el historial muestra el cambio del menor.
- No cambian la venta, Ventas ni el PDF.

## Decisions

### 1. Etiqueta y reparto en el mismo campo, sin componentes nuevos

- `->label()` pasa a ser un closure: "Precio del pasaje (ida y vuelta)" si `passageTickets()` tiene dos boletos y "Precio" si no.
- El reparto va en `->helperText()`, después del aviso del permiso, que ya vive ahí.
- Alternativa descartada: un `Text`/`Placeholder` aparte debajo de la grilla. Quedaría lejos del campo en el celular, porque la grilla tiene dos columnas con Método de pago al lado, y obligaría a replicar la lógica de visibilidad.

### 2. Reactividad con `live(debounce: 500)`

- El campo pasa a `->live(debounce: 500)`, para que el reparto se actualice mientras se escribe sin un pedido por tecla.
- `onBlur` no sirve: el usuario vería el reparto recién al salir del campo, que es justo cuando ya decidió.
- El closure del reparto lee el valor con `$get('price')`.

### 3. Regla de qué reparto mostrar

| Estado del campo | Qué muestra |
|---|---|
| Bloqueado (`isPriceLockedByFixedPrice`) | Precio actual de cada boleto |
| Mismo monto que `passagePrice()`, comparado en centavos como en `passageEconomicChanges()` | Precio actual de cada boleto |
| Monto válido distinto | `FixedTicketPrice::split(monto, 2)` |
| Vacío, no numérico o negativo | Nada |

- Con el mismo monto se muestran los precios actuales y no el reparto, porque guardar ese monto no reparte nada. Así un pasaje anterior sin repartir (156000 / 0) se ve como es.
- El orden ida/vuelta sale de `passageTickets()`, que ya ordena por `is_return_leg`.
- El formato de los montos es el de `TicketForm::money()`, que pasa a ser `public` para no duplicarlo por tercera vez.

### 4. El aviso del pasaje sale solo del precio

- `priceHelperText()` deja de concatenar `passageNotice()`.
- `passageNotice()` queda igual y lo sigue usando "Método de pago".

### 5. Consultas del pasaje memorizadas por pedido

- Con el campo `live`, cada re-render evalúa la etiqueta, el reparto y los dos avisos, y cada uno llama a `passageTickets()`, que es una consulta.
- Se agrega en `EditTicket` un `passage()` que guarda el resultado en una propiedad `protected`. Livewire no la persiste entre pedidos, así que se recalcula en cada pedido y nunca queda vieja después de guardar.

### 6. Menor con el precio fijo apagado → pasaje "manual"

- En `performSave()`, dentro de la misma transacción que ya pasa el pasaje a "manual" por un precio cambiado, la condición se amplía. Ahora también aplica si se cumplen las tres cosas:
  - el precio fijo está apagado;
  - el menor cambió;
  - el modo de `pricingSource()` del boleto editado no es "manual".
- Se usa `pricingSource()` y no `price_mode` del boleto por el caso de la vuelta de un pasaje anterior sin repartir: el modo lo tiene la ida. Es el mismo criterio que usa `fixedPriceAdjustment()`.
- El cambio de modo se aplica a todos los boletos vigentes de `passageTickets()`, igual que con un precio a mano, para que los dos tramos sigan con el mismo modo.
- Alternativa descartada: guardar en el boleto que el seguro "no se cobró", para que el precio fijo lo ignore después. Agrega un estado nuevo para un caso que "manual" ya resuelve, y "manual" es lo que el usuario eligió para cualquier edición que se aparta de la grilla.
- No se registra en el historial: el modo nunca se registró, y el cambio del menor ya queda con su motivo.

## Risks / Trade-offs

- [Riesgo] Un pasaje que se pasó a "manual" por el menor con el switch apagado ya no se recalcula con el seguro si se prende el precio fijo. → Es lo buscado. Quien tenga el permiso puede ajustar el precio a mano y el campo ya no está bloqueado.
- [Riesgo] El campo `live` re-renderiza el formulario y podría pisar lo que se está escribiendo en otro campo. → El debounce de 500 ms y el resto de los campos `live` que ya tiene la página (menor, mascota) muestran que el formulario lo tolera. Se prueba en el navegador.
- [Riesgo] Tests que hoy esperan "Se aplica a todo el pasaje" debajo del precio (`TicketFixedPriceEditTest::test_con_el_permiso_desde_la_vuelta_se_edita_el_pasaje`). → Se actualizan para buscar el reparto. `test_el_aviso_de_pasaje_nombra_el_otro_boleto` sigue valiendo, porque `passageNotice()` no cambia.
- [Riesgo] `test_cambiar_solo_el_menor_no_cambia_el_modo` corre con el switch prendido y sigue pasando. → Se agrega su par con el switch apagado.

## Migration Plan

- No hay migraciones ni comandos.
- Hay que correr `npm run build` solo si se agregan clases Tailwind nuevas. Con `helperText` no hace falta.
- Rollback: revertir el commit. Los pasajes que ya pasaron a "manual" quedan así, que es un estado válido.
