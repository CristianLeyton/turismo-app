# Propuesta

## Por qué

La revisión final de la rama `precio-por-boleto`, antes de mergearla a `desarrollo`, encontró dos puntos para corregir.

**Boletos de Sofía Turismo.** Sofía carga los precios a mano y nunca prendió el precio fijo. Igual, todos sus boletos vendidos antes del deploy quedan "sin modo" (`price_mode` null), y el sistema trata esos boletos como vendidos con precio fijo. Si algún día prende el precio fijo, esos precios quedan bloqueados y el seguro del menor se ajusta con la grilla, aunque se cargaron a mano.

**Método de pago en "Cambiar de clase".** Al reprogramar, el método de pago nuevo se guarda solo en el tramo que cambia de clase. El pasaje queda con dos métodos, aunque el campo dice que cambia para todo. La edición del boleto ya aplica el método a todo el pasaje.

Se corrige ahora para que el equipo lo pruebe en el mismo deploy de `desarrollo`.

## Qué cambia

- El comando `tickets:repartir-precios` suma la opción `--marcar-manuales`. Pasa a "manual" todos los boletos sin modo, sin tocar ningún precio. Corre en la misma transacción que el reparto, pasa por la misma verificación de totales y también funciona con `--simular`. Se corre solo en Sofía Turismo; Don Esteban corre el comando sin la opción.
- Al reprogramar con "Cambiar de clase", el método de pago elegido se aplica a todo el pasaje (la ida y la vuelta vigentes del pasajero en la venta), igual que en la edición del boleto. El aviso del campo nombra el otro boleto, como en la edición.
- `docs/deploy.md` §7 agrega los comandos de Sofía Turismo: primero la simulación con `--marcar-manuales` y después el comando real.
- `docs/precios-de-boletos.md` se suma al repositorio con las dos novedades.
- Se commitea la ayuda nueva del interruptor "Precio fijo activo" ("Prendido, el precio se calcula solo."). La anterior decía que nadie podía cambiar el precio, y eso ya no es cierto: existe el permiso "Editar precio fijo" y los pasajes manuales se pueden editar.

**Queda igual, por decisión de la revisión:**
- Los boletos sin modo de Don Esteban siguen tratándose como vendidos con precio fijo.
- Un boleto vendido con precio fijo y clase sigue atado a su clase aunque se apague el precio fijo.
- Una vuelta vieja que el reparto no tocó sigue mostrando $0,00 en el PDF.

**Para un cambio futuro:**
- La consulta extra por fila en "Mis boletos" del panel de clientes.
- El cálculo del pasaje antes de abrir la transacción al editar un boleto.

## Capacidades

### Capacidades nuevas
Ninguna.

### Capacidades modificadas
- `ticket-leg-price`: el reparto de pasajes vendidos antes del cambio suma la opción de marcar como "manual" los boletos sin modo, con simulación y verificación de totales.
- `seat-class`: en el cambio de clase por el personal, el método de pago elegido se aplica a todo el pasaje y no solo al tramo que cambia de clase.

## Impacto

- `app/Console/Commands/SplitTicketPrices.php`: nueva opción e informe.
- `app/Services/TicketRescheduleService.php`: método de pago por pasaje en `resolveClassChanges` y `applyClassChanges`.
- `app/Filament/Resources/Tickets/Schemas/TicketRescheduleForm.php`: aviso del campo "Método de pago".
- `app/Filament/Pages/TicketSettings.php`: ayuda del interruptor, ya modificada en la copia local.
- `docs/deploy.md` y `docs/precios-de-boletos.md`.
- Tests: `SplitTicketPricesCommandTest` y `TicketRescheduleSeatClassTest`.
- Sin migraciones ni dependencias nuevas.
