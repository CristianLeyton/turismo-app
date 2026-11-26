# Tasks

## 1. Pasaje memorizado

- [x] 1.1 Agregar en `EditTicket` un `passage()` que memorice `passageTickets()` del boleto en una propiedad `protected`. Reemplazar las llamadas a `passageTickets()` del formulario (etiqueta, reparto, `passageNotice()`). Verificar con `php artisan test --compact tests/Feature/TicketEditTest.php`, que tiene que seguir en verde.

## 2. Nombre del campo y reparto en vivo

- [x] 2.1 En `EditTicketForm`, hacer que la etiqueta del campo `price` sea un closure: "Precio del pasaje (ida y vuelta)" con dos boletos en el pasaje y "Precio" si no. Agregar tests en `TicketFixedPriceEditTest` para la vuelta de un ida y vuelta, un solo ida y el otro tramo eliminado.
- [x] 2.2 Hacer público `TicketForm::money()` y agregar en `EditTicketForm` el texto del reparto con la regla del design (bloqueado o mismo monto → precios actuales; monto válido distinto → `split`; vacío, inválido o negativo → nada). Sumarlo a `priceHelperText()` después del aviso del permiso. Verificar con tests para monto nuevo (130001 → "$65.001 · $65.000"), campo bloqueado con precios distintos por tramo, pasaje anterior sin repartir (156000 / 0), campo vacío y solo ida.
- [x] 2.3 Pasar el campo `price` a `->live(debounce: 500)` y verificar con un test de Livewire que, después de `->set('data.price', ...)`, el reparto se actualiza sin guardar.

## 3. Aviso del pasaje solo en Método de pago

- [x] 3.1 Sacar `passageNotice()` de `priceHelperText()`. Actualizar `test_con_el_permiso_desde_la_vuelta_se_edita_el_pasaje` para que busque el reparto en vez del aviso. Agregar un test que verifique que el aviso sigue debajo de "Método de pago" y que, con "Editar precio fijo", se ven el aviso del permiso y el reparto pero no "Se aplica a todo el pasaje". Correr `php artisan test --compact tests/Feature/TicketFixedPriceEditTest.php tests/Feature/TicketEditTest.php`.

## 4. Menor con el precio fijo apagado

- [x] 4.1 En `EditTicket::performSave()`, ampliar la condición que pasa el pasaje a "manual": también cuando el precio fijo está apagado, cambió el menor y el modo de `pricingSource()` del boleto editado no es "manual". Agregar tests:
  - Ida y vuelta "fijo" a 70000: agregar el menor desde la vuelta deja los dos boletos en "manual" a 70000.
  - Boleto sin modo de 70000 con menor: quitarlo lo deja en "manual" a 70000.
  - Agregar el menor con el switch apagado, prenderlo y quitar el menor: el boleto sigue en 70000 y el total de la venta no cambia.
  - Con el switch prendido, cambiar el menor sigue en "fijo": `test_cambiar_solo_el_menor_no_cambia_el_modo` tiene que seguir en verde.
- [x] 4.2 Actualizar `test_con_precio_fijo_apagado_el_menor_no_cambia_el_precio_y_se_edita_a_mano` para que también verifique el modo "manual". Correr `php artisan test --compact tests/Feature/TicketFixedPriceEditTest.php`.

## 5. Cierre

- [x] 5.1 Correr `vendor/bin/pint --dirty --format agent` y la suite completa con `php artisan test --compact`. La única falla aceptada es la conocida de `TicketRescheduleServiceTest`, que depende de la fecha.
- [x] 5.2 Probar en el navegador, en la base local, la edición de un ida y vuelta:
  - la etiqueta;
  - el reparto mientras se escribe;
  - el campo bloqueado sin el permiso;
  - el aviso solo en Método de pago.
  Verificarlo con capturas.

## Workflow follow-up

- Archivar el cambio con `/opsx:archive` y sincronizar las specs `ticket-leg-price` y `ticket-fixed-price`.
- Commitear en `precio-por-boleto` cuando el usuario lo pida.
