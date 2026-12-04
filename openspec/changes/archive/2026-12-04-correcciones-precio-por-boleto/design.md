# Diseño

## Contexto

Ver `proposal.md` (Por qué) y las specs del cambio.

- `tickets:repartir-precios` (`SplitTicketPrices`) clasifica los pasajes, reparte los pares dentro de una transacción y compara totales antes y después. Si alguno difiere, o si se pidió `--simular`, hace rollback. El reparto copia a la vuelta el modo de la ida solo cuando la vuelta no tiene modo.
- `TicketRescheduleService::resolveClassChanges()` arma un cambio por cada tramo que pasa a otra clase. El método de pago de `$data['payment_method']` entra solo en esos tramos. `applyClassChanges()` guarda cada cambio con `lockForUpdate`, deja el historial con `CLASS_CHANGE_REASON` y recalcula el total de la venta cuando cambia el precio.
- En `TicketRescheduleForm`, el campo "Método de pago" se ve solo con "Cambiar de clase" activo. Su valor por defecto es el método del boleto que se reprograma.
- `Ticket::passageTickets()` devuelve la ida y la vuelta vigentes del pasaje. En casos irregulares devuelve solo el boleto.
- `EditTicketForm::passageNotice()` arma el texto "Se aplica a todo el pasaje: también cambia en el boleto {de ida|de vuelta} N° X.".

## Objetivos / No objetivos

**Objetivos:**
- Que `--marcar-manuales` no pueda dejar la base a medias: o queda todo (reparto y marcas), o nada.
- Que el cambio de método en "Cambiar de clase" deje el pasaje igual que la edición: un solo método para los dos tramos.

**No objetivos:**
- Deducir el modo de los boletos de Don Esteban (decidido en la revisión: quedan sin modo).
- Cambiar el método cuando "Cambiar de clase" está activo pero ningún tramo cambia de clase. Hoy el método se ignora en ese caso, y sigue así.
- Unificar el método de un pasaje anterior con métodos distintos si el usuario no toca el campo.

## Decisiones

### 1. Las marcas van en la misma transacción, después del reparto

`handle()` reparte los pares y, si la opción está activa, marca los boletos sin modo dentro del mismo `DB::beginTransaction()`, antes de tomar la foto de totales de después. El rollback por diferencia de totales o por `--simular` deshace también las marcas, sin código extra.

Las marcas van después del reparto. El reparto copia el modo de la ida a la vuelta sin modo, y en un pasaje sin modo las dos quedan sin modo. Al marcar después, el resultado es el mismo con cualquier orden y la cantidad informada coincide con lo que realmente se marca.

*Alternativa descartada:* un comando aparte. Habría una segunda transacción y un segundo paso de deploy, y se podría correr sin la verificación de totales.

### 2. Una sola consulta, incluidos los eliminados, sin tocar `updated_at`

Para marcar se usa `Ticket::withTrashed()->whereNull('price_mode')` con `toBase()->update(['price_mode' => Ticket::PRICE_MODE_MANUAL])`. Antes se cuenta con la misma consulta para el informe.

- **Incluye los eliminados:** si se restaura uno, vuelve con su modo correcto.
- **No pasa por eventos del modelo ni toca `updated_at`:** no cambia ningún dato visible, y la fecha de modificación de miles de boletos no debe moverse por esto.
- **Sin historial:** el modo no es un campo del "Historial de ediciones" y no cambia ningún precio. Un registro por boleto sería ruido. El rastro queda en `docs/deploy.md`.

*Alternativa descartada:* guardar cada boleto con `save()`. Es lento con miles de boletos y dispara eventos y timestamps sin necesidad.

### 3. Informe

La tabla del informe suma la fila "Boletos sin modo a marcar como manual" solo cuando la opción está activa. Con `--simular` se ve la cantidad antes de aplicar. En una segunda corrida la fila muestra 0.

### 4. Método de pago por pasaje en el cambio de clase

En `resolveClassChanges()`, después de armar los cambios de clase:

- **Cuándo aplica:** si hay al menos un cambio cotizado, es decir, un tramo con restricción que pasa a otra clase con "Cambiar de clase", y el método elegido difiere del boleto que se reprograma, el método se aplica a todos los tramos de `$ticket->passageTickets()`.
- **Tramos que cambian de clase:** el método se suma a su cambio, como hoy.
- **Tramos que no cambian de clase:** se agrega una entrada solo con `payment_method` y su edición `FIELD_PAYMENT_METHOD`, con el mismo motivo del cambio de clase. Como no lleva `price`, `applyClassChanges()` no recalcula el total, y está bien así, porque no cambia ningún monto.
- **Comparación:** se hace contra el método de cada tramo. Un tramo que ya tiene el método elegido no se toca.

La referencia es el boleto que se reprograma porque es el valor por defecto del campo. Si el usuario no lo toca, no cambia nada, ni siquiera en un pasaje con métodos distintos. Es la misma regla que en la edición (`paymentChosen`).

*Alternativa descartada:* aplicar el método siempre que "Cambiar de clase" esté activo. El motivo del historial diría "Cambio de clase" sin que haya cambiado ninguna clase.

### 5. Aviso en el formulario

El texto se extrae a `EditTicketForm::passageNoticeFor(Ticket $ticket, Collection $passage): ?string`, que usan la edición y la reprogramación. Así hay un solo texto. Sin otro tramo vigente, el campo no muestra ayuda: se quita "Si lo cambiás, cambia para todo el boleto.".

## Riesgos / Compensaciones

- **[Correr `--marcar-manuales` en Don Esteban por error]** Desbloquea el precio de todos sus boletos vendidos antes del deploy, y no hay registro de cuáles no tenían modo. → `docs/deploy.md` lo pone solo en la sección de Sofía, con la simulación primero y el backup del paso 3.1. Se descarta pedir confirmación interactiva porque los comandos de deploy se copian y pegan.
- **[Totales por método al cambiar el método de un tramo sin cambio de clase]** El monto de ese tramo pasa de un método a otro en el día de la venta original. → Es lo mismo que ya hace la edición por pasaje. La revisión lo aceptó.
- **[Tramo del pasaje con otra reprogramación en curso]** → `applyClassChanges()` relee cada tramo con `lockForUpdate` dentro de la transacción.

## Plan de migración

Sin migraciones. Después del deploy, en cada empresa:

- **Sofía Turismo:** `php artisan tickets:repartir-precios --simular --marcar-manuales`. Si los totales salen idénticos, `php artisan tickets:repartir-precios --marcar-manuales`.
- **Don Esteban:** `php artisan tickets:repartir-precios --simular`, y después `php artisan tickets:repartir-precios`.

**Vuelta atrás:** restaurar el backup del paso 3.1. Las marcas no se pueden deshacer de otra forma.
